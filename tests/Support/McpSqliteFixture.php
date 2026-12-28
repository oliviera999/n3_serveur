<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Mcp\McpConfig;
use PDO;

/**
 * Base SQLite en mémoire pour les tests unitaires du connecteur MCP : tables OAuth
 * (équivalent SQLite de migrations/2026_11_mcp_oauth.sql), `n3_users`, données et
 * sorties FFP3 (prod + test), données N3PP / MSP1 / énergie minimales.
 */
final class McpSqliteFixture
{
    public const PASSWORD = 'motdepasse-test';

    public static function pdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        foreach (self::schema() as $sql) {
            $pdo->exec($sql);
        }
        $hash = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $insert = $pdo->prepare(
            'INSERT INTO n3_users (id, username, email, display_name, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([1, 'lecteur', 'lecteur@example.test', 'Lecteur', $hash, 'reader', 1]);
        $insert->execute([2, 'operateur', 'operateur@example.test', 'Opérateur', $hash, 'operator', 1]);
        $insert->execute([3, 'admin', 'admin@example.test', 'Admin', $hash, 'admin', 1]);
        $insert->execute([4, 'ancien', null, null, $hash, 'operator', 0]);

        return $pdo;
    }

    /**
     * @param array<string, scalar> $overrides
     */
    public static function config(array $overrides = []): McpConfig
    {
        return new McpConfig(array_merge([
            'MCP_ENABLED' => 'true',
            'MCP_PUBLIC_BASE_URL' => 'https://iot.example.test',
        ], $overrides));
    }

    /**
     * Jeton d'accès valide (lié au mot de passe courant) pour les tests HTTP.
     */
    public static function accessToken(PDO $pdo, int $userId, string $scope, string $resource): string
    {
        $token = \App\OAuth\AuthorizationServer::randomToken();
        $epoch = (new \App\Repository\UserRepository($pdo))->credentialEpoch($userId);
        (new \App\Repository\McpOAuthRepository($pdo))->storeToken(
            \App\OAuth\AuthorizationServer::hash($token),
            'access',
            bin2hex(random_bytes(16)),
            'client-test',
            $userId,
            $scope,
            $resource,
            3600,
            $epoch
        );

        return $token;
    }

    public static function seedFfp3(PDO $pdo, string $table = 'ffp3Data', int $rows = 12): void
    {
        $stmt = $pdo->prepare("INSERT INTO {$table} (sensor, version, TempAir, Humidite, TempEau, EauAquarium, EauReserve, EauPotager, diffMaree, etatPompeAqua, mail, reading_time) VALUES ('ffp3', '15.31', ?, 60, ?, ?, 400, 300, ?, 1, 'secret@example.org', ?)");
        for ($i = $rows - 1; $i >= 0; $i--) {
            $stmt->execute([24 + $i * 0.1, 25 - $i * 0.05, 180 + ($i % 4) * 10, ($i % 2 === 0) ? 3 : -3, date('Y-m-d H:i:s', time() - $i * 600)]);
        }
    }

    /** Toutes les tables outputs (prod + variantes), dans l'ordre de TableValidator::OUTPUT_TABLES. */
    public const OUTPUT_TABLES = [
        'ffp3Outputs', 'ffp3Outputs2', 'ffp3Outputs3', 'ffp3OutputsS3', 'ffp3OutputsS3Test',
        'n3ppOutputs', 'n3ppOutputsTest', 'msp1Outputs', 'msp1OutputsTest',
    ];

    /**
     * Sème toutes les tables outputs (FFP3 board 1, N3PP board 3, MSP1 board 2) avec
     * des valeurs connues, pour vérifier qu'une écriture n'atteint que la table attendue.
     */
    public static function seedAllOutputs(PDO $pdo): void
    {
        foreach (['ffp3Outputs', 'ffp3Outputs2', 'ffp3Outputs3', 'ffp3OutputsS3', 'ffp3OutputsS3Test'] as $table) {
            self::seedOutputs($pdo, $table);
        }
        $sensor = static function (string $table, int $board, array $rows) use ($pdo): void {
            $stmt = $pdo->prepare("INSERT INTO {$table} (name, board, gpio, state, requestTime) VALUES (?, ?, ?, ?, ?)");
            foreach ($rows as [$gpio, $name, $state]) {
                $stmt->execute([$name, $board, $gpio, $state, date('Y-m-d H:i:s', time() - 3600)]);
            }
        };
        foreach (['n3ppOutputs', 'n3ppOutputsTest'] as $t) {
            $sensor($t, 3, [[102, 'SeuilSec', '1500'], [104, 'HeureArrosage', '7'], [105, 'tempsArrosage', '5'], [107, 'FreqWakeUp', '600']]);
        }
        foreach (['msp1Outputs', 'msp1OutputsTest'] as $t) {
            $sensor($t, 2, [[104, 'ServoHB', '90'], [105, 'ServoGD', '90'], [107, 'FreqWakeUp', '600'], [111, 'ServoModeAuto', '1']]);
        }
    }

    /**
     * Empreinte de toutes les tables outputs (pour prouver qu'aucune n'a changé).
     *
     * @return array<string, string>
     */
    public static function outputsSnapshot(PDO $pdo): array
    {
        $out = [];
        foreach (self::OUTPUT_TABLES as $table) {
            $out[$table] = md5((string) json_encode($pdo->query("SELECT gpio, state FROM {$table} ORDER BY id")->fetchAll()));
        }

        return $out;
    }

    public static function seedOutputs(PDO $pdo, string $table): void
    {
        $stmt = $pdo->prepare("INSERT INTO {$table} (board, gpio, name, state, requestTime, lastModifiedBy) VALUES ('1', ?, ?, ?, ?, 'esp32')");
        foreach ([
            [2, 'Radiateur', '0'], [15, 'Lumiere', '0'], [16, 'Pompe aquarium', '1'], [18, 'Pompe reserve', '0'],
            [100, 'mail', 'secret@example.org'], [101, 'mailNotif', 'checked'], [104, 'chauffageThreshold', '24'],
            [108, 'bouffePetits', '3'], [109, 'bouffeGros', '0'], [110, 'resetMode', '0'], [117, 'ForcePompeAquarium', '0'],
        ] as [$gpio, $name, $state]) {
            $stmt->execute([$gpio, $name, $state, date('Y-m-d H:i:s', time() - 3600)]);
        }
    }

    /**
     * @return list<string>
     */
    private static function schema(): array
    {
        $ffp3Data = static fn (string $t): string => "CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT, sensor TEXT, version TEXT,"
            . ' TempAir REAL, Humidite REAL, TempEau REAL, EauPotager REAL, EauAquarium REAL, EauReserve REAL, diffMaree REAL,'
            . ' tideEvent TEXT, tideTrend INTEGER, tideNoiseMm INTEGER, tideWindowMs INTEGER, tideExtremeMm INTEGER, Luminosite REAL,'
            . ' etatPompeAqua INTEGER, etatPompeTank INTEGER, etatHeat INTEGER, etatUV INTEGER, bouffeMatin INTEGER, bouffeMidi INTEGER,'
            . ' bouffePetits INTEGER, bouffeGros INTEGER, aqThreshold INTEGER, tankThreshold INTEGER, chauffageThreshold REAL,'
            . ' mail TEXT, mailNotif TEXT, resetMode INTEGER, bouffeSoir INTEGER, tempsGros INTEGER, tempsPetits INTEGER,'
            . ' tempsRemplissageSec INTEGER, limFlood INTEGER, WakeUp INTEGER, FreqWakeUp INTEGER, configSynced INTEGER,'
            . ' Pression REAL, post_id TEXT, reading_time TEXT NOT NULL)';
        $outputs = static fn (string $t): string => "CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT, board TEXT NOT NULL,"
            . ' gpio INTEGER NOT NULL, name TEXT, state TEXT, description TEXT, requestTime TEXT, lastModifiedBy TEXT)';
        $sensorOutputs = static fn (string $t): string => "CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT,"
            . ' board INTEGER NOT NULL, gpio INTEGER NOT NULL, state TEXT, requestTime TEXT)';
        // Schéma réel : ffp3Heartbeat* date ses lignes dans `timestamp`, n3pp/msp1 dans `reading_time`
        // (HeartbeatMonitorRepository::timeColumnFor) ; colonnes enrichies de 2026_11_contact_diagnostics.sql.
        $heartbeat = static fn (string $t): string => "CREATE TABLE {$t} (id INTEGER PRIMARY KEY AUTOINCREMENT, uptime INTEGER,"
            . ' freeHeap INTEGER, minHeap INTEGER, reboots INTEGER, rssi INTEGER, version TEXT, resetReason TEXT, partition TEXT,'
            . ' otaState TEXT, failedBoots INTEGER, safeMode INTEGER, clockOffsetS INTEGER, wifiConnectMs INTEGER, wifiAttempts INTEGER,'
            . ' maxBlock INTEGER, idlePct INTEGER, nvsUsedPct INTEGER,'
            . ' `' . \App\Repository\HeartbeatMonitorRepository::timeColumnFor($t) . '` TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)';

        $sql = [
            $ffp3Data('ffp3Data'), $ffp3Data('ffp3Data2'),
            $outputs('ffp3Outputs'), $outputs('ffp3Outputs2'), $outputs('ffp3Outputs3'), $outputs('ffp3OutputsS3'), $outputs('ffp3OutputsS3Test'),
            $heartbeat('ffp3Heartbeat'), $heartbeat('ffp3Heartbeat2'), $heartbeat('n3ppHeartbeat'), $heartbeat('msp1Heartbeat'),
            // Diagnostic des pertes de contact (migrations/2026_11_contact_diagnostics.sql, équivalents SQLite).
            'CREATE TABLE device_contacts (id INTEGER PRIMARY KEY AUTOINCREMENT, received_at TEXT NOT NULL, family TEXT NOT NULL,'
                . ' env TEXT NOT NULL, kind TEXT NOT NULL, accepted INTEGER NOT NULL, http_status INTEGER NOT NULL, auth_mode TEXT,'
                . ' reject_reason TEXT, ts_received INTEGER, clock_offset_s INTEGER, firmware_version TEXT, post_id TEXT, ip TEXT)',
            'CREATE TABLE ota_events (id INTEGER PRIMARY KEY AUTOINCREMENT, occurred_at TEXT NOT NULL, ip TEXT, path TEXT NOT NULL,'
                . ' channel TEXT NOT NULL, kind TEXT NOT NULL, board TEXT, firmware_version TEXT, range_header TEXT, http_status INTEGER NOT NULL,'
                . ' bytes_sent INTEGER NOT NULL DEFAULT 0, file_size INTEGER, duration_ms INTEGER, complete INTEGER NOT NULL DEFAULT 0, note TEXT)',
            'CREATE TABLE ota_releases (id INTEGER PRIMARY KEY AUTOINCREMENT, target TEXT NOT NULL, channel TEXT NOT NULL, board TEXT NOT NULL,'
                . ' version TEXT NOT NULL, hash TEXT, size INTEGER, bin_url TEXT, published_at TEXT NOT NULL, detected_at TEXT NOT NULL,'
                . ' author TEXT, source TEXT NOT NULL DEFAULT \'cron\')',
            'CREATE TABLE device_events (id INTEGER PRIMARY KEY AUTOINCREMENT, received_at TEXT NOT NULL, family TEXT NOT NULL, env TEXT NOT NULL,'
                . ' board TEXT, firmware_version TEXT, source TEXT NOT NULL, seq INTEGER, device_ts INTEGER, uptime_s INTEGER, event TEXT NOT NULL,'
                . ' detail TEXT, UNIQUE (family, env, board, source, seq))',
            'CREATE TABLE n3ppData (id INTEGER PRIMARY KEY AUTOINCREMENT, sensor TEXT, version TEXT, TempAir REAL, Humidite REAL,'
                . ' Pression REAL, Luminosite REAL, Humid1 REAL, Humid2 REAL, Humid3 REAL, Humid4 REAL, HumidMoy REAL, PontDiv INTEGER,'
                . ' WakeUp INTEGER, ArrosageManu INTEGER, SeuilSec INTEGER, FreqWakeUp INTEGER, SeuilPontDiv INTEGER, mail TEXT,'
                . ' mailNotif TEXT, HeureArrosage INTEGER, resetMode INTEGER, etatPompe INTEGER, tempsArrosage INTEGER, bootCount INTEGER,'
                . ' reading_time TEXT NOT NULL)',
            $sensorOutputs('n3ppOutputs'), $sensorOutputs('n3ppOutputsTest'), $sensorOutputs('msp1Outputs'), $sensorOutputs('msp1OutputsTest'),
            'CREATE TABLE Boards (board TEXT PRIMARY KEY, last_request TEXT)',
            'CREATE TABLE n3_users (id INTEGER PRIMARY KEY, username TEXT UNIQUE, email TEXT, display_name TEXT, password_hash TEXT,'
                . ' role TEXT, is_active INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT, last_login_at TEXT)',
            'CREATE TABLE notification_log (id INTEGER PRIMARY KEY AUTOINCREMENT, alert_key TEXT, severity TEXT, category TEXT,'
                . ' recipient TEXT, subject TEXT, sent_at TEXT)',
            'CREATE TABLE error_alerts (id INTEGER PRIMARY KEY AUTOINCREMENT, message TEXT, normalized_message TEXT, context TEXT,'
                . ' created_at TEXT, alerted_at TEXT)',
            'CREATE TABLE mcp_oauth_clients (client_id TEXT PRIMARY KEY, client_name TEXT, redirect_uris TEXT NOT NULL,'
                . ' grant_types TEXT, token_endpoint_auth_method TEXT, software_id TEXT, created_at TEXT, last_used_at TEXT)',
            'CREATE TABLE mcp_oauth_cimd_cache (url_hash TEXT PRIMARY KEY, client_id TEXT, document TEXT, fetched_at TEXT, expires_at TEXT)',
            'CREATE TABLE mcp_oauth_codes (code_hash TEXT PRIMARY KEY, client_id TEXT, user_id INTEGER, redirect_uri TEXT, scope TEXT,'
                . ' resource TEXT, code_challenge TEXT, expires_at TEXT, used_at TEXT, created_at TEXT)',
            'CREATE TABLE mcp_oauth_tokens (token_hash TEXT PRIMARY KEY, token_type TEXT, family_id TEXT, client_id TEXT, user_id INTEGER,'
                . ' scope TEXT, resource TEXT, credential_epoch TEXT, expires_at TEXT, revoked_at TEXT, created_at TEXT, last_used_at TEXT)',
            'CREATE TABLE mcp_control_plans (plan_id TEXT PRIMARY KEY, user_id INTEGER, client_id TEXT, env TEXT, family TEXT, gpio INTEGER, target_key TEXT,'
                . ' action TEXT, before_state TEXT, target_state TEXT, payload TEXT, expires_at TEXT, applied_at TEXT, created_at TEXT)',
            // Équivalents SQLite de migrations/2026_11_mcp_exploitation.sql.
            'CREATE TABLE mcp_memory (id INTEGER PRIMARY KEY AUTOINCREMENT, scope TEXT NOT NULL, user_id INTEGER, owner_key INTEGER NOT NULL DEFAULT 0,'
                . ' subject TEXT NOT NULL, content TEXT NOT NULL, tags TEXT NOT NULL DEFAULT \'\', created_by INTEGER, created_at TEXT, updated_at TEXT,'
                . ' verified_at TEXT, UNIQUE (scope, owner_key, subject))',
            'CREATE TABLE mcp_health_reports (id INTEGER PRIMARY KEY AUTOINCREMENT, generated_at TEXT NOT NULL, status TEXT NOT NULL,'
                . ' summary TEXT NOT NULL, reasons TEXT NOT NULL, report TEXT NOT NULL, trigger_source TEXT NOT NULL DEFAULT \'cron\','
                . ' emailed INTEGER NOT NULL DEFAULT 0)',
            // Mode productivité (migrations/2026_11_mcp_productivite.sql).
            'CREATE TABLE mcp_confirmations (confirmation_id TEXT PRIMARY KEY, user_id INTEGER NOT NULL, client_id TEXT NOT NULL,'
                . ' tool TEXT NOT NULL, args_fingerprint TEXT NOT NULL, categories TEXT NOT NULL, summary_json TEXT NOT NULL,'
                . ' code_hmac TEXT NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, expires_at TEXT NOT NULL,'
                . ' consumed_at TEXT, created_at TEXT)',
            'CREATE TABLE mcp_confirm_unlocks (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_id TEXT NOT NULL,'
                . ' expires_at TEXT NOT NULL, created_at TEXT)',
            'CREATE TABLE mcp_scheduled_restores (id INTEGER PRIMARY KEY AUTOINCREMENT, family TEXT NOT NULL, env TEXT NOT NULL,'
                . ' target_key TEXT NOT NULL, gpio INTEGER NOT NULL, restore_value TEXT NOT NULL, restore_at TEXT NOT NULL,'
                . ' created_by INTEGER NOT NULL, reason TEXT, status TEXT NOT NULL DEFAULT \'pending\','
                . ' done_at TEXT, error_message TEXT, created_at TEXT)',
        ];
        // Équivalent SQLite de migrations/2026_12_site_journal.sql.
        $sql[] = 'CREATE TABLE site_journal (id INTEGER PRIMARY KEY AUTOINCREMENT, occurred_at TEXT NOT NULL, family TEXT NOT NULL,'
            . ' kind TEXT NOT NULL, text TEXT NOT NULL, author TEXT NOT NULL, author_id INTEGER, created_at TEXT NOT NULL, deleted_at TEXT)';
        $sql[] = EnergieSqliteSchema::createTableSql('energieData');

        return $sql;
    }
}
