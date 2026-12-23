<?php

declare(strict_types=1);

namespace App\Repository;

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
