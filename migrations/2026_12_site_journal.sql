-- Journal des interventions du site (entretien, matériel, réglages, pannes, observations) — serveur 6.77.0.
-- Alimenté par iot_journal_write et par les outils MCP qui changent un réglage ; lu par iot_journal.
-- `deleted_at` masque une entrée sans l'effacer. Aucun secret ni adresse e-mail (refusés par le serveur).
-- Additive : appliquée seule par le CRON AutoMigrate / iot_migrate.
CREATE TABLE IF NOT EXISTS `site_journal` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `occurred_at` DATETIME NOT NULL,
    `family` VARCHAR(16) NOT NULL,
    `kind` VARCHAR(16) NOT NULL,
    `text` VARCHAR(500) NOT NULL,
    `author` VARCHAR(64) NOT NULL,
    `author_id` INT DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `deleted_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_site_journal_time` (`occurred_at`),
    KEY `idx_site_journal_family` (`family`, `occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
