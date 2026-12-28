<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\GalleryCameraSettings;
use InvalidArgumentException;

/**
 * Repository des sorties de controle des galeries ESP32-CAM.
 *
 * Les tables sont historiques (une par galerie) et doivent rester
 * strictement whitelistees pour eviter toute injection SQL.
 */
class GalleryControlRepository extends AbstractRepository
{
    /** @var array<string, array{board:int, table:string, label:string}> */
    private const MODULES = [
        'msp1' => ['board' => 6, 'table' => 'UploadPhoto2Outputs', 'label' => 'MSP1'],
        'n3pp' => ['board' => 7, 'table' => 'UploadPhoto3Outputs', 'label' => 'N3PP'],
        'ffp3' => ['board' => 5, 'table' => 'UploadPhoto1Outputs', 'label' => 'FFP3'],
    ];

    /** @var array<string, int> */
    private const PARAM_GPIO_MAP = [
        'mail' => 102,
        'mailNotif' => 103,
        'forceWakeUp' => 104,
        'sleepTime' => 105,
        'resetMode' => 106,
        'notifMode' => 107,
        'notifCategories' => 108,
        'aeLevel' => 109,
        'brightness' => 110,
        'contrast' => 111,
        'wbMode' => 112,
        'photoStartHour' => 113,
        'photoEndHour' => 114,
    ];

    /** Diagnostic caméra posté par le firmware (cf. GalleryCameraDiag). */
    private const DIAG_GPIO = 115;

    /** Réglage laissé au firmware (défaut propre à chaque caméra). */
    public const AUTO = 'auto';

    /**
     * Bornes des réglages d'image et du créneau photo (firmware uploadphotosserver >= 2.83).
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const BOUNDED_PARAMS = [
        'aeLevel' => [-2, 2],
        'brightness' => [-2, 2],
        'contrast' => [-2, 2],
        'wbMode' => [0, 4],
        'photoStartHour' => [0, 23],
        'photoEndHour' => [1, 24],
    ];

    /**
     * Valeurs par défaut quand le paramètre n'est pas encore en base.
     *
     * `sleepTime` doit retomber sur 600 s (défaut firmware FreqWakeSec), pas 0 :
     * la refonte v5.9.1 avait collapsé ces défauts spécifiques en un `'0'` générique.
     *
     * @var array<string, string>
     */
    private const PARAM_DEFAULTS = [
        'mail' => '',
        'mailNotif' => 'false',
        'forceWakeUp' => '0',
        'sleepTime' => '600',
        'resetMode' => '0',
        'notifMode' => '0',
        'notifCategories' => '0',
        'aeLevel' => self::AUTO,
        'brightness' => self::AUTO,
        'contrast' => self::AUTO,
        'wbMode' => self::AUTO,
        'photoStartHour' => self::AUTO,
        'photoEndHour' => self::AUTO,
    ];

    /** @var int[] */
    private const SERVER_ONLY_GPIOS = [107, 108, self::DIAG_GPIO];

    public function __construct(
        \PDO $pdo,
        private readonly BoardRepository $boardRepository,
    ) {
        parent::__construct($pdo);
    }

    /**
     * @return array{board:int, table:string, label:string}
     */
    public function getModule(string $slug): array
    {
        if (!isset(self::MODULES[$slug])) {
            throw new InvalidArgumentException('Slug galerie invalide: ' . $slug);
        }

        return self::MODULES[$slug];
    }

    /**
     * @return array<string, string>
     */
    public function getStateForFirmware(string $slug): array
    {
        $module = $this->getModule($slug);
        $table = $module['table'];
        $board = $module['board'];

        $sql = "SELECT gpio, state FROM `{$table}` WHERE board = :board";
        $rows = $this->fetchAll($sql, [':board' => $board]);

        $state = [];
        $serverOnly = array_flip(self::SERVER_ONLY_GPIOS);
        foreach ($rows as $row) {
            $gpio = (string) ($row['gpio'] ?? '');
            if ($gpio === '' || isset($serverOnly[(int) $gpio])) {
                continue;
            }
            $state[$gpio] = (string) ($row['state'] ?? '');
        }

        $this->boardRepository->updateLastRequest((string) $board);

        return $state;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getOutputsForControlPage(string $slug): array
    {
        $module = $this->getModule($slug);
        $table = $module['table'];
        $board = $module['board'];

        $sql = "SELECT id, name, board, gpio, state, requestTime FROM `{$table}` WHERE board = :board ORDER BY id ASC";
        return $this->fetchAll($sql, [':board' => $board]);
    }

    /**
     * @return array<string, string>
     */
    public function getParametersForControlPage(string $slug): array
    {
        $module = $this->getModule($slug);
        $table = $module['table'];
        $board = $module['board'];

        $sql = "SELECT gpio, state FROM `{$table}` WHERE board = :board";
        $rows = $this->fetchAll($sql, [':board' => $board]);
        $byGpio = [];
        foreach ($rows as $row) {
            $byGpio[(int) ($row['gpio'] ?? 0)] = (string) ($row['state'] ?? '');
        }

        $params = [];
        foreach (self::PARAM_GPIO_MAP as $name => $gpio) {
            $params[$name] = $byGpio[$gpio] ?? self::PARAM_DEFAULTS[$name];
        }

        return $params;
    }

    public function getLastBoardRequest(string $slug): ?string
    {
        $module = $this->getModule($slug);
        $board = (string) $module['board'];
        $row = $this->boardRepository->findByName($board);

        return $row['last_request'] ?? null;
    }

    public function getFirmwareVersion(string $slug): ?string
    {
        $module = $this->getModule($slug);
        $table = $module['table'];
        $board = $module['board'];

        $sql = "SELECT state FROM `{$table}` WHERE board = :board AND gpio = 100 LIMIT 1";
        $value = $this->fetchScalar($sql, [':board' => $board]);
        if (!is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    public function updateByGpio(string $slug, int $gpio, string $state): void
    {
        $module = $this->getModule($slug);
        $table = $module['table'];
        $board = $module['board'];

        $sql = "UPDATE `{$table}` SET state = :state, requestTime = NOW() WHERE board = :board AND gpio = :gpio";
        $this->execute($sql, [
            ':state' => $state,
            ':board' => $board,
            ':gpio' => $gpio,
        ]);
    }

    public function updateParameterByName(string $slug, string $paramName, string $value): bool
    {
        if (!isset(self::PARAM_GPIO_MAP[$paramName])) {
            return false;
        }

        $gpio = self::PARAM_GPIO_MAP[$paramName];
        if (isset(self::BOUNDED_PARAMS[$paramName])) {
            $this->ensureRow($slug, $gpio, $paramName);
        }
        $this->updateByGpio($slug, $gpio, $value);
        return true;
    }

    /**
     * Valeur normalisée d'un réglage borné : entier en texte, ou « auto » (vide accepté).
     *
     * @return string|null null si la valeur est refusée ou si le paramètre n'est pas borné
     */
    public static function normalizeBoundedParam(string $paramName, string $value): ?string
    {
        if (!isset(self::BOUNDED_PARAMS[$paramName])) {
            return null;
        }
        if ($value === '' || strtolower($value) === self::AUTO) {
            return self::AUTO;
        }
        [$min, $max] = self::BOUNDED_PARAMS[$paramName];
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $parsed === false ? null : (string) $parsed;
    }

    public static function isBoundedParam(string $paramName): bool
    {
        return isset(self::BOUNDED_PARAMS[$paramName]);
    }

    /**
     * @return array{0: int, 1: int} minimum et maximum d'un réglage borné
     */
    public static function boundedRange(string $paramName): array
    {
        return self::BOUNDED_PARAMS[$paramName] ?? throw new InvalidArgumentException('Réglage non borné : ' . $paramName);
    }

    /**
     * Version, diagnostic et réglages d'une caméra en UNE lecture. Les GPIO 102 et 103 (adresse e-mail,
     * notification) ne sont jamais demandés à la base.
     *
     * @return array{
     *     version: string|null, version_at: string|null, diag: string, diag_at: string|null,
     *     settings: array<string, array{value: string, changed_at: string|null}>
     * }
     */
    public function getCameraSnapshot(string $slug): array
    {
        $module = $this->getModule($slug);
        $gpios = [100, self::DIAG_GPIO];
        foreach (GalleryCameraSettings::NAMES as $name) {
            $gpios[] = self::PARAM_GPIO_MAP[$name];
        }
        $rows = $this->fetchAll(
            "SELECT gpio, state, requestTime FROM `{$module['table']}` WHERE board = :board AND gpio IN (" . implode(', ', $gpios) . ') ORDER BY id ASC',
            [':board' => $module['board']]
        );
        $byGpio = [];
        foreach ($rows as $row) {
            $byGpio[(int) $row['gpio']] = [
                'value' => trim((string) ($row['state'] ?? '')),
                'changed_at' => isset($row['requestTime']) ? (string) $row['requestTime'] : null,
            ];
        }

        $settings = [];
        foreach (GalleryCameraSettings::NAMES as $name) {
            $row = $byGpio[self::PARAM_GPIO_MAP[$name]] ?? ['value' => '', 'changed_at' => null];
            $settings[$name] = $row['value'] === '' ? ['value' => self::PARAM_DEFAULTS[$name], 'changed_at' => $row['changed_at']] : $row;
        }
        $version = $byGpio[100]['value'] ?? '';

        return [
            'version' => $version === '' ? null : $version,
            // Réécrit à chaque réveil : contact propre à la caméra (voir GalleryCameraStatus::contact()).
            'version_at' => $version === '' ? null : $byGpio[100]['changed_at'],
            'diag' => $byGpio[self::DIAG_GPIO]['value'] ?? '',
            'diag_at' => $byGpio[self::DIAG_GPIO]['changed_at'] ?? null,
            'settings' => $settings,
        ];
    }

    /**
     * Écrit les réglages d'une ou plusieurs caméras en une transaction (tout ou rien). La ligne d'un
     * GPIO absent est créée, y compris celle de `sleepTime`. Valeurs déjà validées par l'appelant
     * ({@see GalleryCameraSettings::validate()}).
     *
     * @param array<string, array<string, string>> $changes slug => [réglage => valeur]
     */
    public function saveCameraSettings(array $changes): void
    {
        foreach ($changes as $slug => $settings) {
            $this->getModule($slug);
            foreach (array_keys($settings) as $name) {
                if (!GalleryCameraSettings::isSetting($name)) {
                    throw new InvalidArgumentException('Réglage de caméra inconnu : ' . $name);
                }
            }
        }
        $this->executeInTransaction(function () use ($changes): void {
            foreach ($changes as $slug => $settings) {
                foreach ($settings as $name => $value) {
                    $gpio = self::PARAM_GPIO_MAP[$name];
                    $this->ensureRow($slug, $gpio, $name);
                    $this->updateByGpio($slug, $gpio, $value);
                }
            }
        });
    }

    public function updateCameraDiag(string $slug, string $encoded): void
    {
        $this->ensureRow($slug, self::DIAG_GPIO, 'camDiag');
        $this->updateByGpio($slug, self::DIAG_GPIO, $encoded);
    }

    public function getCameraDiag(string $slug): string
    {
        $module = $this->getModule($slug);
        $value = $this->fetchScalar(
            "SELECT state FROM `{$module['table']}` WHERE board = :board AND gpio = :gpio LIMIT 1",
            [':board' => $module['board'], ':gpio' => self::DIAG_GPIO]
        );

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Crée la ligne d'un GPIO ajouté après coup : les tables historiques n'ont que les GPIO 100-108
     * et updateByGpio() ne fait qu'un UPDATE. Évite une migration (la ligne naît au premier usage).
     */
    private function ensureRow(string $slug, int $gpio, string $name): void
    {
        $module = $this->getModule($slug);
        $table = $module['table'];
        $params = [':board' => $module['board'], ':gpio' => $gpio];
        if ($this->fetchOne("SELECT id FROM `{$table}` WHERE board = :board AND gpio = :gpio LIMIT 1", $params) !== null) {
            return;
        }
        $this->execute("INSERT INTO `{$table}` (board, gpio, name, state) VALUES (:board, :gpio, :name, '')", $params + [':name' => $name]);
    }

    public function updateFirmwareVersion(string $slug, string $version): void
    {
        $this->updateByGpio($slug, 100, $version);
    }
}
