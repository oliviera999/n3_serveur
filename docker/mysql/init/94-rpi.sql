-- Raspberry Pi + BME280 - schema local Docker
-- Voir migrations/2026_12_rpi_tables.sql (source de vérité) et docs/API_RPI.md.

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
