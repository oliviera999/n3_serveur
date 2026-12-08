-- Raspberry Pi + BME280 - schema local Docker
-- Voir migrations/2026_12_rpi_tables.sql et migrations/2026_12_rpi_tables_devices.sql
-- (sources de vérité) et docs/API_RPI.md.

CREATE TABLE IF NOT EXISTS `rpiData` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `sensor`       VARCHAR(30) NULL,
    `version`      VARCHAR(30) NULL,
    `device`       VARCHAR(30) NULL DEFAULT NULL,
    `TempAir`      DOUBLE NULL,
    `Humidite`     DOUBLE NULL,
    `Pression`     DOUBLE NULL,
    `TempCpu`      DOUBLE NULL,
    `ChargeCpu`    DOUBLE NULL,
    `Rssi`         INT NULL,
    `I2cErreurs`   INT NULL,
    `Uptime`       BIGINT NULL,
    `reading_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `received_at`  DATETIME NULL DEFAULT NULL,
    KEY `idx_rpiData_reading_time` (`reading_time`),
    KEY `idx_rpiData_device_time` (`device`, `reading_time`),
    KEY `idx_rpiData_device_received` (`device`, `received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rpiDataTest` LIKE `rpiData`;
