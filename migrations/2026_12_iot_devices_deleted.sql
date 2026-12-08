-- Appareils supprimés depuis la supervision — serveur 6.68.0.
-- Le seed PHP d'IotDeviceRepository ne réinsère jamais un appareil noté ici (sans cela, un appareil
-- historique supprimé réapparaissait à l'écriture suivante). Redéclarer l'appareil efface la marque.
-- Additive : appliquée seule par le CRON AutoMigrate / iot_migrate ; aussi auto-créée par le repository.
CREATE TABLE IF NOT EXISTS `iotDevicesDeleted` (
    `device_id` VARCHAR(64) NOT NULL,
    `deleted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_by` VARCHAR(64) DEFAULT NULL,
    PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
