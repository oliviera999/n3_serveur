# Migrations Base de Données — serveur n3 IoT

Scripts SQL pour la base MySQL de production (`oliviera_iot` sur iot.olution.info) et la stack Docker locale.

## Audit production 2026-05 (oliviera_iot3)

Comparaison dump prod vs serveur **5.1.3** : voir le plan d'audit dans le dépôt parent.

### Checklist rapide prod

| Élément | Script | Priorité |
|---------|--------|----------|
| Diagnostic initial | `00_diagnostic_prod.sql` | Avant toute migration |
| Bundle complet (phases 1–4) | `APPLY_PROD_AUDIT_2026.sql` | **Recommandé** (phpMyAdmin) |
| `post_id` ffp3Data–4 | `001_add_post_id.sql` | Critique |
| `post_id` ffp3DataS3* | `001b_add_post_id_s3.sql` | Critique |
| Colonnes config FFP3 | `ADD_MISSING_COLUMNS_v11.36.sql` | Critique |
| Heartbeats msp/n3pp | `CREATE_LEGACY_HEARTBEAT_TABLES.sql` | Critique |
| Poissonglouton | `CREATE_PGL_TABLES.sql` (+ `2026_06_pgl_heartbeat.sql` si HB 500) | Si appareil déployé — **0 table PGL** = exécuter ce script |
| Trigger OTA | `CREATE_FFP3_OTA_TRIGGER_TABLE.sql` | Recommandé (auto-créé en 5.1.3+) |
| Colonnes marée `tide*` | `002_add_tide_event_columns.sql` | Déjà OK sur prod (2026-05) |
| Doublons GPIO | `FIX_DUPLICATE_GPIO_ROWS.sql` puis `INIT_GPIO_BASE_ROWS.sql` | Si diagnostic le signale |
| Lignes fantômes gpio 16 + `UNIQUE(gpio)` | `FIX_GPIO16_NULL_DUPLICATES_2026_06.sql` | **Critique** si doublons `name=NULL` (purge + anti-récidive) |
| GPIO actionneurs N3PP (12 pompe, 13 arrosage) | `FIX_N3PP_GPIO_ACTUATORS_2026_07.sql` | **Recommandé** si prod utilise encore gpio=2 pour la pompe |
| **Bundle audit juillet 2026** | `2026_07_PROD_01` (+ `01a` S3 si `ffp3Data4` existe) → `02` → `03` → **`03b`** → **`03c`** (+ `04` indexes) | **Recommandé** post-backup |
| **Supervision & notifs (juin–juil. 2026)** — pas de bundle agrégé, exécuter les scripts individuels : `2026_07_nav_pages.sql`, `2026_07_nav_pages_gallery_users.sql`, `2026_07_server_settings.sql`, `2026_07_night_sleep_and_alert_gpio.sql`, `2026_07_veille_infinie_gpio.sql`, `2026_06_notification_policy_gpio.sql`, `2026_07_notification_log.sql`, `2026_07_notification_digest.sql` | **Recommandé** après le bundle PROD_01–04 (v6.9 → v6.22) |
| Banc énergie INA226 (`energieData` / `energieDataTest` + lien menu `energie`) | `2026_10_energie_tables.sql` | Avant de brancher le firmware `energie` (serveur 6.40.0) |
| Raspberry Pi + BME280 (`rpiData` / `rpiDataTest`) | `2026_12_rpi_tables.sql` | Avant de brancher le script Raspberry (serveur 6.66.0) — additive, appliquée par le CRON |
| Catalogue appareils (`iotDevices`) | `2026_10_iot_devices.sql` | Supervision 6.42.0 (auto-créée aussi par le repository) |
| Appareil réservé aux admins (`iotDevices.admin_only`) | `2026_12_iot_devices_admin_only.sql` | Serveur 6.69.0 — additive, appliquée par le CRON ; sans elle tout reste public |
| Journal des interventions (`site_journal`) | `2026_12_site_journal.sql` | Serveur 6.77.0 — additive, appliquée par le CRON ; sans elle `iot_journal` répond `table_missing` |
| Angles servo FFP3 (GPIO 118-123) | `tools/sql/migrate-gpio118-123-servo-angles-ffp3.sql` | Si prod antérieure à 5.3.9 (auto-créé depuis 5.3.9) |
| **Connecteur MCP + OAuth** (`mcp_oauth_*`, `mcp_control_plans`) | `2026_11_mcp_oauth.sql` | Avant `MCP_ENABLED=true` (serveur 6.51.0, voir `docs/MCP.md`) |
| Diagnostic d'écho ultrason FFP3 (`wlAqua*`, `wlPota*`) | `2026_11_ffp3_echo_diag.sql` | Recommandé (serveur 6.57.0 / ffp5cs 15.33) — sans elle, le diagnostic est ignoré |
| **Ressources heartbeat** (`maxBlock`, `idlePct`, `nvsUsedPct` sur les tables heartbeat) | `2026_11_heartbeat_resources.sql` | Recommandé (serveur 6.60.0 / ffp5cs 15.35) — colonnes ignorées tant qu'elles n'existent pas |
| **Diagnostic des pertes de contact** (`device_contacts`, `ota_events`, `ota_releases`, `device_events`, colonnes heartbeat) | `2026_11_contact_diagnostics.sql` | Recommandé (serveur 6.59.0 / ffp5cs 15.34) — les tables sont aussi créées à la première écriture ; les colonnes heartbeat enrichies ne le sont pas |
| Validation post-migration | `99_validate_prod.sql` | Après migration |

### Procédure phpMyAdmin (production)

1. **Backup** : export complet de `oliviera_iot`.
2. **Diagnostic** : exécuter `00_diagnostic_prod.sql` (lecture seule).
3. **Migration** : exécuter `APPLY_PROD_AUDIT_2026.sql`  
   — ou les scripts individuels dans l'ordre du tableau ci-dessus.
4. **Poissonglouton** : après `CREATE_PGL_TABLES`, remplacer le token placeholder :
   ```sql
   UPDATE pglBoards
   SET secret_url_token = '<token_fort_64_chars>'
   WHERE board_id = 'poissonglouton';
   ```
5. **Validation** : exécuter `99_validate_prod.sql` (ne plante pas si `ffp3Data` ou PGL absents).
6. **Hors SQL** : vérifier `API_SIG_SECRET` dans le `.env` prod (aligné firmwares HMAC).

**Erreurs attendues si migration partielle** : `Duplicate column name`, `Duplicate key name` — ignorer le bloc concerné.

**Attention** : `ALTER TABLE ffp3Data` (~1 M lignes) peut prendre plusieurs minutes.

**Élagage N3PP (`03`)** : ne pas exécuter le DELETE monolithique niveau 1a dans phpMyAdmin
(~1,8 M lignes → `#2006 MySQL server has gone away`). Utiliser `2026_07_PROD_03b_prune_n3pp_double_post_batched.sql`
(blocs INSERT B.01–B.19 un par un, puis répéter le bloc C jusqu'à `reste_a_supprimer = 0`), puis `03c`.

**Automatisation SSH** (recommandé) :

```bash
cd /home4/oliviera/iot.olution.info   # racine dépôt serveur
git pull                              # récupère le script + migrations
php tools/run-prod-prune-n3pp.php --test-connection
bash tools/run-prod-prune-n3pp.sh --confirm --with-indexes --with-validate
```

Simulation sans écriture : `bash tools/run-prod-prune-n3pp.sh --dry-run`

Journal : `var/log/prune-n3pp-*.log`

### Procédure CLI (SSH)

```bash
cd /home4/oliviera/iot.olution.info
mysql -u oliviera_iot -p oliviera_iot < migrations/00_diagnostic_prod.sql
mysql -u oliviera_iot -p oliviera_iot < migrations/APPLY_PROD_AUDIT_2026.sql
mysql -u oliviera_iot -p oliviera_iot < migrations/99_validate_prod.sql
```

### Docker local

Les init scripts `docker/mysql/init/` incluent désormais :

- `85-legacy-heartbeats.sql` — `msp1Heartbeat`, `n3ppHeartbeat`
- `88-gallery-sync.sql` — `gallerySyncSessions`
- `95-ffp3-ota-trigger.sql` — `ffp3OtaTrigger`
- `90-poissonglouton.sql` — `pglBoards`, `pglEvents`
- `92-energie.sql` — `energieData`, `energieDataTest` (banc INA226)
- `94-rpi.sql` — `rpiData`, `rpiDataTest` (Raspberry Pi + BME280)
- `00-schema.sql` — schéma `ffp3Data*` avec `tide*`, config et `post_id`

Après modification des init scripts : `local-docker.ps1 -Action down -v` puis `up` (reset volume).

---

## Marées min/max — colonnes `tide*` (2026-05-25)

Le firmware FFP5CS v13.81+ envoie : `tideEvent`, `tideTrend`, `tideNoiseMm`, `tideWindowMs`, `tideExtremeMm`.

```bash
mysql -u oliviera_iot -p oliviera_iot < migrations/002_add_tide_event_columns.sql
```

Tables : `ffp3Data`, `ffp3Data2`, `ffp3Data3`, `ffp3Data4`, `ffp3DataS3`, `ffp3DataS3Test`.

Sur la prod auditée (mai 2026), ces colonnes étaient **déjà présentes** — ne pas réexécuter si `SHOW COLUMNS ... LIKE 'tide%'` retourne 5 colonnes.

---

## Correction des doublons GPIO (2025-10-13)

### Problème

Des lignes vides avec `gpio=16` (et autres GPIO) se créent dans `ffp3Outputs`.

### Procédure

1. `FIX_DUPLICATE_GPIO_ROWS.sql` (nettoyage + contrainte UNIQUE)
2. `INIT_GPIO_BASE_ROWS.sql` (initialisation GPIO 2, 15, 16, 18, 100–116)

**Sauvegarde recommandée** :

```bash
mysqldump -u oliviera_iot -p oliviera_iot ffp3Outputs ffp3Outputs2 > backup_outputs_$(date +%Y%m%d).sql
```

### Vérification

```sql
SELECT gpio, COUNT(*) AS nb FROM ffp3Outputs GROUP BY gpio HAVING nb > 1;
SHOW INDEXES FROM ffp3Outputs WHERE Key_name = 'unique_gpio';
```

---

## Inventaire des scripts

| Fichier | Description |
|---------|-------------|
| `00_diagnostic_prod.sql` | Requêtes lecture seule (audit prod) |
| `001_add_post_id.sql` | `post_id` + index UNIQUE sur ffp3Data–4 |
| `001b_add_post_id_s3.sql` | `post_id` sur ffp3DataS3 / S3Test |
| `002_add_tide_event_columns.sql` | Colonnes marée sur ffp3Data* |
| `ADD_MISSING_COLUMNS_v11.36.sql` | tempsGros, WakeUp, Pression, configSynced… |
| `ADD_LASTMODIFIEDBY_COLUMN.sql` | Sync bidirectionnelle GPIO (souvent déjà en prod) |
| `ADD_N3PP_WAKEUP_COLUMNS.sql` | WakeUp n3pp (souvent déjà en prod) |
| `APPLY_PROD_AUDIT_2026.sql` | Bundle phases 1–4 audit 2026-05 |
| `2026_07_nav_pages.sql` | Table `navPages` (supervision v6.9–v6.22) |
| `2026_07_nav_pages_gallery_users.sql` | navPages — galerie / utilisateurs |
| `2026_07_server_settings.sql` | Table `serverSettings` |
| `2026_07_night_sleep_and_alert_gpio.sql` | GPIO seuils/nuit FFP3 (108–130) |
| `2026_07_veille_infinie_gpio.sql` | veilleInfinie MSP / N3PP |
| `2026_06_notification_policy_gpio.sql` | Politique de notification par GPIO |
| `99_validate_prod.sql` | Contrôles post-migration |
| `CREATE_LEGACY_HEARTBEAT_TABLES.sql` | msp1Heartbeat, n3ppHeartbeat |
| `CREATE_PGL_TABLES.sql` | Poissonglouton |
| `2026_10_energie_tables.sql` | Banc énergie INA226 : `energieData`, `energieDataTest` + entrée `navPages` `energie` |
| `2026_12_rpi_tables.sql` | Raspberry Pi + BME280 : `rpiData`, `rpiDataTest` |
| `CREATE_FFP3_OTA_TRIGGER_TABLE.sql` | Bouton « Vérifier OTA » |
| `CREATE_ERROR_ALERTS_TABLE.sql` | Alertes (auto-créée aussi par le code) |
| `2026_07_notification_log.sql` | Anti-spam notifications / cooldown (auto-créée aussi par `AlertThrottler`) |
| `2026_07_notification_digest.sql` | File digest notifications P3/P4 (auto-créée aussi par `NotificationDigest`) |
| `CREATE_TEST_TABLES.sql` | ffp3Data2 / Outputs2 / Heartbeat2 legacy |
| `FIX_DUPLICATE_GPIO_ROWS.sql` | Nettoyage doublons GPIO |
| `FIX_N3PP_GPIO_ACTUATORS_2026_07.sql` | GPIO 12/13 N3PP (pompe, arrosage manuel) prod + test |
| `INIT_GPIO_BASE_ROWS.sql` | Lignes GPIO de base |
| `CLEAN_NULL_OUTPUTS_v11.38.sql` | Nettoyage outputs NULL |

---

## Changelog migrations

- **2026-12-07** : `2026_12_rpi_tables.sql` — famille « rpi » (Raspberry Pi + BME280, mesure seule) ; serveur **6.66.0** ; init Docker `94-rpi.sql`
- **2026-10-23** : `2026_10_iot_devices.sql` — catalogue d'appareils (`iotDevices`) ; serveur **6.42.0** ; init Docker `93-iot-devices.sql` ; contrats `contracts/*.json`
- **2026-10-03** : `2026_10_energie_tables.sql` — famille « énergie » (banc INA226, mesure seule : pas d'outputs ni de heartbeat) ; serveur **6.40.0** ; init Docker `92-energie.sql`
- **2026-07-09** : supervision & notifs (v6.9–v6.22) — scripts individuels `2026_07_nav_pages.sql`, `2026_07_nav_pages_gallery_users.sql`, `2026_07_server_settings.sql`, `2026_07_night_sleep_and_alert_gpio.sql`, `2026_07_veille_infinie_gpio.sql`, `2026_06_notification_policy_gpio.sql`, `2026_07_notification_log.sql`, `2026_07_notification_digest.sql` (aucun bundle `APPLY_PROD_2026_07_SUPERVISION.sql` n'a été créé ; sans doublon avec PROD_01–04)
- **2026-07-05** : bundle `2026_07_PROD_01/02/03/04` — migration S3, GPIO, élagage qualitatif ; serveur **6.8.0** ; firmwares n3pp 4.50 / msp 2.49
- **2026-07-05** : `FIX_N3PP_GPIO_ACTUATORS_2026_07.sql` — migration GPIO 12/13 N3PP (pompe, arrosage manuel), seed Docker `10-seed.sql` aligné
- **2026-05-30** : Audit prod oliviera_iot3 — `APPLY_PROD_AUDIT_2026.sql`, `001b`, `ADD_MISSING_COLUMNS` consolidé, `00_diagnostic_prod`, `99_validate_prod`, init Docker 85/95
- **2026-05-25** : `002_add_tide_event_columns.sql`
- **2026-05** : `CREATE_LEGACY_HEARTBEAT_TABLES.sql`, `CREATE_PGL_TABLES.sql`
- **2025-10-13** : `FIX_DUPLICATE_GPIO_ROWS.sql`, `INIT_GPIO_BASE_ROWS.sql`
