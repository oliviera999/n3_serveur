-- ============================================================================
-- Raspberry Pi + BME280 — tables `rpiData` / `rpiDataTest` (serveur 6.66.0)
-- ============================================================================
-- Famille « mesure seule » (comme le banc énergie : ni table outputs ni heartbeat) :
-- un Raspberry Pi lit un BME280 (I²C) et poste périodiquement (défaut : toutes les
-- 60 s) sur `/rpi/post-data` (prod → rpiData) ou `/rpi-test/post-data`
-- (env `rpi_test` → rpiDataTest).
--
-- Unités : TempAir °C, Humidite %, Pression hPa (pression ABSOLUE au capteur, non
-- ramenée au niveau de la mer), TempCpu °C (SoC du Raspberry), ChargeCpu = load
-- average 1 min, Rssi dBm, Uptime s. Toutes les colonnes de mesure sont NULLables
-- (champ absent / non numérique → NULL : la ligne est quand même enregistrée).
-- Contrat complet : docs/API_RPI.md.
--
-- Idempotent : CREATE TABLE IF NOT EXISTS uniquement — fichier ADDITIF, donc appliqué
-- seul par le CRON (AutoMigrateCommand) ou via l'outil MCP iot_migrate. Pas d'INSERT
-- navPages ici (il rendrait le fichier « non additif », cf. incident /energie du
-- 14/11/2026) : le lien de menu se pilote depuis /supervision.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `rpiData` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `sensor`       VARCHAR(30) NULL,
    `version`      VARCHAR(30) NULL,
    `TempAir`      DOUBLE NULL,
    `Humidite`     DOUBLE NULL,
    `Pression`     DOUBLE NULL,
    `TempCpu`      DOUBLE NULL,
    `ChargeCpu`    DOUBLE NULL,
    `Rssi`         INT NULL,
    `I2cErreurs`   INT NULL,
    `Uptime`       BIGINT NULL,
    `reading_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_rpiData_reading_time` (`reading_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rpiDataTest` LIKE `rpiData`;

-- Vérification :
-- SHOW CREATE TABLE `rpiData`;
-- SHOW CREATE TABLE `rpiDataTest`;
