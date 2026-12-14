-- ============================================================================
-- iotDevices.admin_only — appareil réservé aux administrateurs (serveur 6.69.0)
-- ============================================================================
-- 1 = l'appareil n'apparaît que pour les administrateurs : absent du sélecteur, du choix
-- par défaut et de l'API publique des pages de suivi ; accès direct refusé aux autres
-- (Raspberry : page /rpi → appareil par défaut, API /rpi/api/realtime/* → 404).
-- Réglé depuis /rpi-control (bascule « Réservé aux admins », administrateurs seulement).
--
-- Fichier ADDITIF (ADD COLUMN, valeur par défaut 0 = public, aucune donnée modifiée) :
-- appliqué seul par le CRON (AutoMigrateCommand) ou via l'outil MCP iot_migrate. Tant qu'il
-- manque, tout reste public et la bascule répond 409.
-- Docker local : colonne déjà présente dans docker/mysql/init/93-iot-devices.sql.
-- ============================================================================

ALTER TABLE `iotDevices`
    ADD COLUMN `admin_only` TINYINT(1) NOT NULL DEFAULT 0 AFTER `active`;

-- Vérification :
-- SELECT device_id, label, admin_only FROM iotDevices WHERE family = 'rpi';
