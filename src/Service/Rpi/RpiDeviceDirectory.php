<?php

declare(strict_types=1);

namespace App\Service\Rpi;

use App\Config\TableConfig;
use App\Repository\IotDeviceRepository;
use App\Repository\RpiSensorRepository;

/**
 * Annuaire des Raspberry Pi de la famille `rpi` (multi-appareils, 6.67.0).
 *
 * Chaque Pi s'identifie par le champ POST optionnel `device` ({@see self::isValidDevice()}).
 * Un appareil est désigné par une CLÉ :
 *   - la valeur `device` envoyée par le Pi (ex. `raspN3-f873`) ;
 *   - {@see self::PRINCIPAL} pour les mesures sans `device` (client 1.0.0, colonne NULL) —
 *     « Raspberry principal (sans identifiant) ».
 *
 * L'annuaire fusionne :
 *   - les appareils DÉCLARÉS dans `iotDevices` (famille `rpi`, actifs) : colonne `board` = valeur
 *     `device` envoyée par le Pi (vide → appareil principal), `label` = libellé lisible,
 *     `notes` = salle / lieu. Déclaration valable pour les deux environnements (un même Pi poste
 *     en test puis en prod) ; si un appareil est déclaré deux fois, l'entrée de l'environnement
 *     courant l'emporte ;
 *   - les appareils OBSERVÉS dans la table de mesures de l'environnement courant. Un appareil
 *     observé mais non déclaré reste listé (et ses mesures enregistrées) avec la mention
 *     « appareil non déclaré » : la supervision propose de le déclarer.
 *
 * Toute la logique de fusion est statique ({@see self::merge()}, {@see self::defaultKeyOf()}) pour
 * être partagée avec le connecteur MCP, qui lit les mêmes données sur sa connexion lecture seule.
 */
class RpiDeviceDirectory
{
    /** Clé de l'appareil « sans identifiant » (mesures dont `device` est NULL). */
    public const PRINCIPAL = '_principal';

    public const PRINCIPAL_LABEL = 'Raspberry principal (sans identifiant)';

    public const UNDECLARED_NOTE = 'appareil non déclaré';

    /** Format du champ POST `device` : 1 à 30 caractères alphanumériques ou tirets. */
    public const DEVICE_PATTERN = '/^[A-Za-z0-9-]{1,30}$/';

    /** @var array<string, list<array<string, mixed>>> entrées par environnement (cache d'instance) */
    private array $cache = [];

    public function __construct(
        private RpiSensorRepository $sensorRepo,
        private IotDeviceRepository $deviceRepo,
    ) {
    }

    public static function isValidDevice(string $device): bool
    {
        return preg_match(self::DEVICE_PATTERN, $device) === 1;
    }

    /** Clé d'appareil acceptée en paramètre (`?device=`) : identifiant valide ou {@see self::PRINCIPAL}. */
    public static function isValidKey(string $key): bool
    {
        return $key === self::PRINCIPAL || self::isValidDevice($key);
    }

    /** Clé d'une valeur de colonne `device` (NULL / vide → appareil principal). */
    public static function keyOf(?string $device): string
    {
        return $device === null || $device === '' ? self::PRINCIPAL : $device;
    }

    /** Valeur de colonne `device` d'une clé (appareil principal → NULL). */
    public static function deviceOf(string $key): ?string
    {
        return $key === self::PRINCIPAL ? null : $key;
    }

    /**
     * Appareils de l'environnement courant (déclarés d'abord, dans l'ordre du catalogue, puis non
     * déclarés du plus récemment reçu au plus ancien).
     *
     * @return list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, admin_only: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}>
     */
    public function all(): array
    {
        $env = TableConfig::getEnvironment();
        if (!isset($this->cache[$env])) {
            $this->cache[$env] = self::merge($this->declaredRows(), $this->sensorRepo->observedDevices(), $env);
        }

        /** @var list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, admin_only: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}> */
        return $this->cache[$env];
    }

    /**
     * Appareils que la personne peut voir : tous pour un administrateur, sinon ceux qui ne sont
     * pas réservés aux admins (`iotDevices.admin_only`).
     *
     * @return list<array<string, mixed>>
     */
    public function visibleEntries(bool $isAdmin): array
    {
        return self::visibleOf($this->all(), $isAdmin);
    }

    /** Appareil par défaut parmi ceux que la personne peut voir. */
    public function defaultKeyFor(bool $isAdmin): string
    {
        return self::defaultKeyOf($this->visibleEntries($isAdmin));
    }

    /**
     * La personne peut-elle ouvrir cet appareil ? Seul un appareil connu ET réservé aux admins
     * est refusé à un non-admin (clé inconnue : comportement inchangé, aucune donnée).
     */
    public function isAccessible(string $key, bool $isAdmin): bool
    {
        if ($isAdmin) {
            return true;
        }
        foreach ($this->all() as $entry) {
            if ($entry['key'] === $key) {
                return !$entry['admin_only'];
            }
        }

        return true;
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, mixed>>
     */
    public static function visibleOf(array $entries, bool $isAdmin): array
    {
        if ($isAdmin) {
            return $entries;
        }

        return array_values(array_filter($entries, static fn (array $e): bool => empty($e['admin_only'])));
    }

    /** Appareil affiché / servi quand aucun `?device=` n'est demandé ({@see self::defaultKeyOf()}). */
    public function defaultKey(): string
    {
        return self::defaultKeyOf($this->all());
    }

    /**
     * Entrée d'une clé ; clé inconnue (aucune mesure, non déclarée) → entrée synthétique.
     *
     * @return array{key: string, device: string|null, label: string, location: string|null, declared: bool, admin_only: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}
     */
    public function entry(string $key): array
    {
        foreach ($this->all() as $entry) {
            if ($entry['key'] === $key) {
                return $entry;
            }
        }

        return self::blankEntry($key);
    }

    /**
     * Fusion déclarés + observés (logique pure, testable et partagée avec le MCP).
     *
     * @param list<array<string, mixed>> $declaredRows lignes `iotDevices` (toutes familles acceptées : filtrées ici)
     * @param list<array{device: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}> $observed
     * @return list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, admin_only: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}>
     */
    public static function merge(array $declaredRows, array $observed, string $env): array
    {
        $declared = [];
        foreach ($declaredRows as $row) {
            if (($row['family'] ?? null) !== 'rpi' || (isset($row['active']) && !(bool) $row['active'])) {
                continue;
            }
            $board = trim((string) ($row['board'] ?? ''));
            if ($board !== '' && !self::isValidDevice($board)) {
                continue; // board non conforme (ne peut correspondre à aucun envoi) : ignoré
            }
            $key = self::keyOf($board);
            if (isset($declared[$key]) && $declared[$key]['env'] === $env) {
                continue; // déjà déclaré pour l'environnement courant : prioritaire
            }
            $declared[$key] = [
                'env' => (string) ($row['env'] ?? ''),
                'device_id' => isset($row['device_id']) ? (string) $row['device_id'] : null,
                'label' => trim((string) ($row['label'] ?? '')),
                'location' => trim((string) ($row['notes'] ?? '')),
                // Colonne absente (migration non appliquée) → public.
                'admin_only' => (bool) (int) ($row['admin_only'] ?? 0),
            ];
        }

        $seen = [];
        foreach ($observed as $row) {
            $seen[self::keyOf($row['device'])] = $row;
        }

        $entries = [];
        foreach ($declared as $key => $d) {
            $obs = $seen[$key] ?? null;
            $entries[] = [
                'key' => $key,
                'device' => self::deviceOf($key),
                'label' => $d['label'] !== '' ? $d['label'] : self::defaultLabel($key),
                'location' => $d['location'] !== '' ? $d['location'] : null,
                'declared' => true,
                'admin_only' => $d['admin_only'],
                'device_id' => $d['device_id'],
                'last_reading' => $obs['last_reading'] ?? null,
                'last_received' => $obs['last_received'] ?? null,
                'readings_24h' => (int) ($obs['readings_24h'] ?? 0),
            ];
            unset($seen[$key]);
        }

        $undeclared = array_values($seen);
        usort($undeclared, static fn (array $a, array $b): int => strcmp((string) ($b['last_received'] ?? ''), (string) ($a['last_received'] ?? '')));
        foreach ($undeclared as $obs) {
            $key = self::keyOf($obs['device']);
            $entries[] = [
                'key' => $key,
                'device' => self::deviceOf($key),
                'label' => self::defaultLabel($key),
                'location' => null,
                'declared' => false,
                'admin_only' => false,
                'device_id' => null,
                'last_reading' => $obs['last_reading'],
                'last_received' => $obs['last_received'],
                'readings_24h' => (int) $obs['readings_24h'],
            ];
        }

        return $entries;
    }

    /**
     * Appareil par défaut : le premier appareil DÉCLARÉ qui a des mesures ; sinon l'appareil
     * observé le plus récemment ; sinon le premier déclaré ; sinon l'appareil principal.
     * Déterministe (ne bascule pas d'un Pi à l'autre au gré des envois quand des Pi sont déclarés).
     *
     * @param list<array{key: string, declared: bool, last_reading: string|null, last_received: string|null}> $entries
     */
    public static function defaultKeyOf(array $entries): string
    {
        foreach ($entries as $e) {
            if ($e['declared'] && $e['last_reading'] !== null) {
                return $e['key'];
            }
        }
        $best = null;
        foreach ($entries as $e) {
            if ($e['last_reading'] !== null && ($best === null || (string) $e['last_received'] > (string) $best['last_received'])) {
                $best = $e;
            }
        }
        if ($best !== null) {
            return $best['key'];
        }

        return $entries[0]['key'] ?? self::PRINCIPAL;
    }

    /** Libellé d'un appareil non déclaré. */
    public static function defaultLabel(string $key): string
    {
        return $key === self::PRINCIPAL ? self::PRINCIPAL_LABEL : $key . ' (' . self::UNDECLARED_NOTE . ')';
    }

    /**
     * @return array{key: string, device: string|null, label: string, location: string|null, declared: bool, admin_only: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}
     */
    public static function blankEntry(string $key): array
    {
        return [
            'key' => $key,
            'device' => self::deviceOf($key),
            'label' => self::defaultLabel($key),
            'location' => null,
            'declared' => false,
            'admin_only' => false,
            'device_id' => null,
            'last_reading' => null,
            'last_received' => null,
            'readings_24h' => 0,
        ];
    }

    /**
     * Identifiant `iotDevices` proposé pour déclarer un appareil observé (`n3-rpi-<device>`).
     */
    public static function suggestedDeviceId(string $key): string
    {
        $slug = $key === self::PRINCIPAL ? 'principal' : strtolower($key);
        $slug = substr(trim((string) preg_replace('/[^a-z0-9-]+/', '-', $slug), '-'), 0, 40);

        return 'n3-rpi-' . ($slug !== '' ? $slug : 'principal');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function declaredRows(): array
    {
        try {
            return $this->deviceRepo->findAll(true);
        } catch (\Throwable) {
            return []; // catalogue indisponible : les appareils observés restent listés
        }
    }
}
