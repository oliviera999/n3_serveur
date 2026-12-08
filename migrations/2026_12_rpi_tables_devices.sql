-- ============================================================================
-- Raspberry Pi multi-appareils — colonnes `device` et `received_at` (serveur 6.67.0)
-- ============================================================================
-- Plusieurs Raspberry Pi postent dans la même table (`rpiData` en prod, `rpiDataTest`
-- en rpi_test). Chaque Pi s'identifie par le champ POST optionnel `device`
-- (≤ 30 caractères, [A-Za-z0-9-]) ; sans lui (client 1.0.0), la colonne reste NULL et
-- la mesure est rattachée au « Raspberry principal (sans identifiant) ».
--
-- `received_at` = heure de RÉCEPTION par le serveur. `reading_time` devient l'heure de
-- MESURE : égale à la réception, sauf si le Pi envoie `measured_at` (mesure rejouée
-- depuis sa file locale, acceptée sur [maintenant − 24 h ; maintenant + 5 min]).
-- La santé (en ligne, uptime) se calcule sur `received_at` ; les lignes antérieures à
-- cette migration (received_at NULL) retombent sur `reading_time`.
--
-- Index (mêmes noms sur les deux tables, comme `CREATE TABLE … LIKE` du schéma Docker) :
-- (device, reading_time) pour les pages / API / graphiques par appareil,
-- (device, received_at) pour la santé par appareil.
--
-- Fichier ADDITIF (ALTER TABLE … ADD COLUMN / ADD KEY uniquement, colonnes NULLables,
-- aucune donnée modifiée) : appliqué seul par le CRON (AutoMigrateCommand) ou via l'outil
-- MCP iot_migrate. Nom choisi pour être trié APRÈS 2026_12_rpi_tables.sql (création des
-- tables). Une seule instruction par table : soit tout est appliqué, soit rien.
-- Erreur attendue si déjà appliqué à la main : `Duplicate column name 'device'`.
-- Docker local : colonnes déjà présentes dans docker/mysql/init/94-rpi.sql.
-- Contrat : docs/API_RPI.md.
-- ============================================================================

ALTER TABLE `rpiData`
    ADD COLUMN `device` VARCHAR(30) NULL DEFAULT NULL AFTER `version`,
    ADD COLUMN `received_at` DATETIME NULL DEFAULT NULL AFTER `reading_time`,
    ADD KEY `idx_rpiData_device_time` (`device`, `reading_time`),
    ADD KEY `idx_rpiData_device_received` (`device`, `received_at`);

ALTER TABLE `rpiDataTest`
    ADD COLUMN `device` VARCHAR(30) NULL DEFAULT NULL AFTER `version`,
    ADD COLUMN `received_at` DATETIME NULL DEFAULT NULL AFTER `reading_time`,
    ADD KEY `idx_rpiData_device_time` (`device`, `reading_time`),
    ADD KEY `idx_rpiData_device_received` (`device`, `received_at`);

-- Vérification :
-- SHOW COLUMNS FROM `rpiData` LIKE 'device';
-- SHOW INDEX FROM `rpiData`;
