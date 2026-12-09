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
 * La casse n'est pas distinctive : `raspN3-6d1d` et `raspn3-6d1d` sont le même Pi. La
 * fusion (catalogue + mesures) et {@see self::entry()} comparent les clés sans casse.
 * Quand le Pi est déclaré, la graphie du Board du catalogue est conservée.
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

    /**
     * Forme de comparaison : `_principal` inchangé, identifiant de Pi en minuscules ASCII.
     * Le motif {@see self::DEVICE_PATTERN} n'autorise que `[A-Za-z0-9-]`.
     */
    public static function foldKey(string $key): string
    {
        return $key === self::PRINCIPAL ? $key : strtolower($key);
    }

    /** Vrai si les deux clés désignent le même appareil (casse ignorée). */
    public static function sameKey(string $a, string $b): bool
    {
        return self::foldKey($a) === self::foldKey($b);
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
     * @return list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}>
     */
    public function all(): array
    {
        $env = TableConfig::getEnvironment();
        if (!isset($this->cache[$env])) {
            $this->cache[$env] = self::merge($this->declaredRows(), $this->sensorRepo->observedDevices(), $env);
        }

        /** @var list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}> */
        return $this->cache[$env];
    }

    /** Appareil affiché / servi quand aucun `?device=` n'est demandé ({@see self::defaultKeyOf()}). */
    public function defaultKey(): string
    {
        return self::defaultKeyOf($this->all());
    }

    /**
     * Entrée d'une clé ; clé inconnue (aucune mesure, non déclarée) → entrée synthétique.
     *
     * @return array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}
     */
    public function entry(string $key): array
    {
        foreach ($this->all() as $entry) {
            if (self::sameKey($entry['key'], $key)) {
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
     * @return list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}>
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
            $fold = self::foldKey($key);
            if (isset($declared[$fold]) && $declared[$fold]['env'] === $env) {
                continue; // déjà déclaré pour l'environnement courant : prioritaire
            }
            $declared[$fold] = [
                'key' => $key,
                'env' => (string) ($row['env'] ?? ''),
                'device_id' => isset($row['device_id']) ? (string) $row['device_id'] : null,
                'label' => trim((string) ($row['label'] ?? '')),
                'location' => trim((string) ($row['notes'] ?? '')),
            ];
        }

        $seen = [];
        foreach ($observed as $row) {
            $fold = self::foldKey(self::keyOf($row['device']));
            $seen[$fold] = isset($seen[$fold]) ? self::combineObserved($seen[$fold], $row) : $row;
        }

        $entries = [];
        foreach ($declared as $fold => $d) {
            $key = $d['key'];
            $obs = $seen[$fold] ?? null;
            $entries[] = [
                'key' => $key,
                'device' => self::deviceOf($key),
                'label' => $d['label'] !== '' ? $d['label'] : self::defaultLabel($key),
                'location' => $d['location'] !== '' ? $d['location'] : null,
                'declared' => true,
                'device_id' => $d['device_id'],
                'last_reading' => $obs['last_reading'] ?? null,
                'last_received' => $obs['last_received'] ?? null,
                'readings_24h' => (int) ($obs['readings_24h'] ?? 0),
            ];
            unset($seen[$fold]);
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

    /**
     * Réunit deux lignes observées du même Pi (graphies différentes).
     * Même graphie : on garde le décompte le plus élevé (doublon, pas deux groupes).
     * Graphies différentes : les décomptes s'additionnent (deux groupes SQL distincts).
     *
     * @param array{device: string|null, last_reading: string|null, last_received: string|null, readings_24h: int} $a
     * @param array{device: string|null, last_reading: string|null, last_received: string|null, readings_24h: int} $b
     * @return array{device: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}
     */
    private static function combineObserved(array $a, array $b): array
    {
        $sameSpelling = (string) ($a['device'] ?? '') === (string) ($b['device'] ?? '');
        $newer = strcmp((string) ($b['last_received'] ?? ''), (string) ($a['last_received'] ?? '')) >= 0 ? $b : $a;

        return [
            'device' => $newer['device'] ?? null,
            'last_reading' => self::later($a['last_reading'] ?? null, $b['last_reading'] ?? null),
            'last_received' => self::later($a['last_received'] ?? null, $b['last_received'] ?? null),
            'readings_24h' => $sameSpelling
                ? max((int) ($a['readings_24h'] ?? 0), (int) ($b['readings_24h'] ?? 0))
                : (int) ($a['readings_24h'] ?? 0) + (int) ($b['readings_24h'] ?? 0),
        ];
    }

    private static function later(?string $a, ?string $b): ?string
    {
        if ($a === null || $a === '') {
            return $b !== '' ? $b : null;
        }
        if ($b === null || $b === '') {
            return $a;
        }

        return $a >= $b ? $a : $b;
    }

    /** Libellé d'un appareil non déclaré. */
    public static function defaultLabel(string $key): string
    {
        return $key === self::PRINCIPAL ? self::PRINCIPAL_LABEL : $key . ' (' . self::UNDECLARED_NOTE . ')';
    }

    /**
     * @return array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}
     */
    public static function blankEntry(string $key): array
    {
        return [
            'key' => $key,
            'device' => self::deviceOf($key),
            'label' => self::defaultLabel($key),
            'location' => null,
            'declared' => false,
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
