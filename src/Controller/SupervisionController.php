<?php

declare(strict_types=1);

namespace App\Controller;

use App\Config\TableConfig;
use App\Config\Version;
use App\Mcp\Support\EnvironmentScope;
use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;
use App\Service\Contract\ContractAlignmentService;
use App\Service\HmacAuditLogger;
use App\Service\HmacPolicyService;
use App\Service\Realtime\RpiRealtimeDataProvider;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Service\TemplateRenderer;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class SupervisionController
{
    public function __construct(
        private TemplateRenderer $renderer,
        private NavPageRepository $navPageRepository,
        private HmacAuditLogger $hmacAuditLogger,
        private HmacPolicyService $hmacPolicyService,
        private ContractAlignmentService $contractAlignment,
        private IotDeviceRepository $deviceRepository,
        private RpiDeviceDirectory $rpiDevices,
    ) {
    }

    /**
     * Affiche la page de supervision avec tous les liens
     */
    public function show(Request $request, Response $response): Response
    {
        // État serveur des pages du menu, pour cocher chaque switch au chargement.
        $navStates = [];
        try {
            $navStates = $this->navPageRepository->getAllStates();
        } catch (\Throwable) {
            $navStates = [];
        }

        $alignment = [];
        $alignmentSummary = ['ok' => 0, 'warn' => 0, 'error' => 0];
        try {
            $alignment = $this->contractAlignment->checkAll();
            foreach ($alignment as $row) {
                $status = (string) ($row['status'] ?? 'ok');
                if (isset($alignmentSummary[$status])) {
                    $alignmentSummary[$status]++;
                }
            }
        } catch (\Throwable) {
            $alignment = [];
        }

        $devices = [];
        $liveDevices = [];
        try {
            $devices = $this->deviceRepository->findAll(false);
            $liveDevices = $this->deviceRepository->findLiveDevices();
        } catch (\Throwable) {
            $devices = [];
            $liveDevices = [];
        }

        $html = $this->renderer->render('supervision.twig', [
            'page_title' => 'Supervision - n3 iot datas',
            'nav_active' => 'supervision',
            'version' => Version::getWithPrefix(),
            'nav_states' => $navStates,
            'hmac_audit_enabled' => $this->hmacAuditLogger->isEnabled(),
            'hmac_audit_entry_count' => $this->hmacAuditLogger->countEntries(),
            'hmac_policy' => $this->hmacPolicyService->getStatus(),
            'contract_alignment' => $alignment,
            'contract_alignment_summary' => $alignmentSummary,
            'iot_devices' => $devices,
            'iot_live_devices' => $liveDevices,
            'iot_families' => IotDeviceRepository::FAMILIES,
            'iot_envs' => TableConfig::environments(),
            'rpi_devices' => $this->rpiDeviceRows(),
        ]);

        $response->getBody()->write($html);

        return $response;
    }

    /**
     * Raspberry Pi connus par environnement (prod puis test) : déclarés dans iotDevices ou
     * observés dans la table de mesures. Un appareil observé non déclaré est signalé et propose
     * un identifiant pour le déclarer en un clic (assistant « Ajouter un appareil »).
     *
     * @return list<array<string, mixed>>
     */
    private function rpiDeviceRows(): array
    {
        $rows = [];
        $now = time();
        foreach (['prod' => '/rpi', 'rpi_test' => '/rpi-test'] as $env => $prefix) {
            try {
                // Bascule par TableConfig::setEnvironment() avec restauration garantie.
                $entries = EnvironmentScope::run($env, fn (): array => $this->rpiDevices->all());
            } catch (\Throwable) {
                $entries = [];
            }
            foreach ($entries as $entry) {
                $ts = $entry['last_received'] !== null ? strtotime($entry['last_received']) : false;
                $rows[] = $entry + [
                    'env' => $env,
                    'page_url' => $prefix . '?device=' . rawurlencode($entry['key']),
                    'online' => $ts !== false && ($now - $ts) < RpiRealtimeDataProvider::ONLINE_THRESHOLD_SECONDS,
                    'suggested_device_id' => RpiDeviceDirectory::suggestedDeviceId($entry['key']),
                ];
            }
        }

        return $rows;
    }
}
