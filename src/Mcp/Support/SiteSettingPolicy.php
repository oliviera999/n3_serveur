<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Ce que le connecteur peut faire de chaque réglage du site (`OperationalSettingsCatalog`) :
 * modifier sans code, modifier avec un code, ou rien (avec la raison donnée à la personne).
 *
 * Listes EXPLICITES, jamais de préfixe : un réglage ajouté au catalogue reste refusé tant qu'il n'est
 * pas classé ici, et SiteSettingPolicyTest échoue pour le rappeler.
 */
final class SiteSettingPolicy
{
    public const WITHOUT_CODE = 'without_code';
    public const WITH_CODE = 'with_code';
    public const REFUSED = 'refused';

    /** @var list<string> */
    public const WITHOUT_CODE_KEYS = [
        'GALLERY_NORMALIZE_ENABLED',
        'GALLERY_NORMALIZE_STRENGTH',
        'GALLERY_NORMALIZE_MAX_PER_RUN',
        'GALLERY_NIGHT_LUMA',
        'STATS_EXCLUDE_DHT_FALLBACK',
        'MSP_FROST_ALERT_THRESHOLD_C',
        'MSP_HEAT_ALERT_THRESHOLD_C',
        'MSP_RAIN_WET_THRESHOLD',
    ];

    /**
     * Peuvent faire taire une alerte utile.
     *
     * @var list<string>
     */
    public const WITH_CODE_KEYS = [
        'AQUA_LOW_LEVEL_THRESHOLD',
        'RESERVE_LOW_LEVEL_THRESHOLD',
        'FLOOD_DEBOUNCE_SEC',
        'FLOOD_COOLDOWN_SEC',
        'FLOOD_HYST_CM',
        'FLOOD_RESET_STABLE_SEC',
        'FLOOD_MAX_READING_AGE_SEC',
        'SENSOR_ABSENT_MIN_READINGS',
        'SENSOR_FROZEN_MIN_READINGS',
        'SENSOR_FROZEN_MIN_SECONDS',
        'OFFLINE_MISSED_WAKEUPS',
        'HEARTBEAT_OFFLINE_THRESHOLD_SECONDS',
        'CLOCK_DRIFT_ALERT_SECONDS',
        'OTA_SILENT_AFTER_DOWNLOAD_WAKEUPS',
        'NOTIF_MODE',
        'NOTIF_DISABLED_CATEGORIES',
    ];

    private const WHY_CLEAN = 'Le nettoyage automatique efface des mesures sans retour possible.';
    private const WHY_TIDE = 'Ce réglage commande les coupures automatiques de la pompe de l\'aquarium.';
    private const WHY_SECURITY = 'Réglage de sécurité : une erreur peut couper la communication avec les cartes ou les caméras.';
    private const WHY_OTA_CHANNEL = 'La mise en pause des mises à jour se fait avec l\'outil iot_ota_channel.';
    private const WHY_MIGRATE = 'Ce réglage commande les modifications automatiques de la base de données.';
    private const WHY_LOGS = 'Ce réglage touche aux journaux, dont dépend le diagnostic des pannes.';
    private const WHY_CRON = 'Ce réglage commande la cadence des tâches automatiques du site.';

    /** @var array<string, string> réglage => raison du refus */
    public const REFUSED_KEYS = [
        'CLEAN_MIN_TEMP_EAU' => self::WHY_CLEAN,
        'CLEAN_MAX_TEMP_EAU' => self::WHY_CLEAN,
        'CLEAN_MIN_TEMP_AIR' => self::WHY_CLEAN,
        'CLEAN_MIN_HUMIDITE' => self::WHY_CLEAN,
        'CLEAN_MIN_EAU_AQUARIUM' => self::WHY_CLEAN,
        'CLEAN_MAX_EAU_AQUARIUM' => self::WHY_CLEAN,
        'CLEAN_MIN_EAU_RESERVE' => self::WHY_CLEAN,
        'CLEAN_MAX_EAU_RESERVE' => self::WHY_CLEAN,
        'TIDE_STDDEV_THRESHOLD' => self::WHY_TIDE,
        'TIDE_MAX_PUMP_CUTS_PER_DAY' => self::WHY_TIDE,
        'OTA_PAUSED_CHANNELS' => self::WHY_OTA_CHANNEL,
        'OTA_CANARY_CHANNELS' => self::WHY_SECURITY . ' Pour retenir une mise à jour, utiliser iot_ota_channel.',
        'OTA_CANARY_BOARDS' => self::WHY_SECURITY . ' Pour retenir une mise à jour, utiliser iot_ota_channel.',
        'OTA_REQUIRE_AUTH' => self::WHY_SECURITY,
        'FIRMWARE_RATE_LIMIT_MAX' => self::WHY_SECURITY,
        'FIRMWARE_RATE_LIMIT_WINDOW' => self::WHY_SECURITY,
        'FIRMWARE_STATE_REQUIRE_KEY' => self::WHY_SECURITY,
        'GALLERY_UPLOAD_RATE_LIMIT_SECONDS' => self::WHY_SECURITY,
        'GALLERY_SYNC_ONLINE_WINDOW_SECONDS' => self::WHY_SECURITY,
        'SIG_VALID_WINDOW' => self::WHY_SECURITY,
        'FIRMWARE_FLAT_STATE_MODE' => 'Ce réglage décide quelle configuration est imposée aux cartes de la serre et de la météo.',
        'AUTO_MIGRATE_ENABLED' => self::WHY_MIGRATE,
        'AUTO_MIGRATE_INTERVAL_SECONDS' => self::WHY_MIGRATE,
        'AUTO_MIGRATE_EXCLUDE' => self::WHY_MIGRATE,
        'LOG_LEVEL' => self::WHY_LOGS,
        'LOG_MASK_IP' => 'Ce réglage protège les adresses des visiteurs dans les journaux.',
        'LOG_ROTATE_DAYS' => self::WHY_LOGS,
        'LOG_RETENTION_DAYS' => self::WHY_LOGS,
        'HMAC_AUDIT_ROTATE_DAYS' => self::WHY_LOGS,
        'CRON_HOURLY_INTERVAL_SECONDS' => self::WHY_CRON,
        'GALLERY_NORMALIZE_INTERVAL_SECONDS' => self::WHY_CRON,
        'GALLERY_NORMALIZE_JPEG_QUALITY' => 'Ce réglage change le poids des photos stockées sur le serveur, dont l\'espace est limité.',
    ];

    /** Classement d'un réglage, ou null s'il n'est classé nulle part (il est alors refusé). */
    public static function classify(string $key): ?string
    {
        return match (true) {
            in_array($key, self::WITHOUT_CODE_KEYS, true) => self::WITHOUT_CODE,
            in_array($key, self::WITH_CODE_KEYS, true) => self::WITH_CODE,
            isset(self::REFUSED_KEYS[$key]) => self::REFUSED,
            default => null,
        };
    }

    public static function refusalReason(string $key): string
    {
        return self::REFUSED_KEYS[$key] ?? 'Ce réglage n\'a pas encore été classé pour le connecteur.';
    }

    /** Valeur montrée à la personne : un seuil optionnel sans valeur est « désactivé ». */
    public static function display(mixed $value): mixed
    {
        return $value ?? 'désactivé';
    }

    public static function originLabel(string $origin): string
    {
        return match ($origin) {
            'database' => 'base du site',
            'env' => 'fichier .env',
            default => 'défaut du code',
        };
    }
}
