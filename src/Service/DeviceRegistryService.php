<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;

/**
 * Règles de modification d'une fiche EXISTANTE du catalogue d'appareils, communes à la page de
 * supervision ({@see \App\Controller\Admin\DeviceAdminController}) et au connecteur MCP
 * (`iot_device_registry`) : bornes des textes, réécriture complète de la fiche sans perte
 * ({@see IotDeviceRepository::upsert()} réécrit toutes les colonnes), entrée de menu du Raspberry.
 */
final class DeviceRegistryService
{
    public const MAX_LABEL = 128;
    public const MAX_NOTES = 255;

    public function __construct(
        private IotDeviceRepository $devices,
        private NavPageRepository $navPages,
    ) {
    }

    /** Raison du refus d'un libellé (déjà débarrassé de ses espaces), ou null s'il est valide. */
    public static function labelError(string $label): ?string
    {
        return $label === '' || mb_strlen($label) > self::MAX_LABEL
            ? 'Libellé requis (max ' . self::MAX_LABEL . ' caractères).'
            : null;
    }

    public static function notesError(string $notes): ?string
    {
        return mb_strlen($notes) > self::MAX_NOTES
            ? 'Lieu / notes : ' . self::MAX_NOTES . ' caractères au plus.'
            : null;
    }

    /**
     * Enregistre la fiche : `$changes` l'emporte, tout champ absent garde sa valeur actuelle.
     * L'entrée de menu propre à un Raspberry suit ({@see self::syncRpiNavPage()}).
     *
     * @param array<string, mixed> $existing ligne `iotDevices` relue en base
     * @param array{board?: string|null, label?: string, env?: string, page_key?: string|null, page_url?: string|null, live_health_url?: string|null, active?: bool, sort_order?: int, notes?: string|null} $changes
     */
    public function save(array $existing, array $changes, ?string $user): void
    {
        $text = static function (string $key) use ($existing, $changes): ?string {
            $value = array_key_exists($key, $changes) ? $changes[$key] : ($existing[$key] ?? null);

            return $value === null ? null : (string) $value;
        };
        $family = (string) $existing['family'];
        $label = (string) $text('label');
        $active = (bool) ($changes['active'] ?? ((int) ($existing['active'] ?? 1) === 1));

        $this->devices->upsert([
            'device_id' => (string) $existing['device_id'],
            'family' => $family,
            'board' => $text('board'),
            'label' => $label,
            'env' => $text('env') ?? 'prod',
            'page_key' => $text('page_key'),
            'page_url' => $text('page_url'),
            'live_module_id' => $text('live_module_id'),
            'live_health_url' => $text('live_health_url'),
            'active' => $active,
            'sort_order' => (int) ($changes['sort_order'] ?? $existing['sort_order'] ?? 1000),
            'notes' => $text('notes'),
            'updated_by' => $user,
        ]);
        if ($family === 'rpi') {
            $oldKey = isset($existing['page_key']) ? (string) $existing['page_key'] : null;
            $this->syncRpiNavPage($oldKey, $text('page_key'), $label, (string) $text('page_url'), $active, $user);
        }
    }

    /**
     * Fiche et visibilité en une seule transaction (tout ou rien).
     *
     * @param array<string, mixed> $existing
     * @param array{label?: string, active?: bool, sort_order?: int, notes?: string|null} $changes
     * @param bool|null $adminOnly null = inchangé
     */
    public function saveAll(array $existing, array $changes, ?bool $adminOnly, ?string $user): void
    {
        if ((string) $existing['family'] === 'rpi') {
            // Un CREATE TABLE valide implicitement la transaction en MySQL : à faire avant.
            $this->navPages->ensureSchema();
        }
        $this->devices->transactional(function () use ($existing, $changes, $adminOnly, $user): void {
            if ($changes !== []) {
                $this->save($existing, $changes, $user);
            }
            if ($adminOnly !== null) {
                $this->devices->setAdminOnly((string) $existing['device_id'], $adminOnly, $user);
            }
        });
    }

    /**
     * Entrée de menu d'un Raspberry après modification de sa fiche. Seules les clés PROPRES à un
     * appareil (`rpi-<device>`, `rpi-test-<device>`) sont touchées : les entrées partagées `rpi` /
     * `rpi-test` (pilotées par les interrupteurs de la supervision) ne changent jamais ici.
     * Une entrée active suit le libellé, l'URL et la clé (Pi renommé) ; elle disparaît si la fiche
     * est désactivée. Une entrée jamais activée n'est pas créée.
     */
    private function syncRpiNavPage(?string $oldKey, ?string $newKey, string $label, string $url, bool $active, ?string $user): void
    {
        $states = $this->navPages->getAllStates();
        $wasShown = self::isRpiDevicePageKey($oldKey) && ($states[(string) $oldKey] ?? false);
        if (!$wasShown) {
            return;
        }
        if ($oldKey !== $newKey) {
            $this->navPages->setActive((string) $oldKey, $label, $url, false, $user);
        }
        if (self::isRpiDevicePageKey($newKey)) {
            $this->navPages->setActive((string) $newKey, $label, $url, $active, $user);
        }
    }

    public static function isRpiDevicePageKey(?string $key): bool
    {
        return $key !== null && $key !== '' && $key !== 'rpi' && $key !== 'rpi-test';
    }
}
