-- Journal des interventions (aligné migrations/2026_12_site_journal.sql)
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
