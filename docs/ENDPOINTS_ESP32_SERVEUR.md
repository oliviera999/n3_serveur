# 🌐 Endpoints ESP32 ↔ Serveur - Configuration Complète

**Version FFP5CS (ESP32)** : 15.01  
**Version N3PP** : 4.50  
**Version MSP** : 2.49  
**Version Serveur** : 6.8.0  
**Dernière mise à jour** : 05 Juillet 2026

> Plan d'action BDD juillet 2026 : [`PLAN_ACTION_BDD_2026_07.md`](PLAN_ACTION_BDD_2026_07.md).  
> Contrat détaillé MSP/N3PP : [`API_MSP1_N3PP.md`](API_MSP1_N3PP.md).

---

## N3PP (serre) et MSP1 (météo) — endpoints canoniques

| Module | POST données | GET état **firmware** (plat + ack) | Heartbeat | Board |
|--------|--------------|--------------------------------------|-----------|-------|
| **N3PP prod** | `POST /n3pp/post-data` | `GET /n3pp/api/firmware/outputs/state?board=3` | `POST /n3pp/heartbeat` | 3 |
| **N3PP test** | `POST /n3pp-test/post-data` | `GET /n3pp-test/api/firmware/outputs/state?board=3` | `POST /n3pp-test/heartbeat` | 3 |
| **MSP prod** | `POST /msp1/post-data` | `GET /msp1/api/firmware/outputs/state?board=2` | `POST /msp1/heartbeat` | 2 |
| **MSP test** | `POST /msp1-test/post-data` | `GET /msp1-test/api/firmware/outputs/state?board=2` | `POST /msp1-test/heartbeat` | 2 |

- `GET /…/api/outputs/state` reste l’API **UI realtime** (JSON nested, sans ack one-shot par défaut).
- Alias legacy plat+ack : `/n3pp/n3ppcontrol/n3pp-outputs-action.php?action=outputs_state&board=3` (idem msp1).
- Auth POST/heartbeat : HMAC `timestamp`+`signature` ou en-têtes `X-Sig-*` (parité FFP3), fallback `api_key`.
- **Notifications Option B** : firmware lit GPIO **101** (`mailNotif` = `important`|`partial`|`full`|`none`) ; GPIO **108/109** server-only (UI web).
- **GPIO actionneurs N3PP** : pompe **12**, arrosage manuel **13** ; pas de GPIO 2.
- **GPIO MSP** : pas de pompe (GPIO 2 supprimé) ; **111** = `ServoModeAuto`.

Alias legacy `.php` (`/n3ppdatas/post-n3pp-data.php`, etc.) : toujours routés par Slim, **dépréciés** — firmwares récents utilisent les URLs ci-dessus.

### Matrice GPIO 106 / 107 (collision inter-familles)

| GPIO | FFP3 | MSP | N3PP |
|------|------|-----|------|
| **106** | `bouffeMidi` (heure nourrissage) | `WakeUp` (one-shot) | `WakeUp` (one-shot) |
| **107** | `bouffeSoir` (heure nourrissage) | `FreqWakeUp` (heures) | `FreqWakeUp` (heures) |
| **109** | `bouffeGros` (one-shot FFP3) | server-only `notifCategories` | server-only `notifCategories` |

Les modules sont isolés par **table outputs** (`ffp3Outputs` vs `msp1Outputs` vs `n3ppOutputs`) — pas de collision runtime.

---

## ⚠️ Périmètre de ce document (serveur distant uniquement)

Ce document décrit les **endpoints du serveur distant** (ffp3 sur iot.olution.info) utilisés par l’ESP32 : POST données, GET state, heartbeat. **Le serveur distant n’appelle jamais l’ESP32** ; tout le flux est initié par le firmware.

- **API locale (serveur embarqué ESP32)** : HTTP port 80, WebSocket port 81 path `/ws`. Documentée dans le dépôt firmware : `docs/technical/api-endpoints.yaml` et `docs/technical/VARIABLE_NAMING.md` (noms de champs alignés firmware ↔ serveur distant).

---

## 📍 Endpoints Utilisés par ESP32

### Uploadphotosserver (ESP32-CAM, controle distant)

Le firmware camera unifie (`uploadphotosserver`, envs `msp1`/`n3pp`/`ffp3`) recupere sa configuration a chaque reveil via GET, puis poste sa version firmware.

- **REST unifie** :
  - `GET /gallery/{slug}/api/outputs/state` — **auth device** : header `X-Api-Key` ou paramètre `api_key` (même clé que `API_KEY` serveur)
  - `POST /gallery/{slug}/api/firmware/version` — **auth device** identique
  - `GET /gallery/{slug}/control` (page web de pilotage, auth admin session/token)
- **Validation board/sensor (serveur >= 5.0.307)** :
  - `GET ...outputs/state` : si `board` est fourni, il doit correspondre au module (`msp1=6`, `n3pp=7`, `ffp3=5`), sinon `HTTP 400`.
  - `POST ...firmware/version` : `board` (si fourni) doit matcher le slug ; `sensor` (si fourni) doit etre `cam` ou le slug cible.
- **Aliases legacy `.php` (compatibilite firmware)** :
  - `msp1` (board 6, table `UploadPhoto2Outputs`) :
    - `GET /msp1gallery/uploadphotoserver-outputs-action.php?action=outputs_state&board=6`
    - `POST /msp1gallery/post-uploadphotoserver-version.php`
  - `n3pp` (board 7, table `UploadPhoto3Outputs`) :
    - `GET /n3ppgallery/uploadphotoserver-outputs-action.php?action=outputs_state&board=7`
    - `POST /n3ppgallery/post-uploadphotoserver-version.php`
  - `ffp3` (board 5, table `UploadPhoto1Outputs`) :
    - `GET /ffp3gallery/uploadphotoserver-outputs-action.php?action=outputs_state&board=5` (**canonique** ; ne pas prefixer `/ffp3/` sur GET — 301 Apache sinon)
    - `POST /ffp3gallery/post-uploadphotoserver-version.php`
    - Alias historique `/ffp3/ffp3gallery/...` : POST rewrite interne ; GET `outputs_state` rewrite interne depuis serveur >= 6.2.5 (avant : 301 → firmware sans suivi de redirection)

Champs controle camera exposes (table outputs) :
- `102` : adresse mail,
- `103` : notifications mail,
- `104` : `forceWakeUp` (one-shot firmware),
- `105` : `sleepTime` (secondes),
- `106` : `resetMode`,
- `109` a `112` : reglages d'image (serveur >= 6.71.0, firmware camera >= 2.83) : exposition, luminosite, contraste (`-2` a `2`), balance des blancs (`0` auto, `1` soleil, `2` nuageux, `3` bureau, `4` interieur) ; cle absente ou `auto` = defaut du firmware,
- `113` / `114` : heures de debut / fin du creneau photo (`0`-`23` / `1`-`24`, les deux ensemble ; `auto` = defaut du firmware),
- `100` : version firmware (mise a jour par POST version).

Diagnostic facultatif du POST version (firmware >= 2.83), conserve en GPIO `115` et jamais renvoye au firmware :
`sd` (-1 inconnu, 0 absente, 1 presente, 2 presente mais n'enregistre pas : firmware >= 2.85, serveur >= 6.72.0), `lost`, `camfail`, `rssi`, `reset`, `ae`, `wb`.

Codes de reponse upload galerie :
- `HTTP 200` : photo acceptee dans la galerie, ou deja recue (meme `X-Capture-Seq` et meme `X-Captured-At`, serveur >= 6.71.0 ; `202` si elle etait partie en corbeille).
- `HTTP 202` : photo recue mais deplacee en corbeille auto (qualite insuffisante).
- `HTTP 400` : aucun fichier reçu (champ `imageFile` attendu) ou `board`/`sensor` invalide.
- `HTTP 401` : cle API absente ou invalide ; ou signature `X-Sig-*` invalide **uniquement** si `GALLERY_HMAC_STRICT=true` (sinon fallback `api_key`, serveur >= 6.22.2).
- `HTTP 413` : fichier trop volumineux (`MAX_FILE_SIZE = 5 Mo`).
- `HTTP 415` : type non autorise (attendu `image/jpeg`) ou magic bytes non-JPEG.
- `HTTP 429` : rate-limit dépassé (`GALLERY_UPLOAD_RATE_LIMIT_SECONDS`, défaut 10 s/IP).
- `HTTP 500` : erreur serveur (filesystem, permission, etc.).

**HMAC CAM (optionnel, serveur >= 6.22.2)** : en-têtes `X-Sig-*` additives sur upload / sync / POST version. Absentes ou invalides → auth `api_key` (défaut). `GALLERY_HMAC_STRICT=true` restaure le rejet 401. Firmware `uploadphotosserver` >= 2.65 : envoi HMAC désactivé par défaut (`CAM_DEVICE_HMAC=0`) ; opt-in `#define CAM_DEVICE_HMAC 1`.

### Poissonglouton (ESP32-S3 recyclage)

Firmware `firmwires/poissonglouton/` (mode ecran tactile ou headless).

- `POST /pgl/post-data` — **auth device**: signature **HMAC-SHA256** (contrat FFP3/N3PP/MSP : `timestamp`+`signature` dans le body ou en-tetes `X-Sig-*`), avec repli `api_key` dans le body. Secret : `PGL_API_SIG_SECRET` (repli `API_SIG_SECRET`) ; api_key valide contre `PGL_API_KEY` (repli `API_KEY`). Si le firmware envoie une signature mais qu'aucun secret n'est configure -> **500**.
- `POST /pgl/heartbeat` — **auth device**: meme schema HMAC/api_key que `/pgl/post-data` ; champs `uptime`, `free`, `min`, `reboots` (obligatoires), `sensor`, `version`, `rssi`, **`sensors_present`** (optionnel, bitmask capteurs **presents** sur le board — stocke en BDD depuis v serveur 2026-06). Champs supervision supplementaires encore ignores : `pending`, `journal_pending`, `nvs_pending`, `sd_ok`, `battery_mv`. Table `pglHeartbeat`.
- `GET /pgl` — page statistiques publique (compteurs horaires / journaliers + bandeau LIVE si active).
- `GET /pgl/api/system/health` — JSON `{ online, last_reading, last_reading_ago_seconds, source }` ; seuil 5 min (`PglConfig::ONLINE_THRESHOLD_SECONDS`).
- `GET /pgl/api/realtime/system/health` — JSON compat avec l’UI temps réel (alias de `GET /pgl/api/system/health`).
- `GET /pgl/api/realtime/sensors/latest` — JSON dernier “bucket horaire” (polling UI).
- `GET /pgl/api/realtime/sensors/since/{timestamp}` — JSON liste de buckets horaires depuis un timestamp Unix (polling UI).

Payload `POST /pgl/post-data` (form-urlencoded) :

- `api_key` (requis si aucune signature HMAC n'est envoyee ; validee contre `PGL_API_KEY` ou fallback `API_KEY`)
- `timestamp` + `signature` (optionnels, auth HMAC-SHA256 ; ou en-tetes `X-Sig-*`) — voir « Timestamp et signature HMAC »
- `sensor` (ex. `poissonglouton`, stocke en colonne `board`)
- `version` (ex. `0.2.3`, stocke en `fw_version`)
- `events` (lot compact, separe par virgules) : `epoch:countDelta:mode:tandem:batteryMv:rssi:eventId`
  - `mode` : **bitmask** `PGL_SENS_*` des capteurs **contributifs** au comptage : `1=IR`, `2=US`, `4=PIR` (combinaisons possibles, ex. `3=IR+US`, `5=IR+PIR`). Legacy firmware : `1=ir`, `2=us`, `3=tandem` restent acceptes.
  - `tandem` : `0` ou `1` (corroboration multi-capteurs / ancien champ tandemValidated)
  - `eventId` : identifiant monotone firmware (`device_event_id` en BDD, idempotence `INSERT IGNORE`)
- Champs optionnels envoyes par le firmware mais ignores cote serveur : `location`, `total_count`, `today_count`, `batch_count`

Reponse `HTTP 200` :

```json
{"status":"ok","inserted":N,"last_acked_event_id":M}
```

`last_acked_event_id` : plus grand `eventId` traite dans le lot (y compris doublons ignores). Le firmware avance son curseur d'acquittement jusqu'a cette valeur.

**Migration BDD production** (firmware >= 0.2.0) : appliquer `serveur/migrations/2026_06_pgl_device_event_id.sql` (colonne `device_event_id` + contrainte `UNIQUE(board, device_event_id)`). Le schéma Docker local (`docker/mysql/init/90-poissonglouton.sql`) est deja a jour.

Codes de reponse :

- `HTTP 200` : lot accepte (`{"status":"ok","inserted":N,"last_acked_event_id":M}`)
- `HTTP 400` : payload invalide (events manquant / vide)
- `HTTP 401` : cle API invalide

### Énergie (banc INA226, ESP32-S3) — serveur >= 6.40.0

Firmware `n3_firmwires/energie/` (3 × INA226 : panneau solaire, batterie 12 V bidirectionnelle, conso).
Mesure chaque seconde, POST agrégé toutes les 10 s. Famille **mesure seule** : pas d'outputs, pas de heartbeat.
Contrat complet : [`API_ENERGIE.md`](API_ENERGIE.md).

| Env | POST données | Page | API temps réel | Table |
|-----|--------------|------|----------------|-------|
| **Prod** (`prod`) | `POST /energie/post-data` | `GET /energie` | `/energie/api/realtime/*` | `energieData` |
| **Test / banc** (`energie_test`) | `POST /energie-test/post-data` | `GET /energie-test` | `/energie-test/api/realtime/*` | `energieDataTest` |

- **Auth** : identique MSP1/N3PP — en-têtes `X-Sig-*` (body-signing), sinon `timestamp`+`signature`, sinon `api_key` (`API_KEY` / `API_SIG_SECRET` partagés).
- **Champs** : `sensor`, `version` (requis, ≤ 30) + mesures numériques optionnelles (`PanneauV/I/P/Imax`, `BatterieV/Vmin/I/Imin/Imax/P/Vadc`, `ConsoV/I/P/Imax`, `EnergiePanneauWh`, `EnergieConsoWh`, `BatterieAh`, `BatterieSoc`, `InaStatus`, `I2cErreurs`, `Rssi`, `FreeHeap`, `BootCount`, `Uptime`) — absent/non numérique → `NULL`.
- **Signe** : `BatterieI` / `BatterieP` > 0 = charge, < 0 = décharge.
- **Réponses** : `200` (texte), `400` (sensor/version manquants), `401` (auth), `500` (config/BDD) — comme MSP1.
- **Santé** (`…/system/health`) : en ligne si dernière mesure < 90 s ; uptime sur 24 h (8640 lectures attendues).
- **Migration** : `migrations/2026_10_energie_tables.sql` (Docker : `docker/mysql/init/92-energie.sql`).

### Raspberry Pi + BME280 — serveur >= 6.66.0

Script Python sur un Raspberry Pi (pas un ESP32) lisant un BME280 en I²C ; POST toutes les 60 s.
Famille **mesure seule** : pas d'outputs, pas de heartbeat. Contrat complet : [`API_RPI.md`](API_RPI.md).

| Env | POST données | Page | API temps réel | Table |
|-----|--------------|------|----------------|-------|
| **Prod** (`prod`) | `POST /rpi/post-data` | `GET /rpi` | `/rpi/api/realtime/*` | `rpiData` |
| **Test** (`rpi_test`) | `POST /rpi-test/post-data` | `GET /rpi-test` | `/rpi-test/api/realtime/*` | `rpiDataTest` |

- **Auth** : identique aux firmwares — `X-Sig-*`, sinon `timestamp`+`signature`, sinon `api_key`.
- **Champs** : `sensor`, `version` (requis) + `TempAir`, `Humidite`, `Pression` (hPa absolue), `TempCpu`, `ChargeCpu`, `Rssi`, `I2cErreurs`, `Uptime` (optionnels → `NULL`).
- **Santé** (par appareil depuis 6.67.0) : en ligne si dernière **réception** < 300 s ; uptime sur 24 h (1440 lectures attendues).
- **Migration** : `migrations/2026_12_rpi_tables.sql` + `migrations/2026_12_rpi_tables_devices.sql` (6.67.0 : colonnes `device` / `received_at`) (Docker : `docker/mysql/init/94-rpi.sql`).
- **Multi-appareils (6.67.0)** : champs POST optionnels `device` (identifiant du Pi) et `measured_at` (epoch de mesure d'une mesure rejouée) ; `?device=` sur l'API temps réel, `…/api/realtime/devices` (voir `docs/API_RPI.md` § 6).

### Environnement Actif: **TEST** (`wroom-test`)

**Configuration**: `platformio.ini` ligne 90
```ini
[env:wroom-test]
build_flags = 
    -DPROFILE_TEST  ← Environnement TEST actif
```

**Endpoints** (`include/config.h` namespace `ServerConfig`):

#### 1️⃣ POST Data (Envoi données capteurs + états)
```cpp
POST_DATA_ENDPOINT = "/ffp3/post-data-test"
```

**URL Complète**:
```
http://iot.olution.info/ffp3/post-data-test
```

**Route serveur (Slim)**:
```
/ffp3/post-data-test → PostDataController::handle()
```

#### 2️⃣ GET Outputs State (Récupération états distants)
```cpp
OUTPUT_ENDPOINT = "/ffp3/api/outputs-test/state"
```

**URL Complète**:
```
http://iot.olution.info/ffp3/api/outputs-test/state
```

**Fichier serveur**:
```
public/index.php (front controller Slim 4)  ← Route Slim Framework
  └─> OutputController::getOutputsState()
```

**Declenchement OTA distant** : quand la page de controle envoie une demande "Verifier OTA", le serveur ajoute `triggerOtaCheck: true` une seule fois dans la reponse du GET firmware. Les polls web de l'interface utilisent `?fresh=1` et restent en lecture seule pour ce flag, afin de ne pas consommer la commande avant le prochain poll de l'ESP32.

**Page de controle aquaponie (interface web)** : `/aquaponie-control` (prod), `/aquaponie-control-test` (test WROOM). Auth requise pour la page et les `POST` toggle/parameters/OTA ; `GET .../state` reste public (firmware + polling JS). Audit de coherence UI/code/doc : [`AUDIT_COHERENCE_AQUAPONIE_CONTROL_2026-06.md`](AUDIT_COHERENCE_AQUAPONIE_CONTROL_2026-06.md). Mapping GPIO : [`firmwires/ffp5cs/docs/technical/VARIABLE_NAMING.md`](../../firmwires/ffp5cs/docs/technical/VARIABLE_NAMING.md).

---

## 🔄 Comparaison Environnements

| Aspect | TEST (wroom-test) | TEST3 (wroom-s3-test) | PROD (wroom-prod) | S3 PROD (wroom-s3-prod) |
|--------|-------------------|------------------------|-------------------|--------------------------|
| **Profil** | `PROFILE_TEST` | `PROFILE_TEST` + `USE_TEST3_ENDPOINTS` | `PROFILE_PROD` | `BOARD_S3` + `PROFILE_PROD` |
| **Endpoint POST** | `/ffp3/post-data-test` | `/ffp3/post-data3-test` | `/ffp3/post-data` | `/ffp3/post-data3` |
| **Endpoint GET** | `/ffp3/api/outputs-test/state` | `/ffp3/api/outputs3-test/state` | `/ffp3/api/outputs/state` | `/ffp3/api/outputs3/state` |
| **Endpoint Heartbeat** | `/ffp3/heartbeat-test` | `/ffp3/heartbeat3-test` | `/ffp3/heartbeat` | `/ffp3/heartbeat3` |
| **Table Data** | `ffp3Data2` | `ffp3Data3` | `ffp3Data` | `ffp3DataS3` |
| **Table Outputs** | `ffp3Outputs2` | `ffp3Outputs3` | `ffp3Outputs` | `ffp3OutputsS3` |
| **Page contrôle** | `/aquaponie-control-test` | `/aquamobile-control-test` | `/aquaponie-control` | `/aquamobile-control` |
| **Page aquaponie** | `/aquaponie-test` | `/aquamobile-test` | `/aquaponie` | `/aquamobile` |

**S3 PROD** : Environnement dédié aux ESP32-S3 en production (`wroom-s3-prod`). Routes : `post-data3`, `api/outputs3/state`, `heartbeat3`. Tables **`ffp3DataS3`**, **`ffp3OutputsS3`**, **`ffp3HeartbeatS3`** (board **5**). Migration juillet 2026 : données historiques depuis `ffp3Data4` → `ffp3DataS3` puis DROP `ffp3Data4`.

**Compatibilité base URL** : Le serveur accepte les deux formes d’URL (avec ou sans préfixe `/ffp3/`) pour que tous les firmwares fonctionnent quel que soit leur `serverBase` : `POST /post-data3-test` et `POST /ffp3/post-data3-test` pointent vers le même handler (env test3). Idem pour `GET /ffp3/api/outputs3-test/state` et les autres endpoints post-data / heartbeat.

---

## ⏱ Timeouts côté client (firmware) et serveur

Le client ESP32 utilise les timeouts suivants (définis dans `include/config.h`, namespace `NetworkConfig`) :

- **POST post-data** : **28 s** (`HTTP_POST_TIMEOUT_MS`, WROOM v14.01) — dérogation à la règle projet 5 s, justifiée par la latence réseau (4G, ~23 s observé) et le retry 401 HMAC. Le RPC côté firmware attend au plus **30 s** (`HTTP_POST_RPC_TIMEOUT_MS`) avant d’abandonner.
- **GET outputs/state** : 10 s (`OUTPUTS_STATE_HTTP_TIMEOUT_MS`).

Le serveur doit répondre au POST dans le délai client (28 s WROOM) pour éviter timeout côté ESP32.

### Diagnostic latence (v14.01)

Pour isoler latence réseau/infra vs traitement PHP :

1. Comparer `GET /ping` (hors BDD) et `POST /post-data-test` depuis le même réseau.
2. Dans les logs applicatifs (`cronlog.txt` / Monolog) :
   - `PostData: auth_ms=…` — durée validation HMAC / api_key (avant INSERT).
   - `PostData timing_ms: insert=… sync=… board=… total=…` — durée traitement BDD.
3. Si `auth_ms` et `total` sont faibles (< 1 s) mais le client ESP32 mesure > 20 s → cause probable : file PHP-FPM, proxy ou réseau WiFi/4G.
4. Si `total` est élevé → optimiser BDD (index `post_id`, cache colonnes `INFORMATION_SCHEMA`).
5. En cas de 401 X-Sig : vérifier `body_source` (`raw` vs `canonical`) et `body_hash` dans les logs ; un `canonical` systématique indique un décalage corps signé firmware / corps reçu.

- **PHP** : `PostDataController::handle()` appelle `set_time_limit(30)` au début de la requête (marge par rapport aux 18 s client). La réponse 200 est renvoyée immédiatement après l’insert BDD, la synchro outputs, l’invalidation cache et la mise à jour du timestamp board (aucun appel externe bloquant).
- **À vérifier sur l'hébergement** :
  - `max_execution_time` (php.ini) ≥ 30 s pour les requêtes POST `/ffp3/post-data`, `/ffp3/post-data-test`, `/ffp3/post-data3-test` et `/ffp3/post-data3`.
  - Nginx : `proxy_read_timeout` (et éventuellement `fastcgi_read_timeout`) ≥ 30 s.
  - Apache : `Timeout` et `ProxyTimeout` ≥ 30 s si reverse proxy vers PHP.
- **Réduction de latence** : la route POST fait 1 INSERT (données capteurs) + 1 UPDATE groupé (états GPIO via `CASE gpio WHEN … THEN … END`) + 1 UPDATE (dernière requête board) + invalidation cache en mémoire, pour limiter le nombre d'allers-retours BDD.

---

## 📏 Validation des champs POST (PostDataController)

- **sensor** : identité **système** envoyée par le firmware. Depuis **FFP5CS v15.09**, vaut
  `ffp3` (le système), et non plus le type de carte (`esp32-wroom`/`esp32-s3`). Le serveur le
  **journalise et le stocke** (tronqué à 30 car.) mais **ne le valide pas** et **ne route pas**
  dessus : l'environnement/table vient de la route (`/post-data` vs `/post-data3`…). Nomenclature
  complète : [`NOMENCLATURE_FFP3.md`](NOMENCLATURE_FFP3.md).
- **sensor**, **version** : tronqués à 30 caractères (taille colonne BDD).
- **mail**, **mailNotif** : tronqués à 255 caractères avant insertion (évite erreur SQL si colonnes VARCHAR(255)).  
  Fichier : `src/Controller/Ffp3/PostDataController.php` (relatif à la racine du dépôt serveur).

### Timestamp et signature HMAC

#### Mode actuel (compat firmware) — défaut

- FFP5CS v13.80+ peut envoyer les en-têtes **X-Sig-Timestamp**, **X-Sig-Nonce** et **X-Sig-Hmac**.
- Format du message HMAC signé par ces en-têtes : `HMAC-SHA256("<timestamp>\n<nonce>\n<body_brut>", API_SIG_SECRET)`.
- **Corps signé** : chaîne `application/x-www-form-urlencoded` exacte envoyée par l’ESP32 (ex. `api_key=…&sensor=…&version=…&TempAir=…`). Sous mod_php, `php://input` est souvent vide après parsing : le serveur lit d’abord le corps via `RawPostBodyMiddleware`, sinon le **reconstruit** dans l’ordre firmware (`App\Security\Ffp3HmacPostBody`, aligné `automatism_sync.cpp` / `web_client.cpp`).
- **Provenance du corps signé (`body_source`)** — chaque authentification par en-têtes journalise
  d'où vient le corps (`App\Util\SignedBodyResolver`) :
  `raw_middleware` (capté par `RawPostBodyMiddleware`), `raw_stream` (relu sur le flux de la
  requête), `canonical` (reconstruit — FFP3 uniquement), `empty` (introuvable).

  > 📌 **À vérifier une fois en production.** L'affirmation « `php://input` est souvent vide
  > sous mod_php » vient du correctif 5.1.12 ; elle a été **déduite d'une série de 401**, jamais
  > mesurée sur l'hébergement. La documentation PHP ne prévoit ce vidage que pour
  > `multipart/form-data` — depuis PHP 5.6, `php://input` est relisible pour
  > `x-www-form-urlencoded` — et `slim/psr7` 1.8.0 met en plus le flux en cache (`php://temp`)
  > dans `ServerRequestFactory::createFromGlobals()` précisément pour qu'il soit relisible.
  >
  > Relever la valeur dans le journal applicatif :
  > ```bash
  > grep 'auth HMAC body OK' var/log/*.log | tail -20   # chercher body_source=...
  > ```
  > - `raw_middleware` ou `raw_stream` avec une signature **valide** → `php://input` fonctionne
  >   ici : la reconstitution canonique (`Ffp3HmacPostBody`), le repli souple de S1 et le constat
  >   **F2** côté n3_firmwires deviennent tous sans objet et peuvent être supprimés.
  > - `empty` → l'hypothèse de 5.1.12 est confirmée ; garder le repli, et traiter F2 (parité de
  >   formatage firmware ↔ serveur) par vecteurs témoins ou condensat signé.
- Si ces en-têtes sont valides, la requête est authentifiée sans exiger `api_key` (mode dual de migration).
- Si le client envoie **timestamp** et **signature** : le serveur valide la signature HMAC.
- Si ces champs sont absents : fallback automatique sur la validation `api_key` (la clé API doit alors être valide).
- Fenêtre temporelle : **SIG_VALID_WINDOW** (secondes, défaut 300). Le RTC ESP32 doit être synchronisé NTP à ± cette fenêtre.
- Format du message HMAC : `HMAC-SHA256(timestamp_string, API_SIG_SECRET)`. Hash en hex minuscules.

#### Mode strict (à activer après migration de TOUS les firmwares)

- `HMAC_STRICT_MODE=true` dans `.env` : refuse l'absence de HMAC, retourne **401**.
- À activer une fois que FFP5CS, MSP1 et N3PP envoient systématiquement `timestamp + signature`.

#### Mode avec nonce (anti-replay strict)

- `HMAC_NONCE_REQUIRED=true` dans `.env` : exige aussi `post_id` (servant de nonce).
- Format du message HMAC : `HMAC-SHA256("<timestamp>|<post_id>", API_SIG_SECRET)`.
- Le firmware DOIT signer avec ce format. La déduplication `post_id` (UNIQUE BDD) bloque tout replay strict.

#### Implémentation côté serveur

- Validator : `src/Security/SignatureValidator.php`
  - `isValidForBody($timestamp, $nonce, $body, $signature, $secret, $window)` — en-têtes FFP5CS v13.80+
  - `isValid($timestamp, $signature, $secret, $window)` — sans nonce
  - `isValidWithNonce($timestamp, $nonce, $signature, $secret, $window)` — avec nonce
- Controllers : `src/Controller/Ffp3/PostDataController.php` (FFP3), `src/Controller/Concerns/HmacAuthTrait.php` (MSP / N3PP).
- Reconstruction corps HMAC : `src/Security/Ffp3HmacPostBody.php` ; capture précoce : `src/Middleware/RawPostBodyMiddleware.php`.

- Champ optionnel **device_time** : non utilisé aujourd'hui ; peut être ajouté à l'avenir (epoch ou ISO) pour corrélation logs ESP32 / serveur et diagnostic. Non obligatoire pour le contrat actuel.

---

## 🔧 Diagnostic : « Les commandes distantes n’ont pas d’effet sur l’ESP32 »

**Contrat côté serveur** : les commandes envoyées depuis la page de contrôle (toggle, paramètres) sont enregistrées dans la table **correspondant à l’environnement de la page** :

- **Page `/aquaponie-control` (PROD)** → toggle/paramètres → table **ffp3Outputs** (PROD).
- **Page `/aquaponie-control-test` (TEST)** → toggle/paramètres → table **ffp3Outputs2** (TEST).
- **Page `/aquamobile-control-test` (TEST3, ex. ESP32-S3 test)** → toggle/paramètres → table **ffp3Outputs3** (TEST3).
- **Page `/aquamobile-control` (S3 PROD)** → toggle/paramètres → table **ffp3OutputsS3** (S3 PROD, board 5).

**Protection des changements web** : Les changements faits depuis l'interface web sont protégés pendant 10 s contre l'écrasement par le POST ESP ; voir `SYNCHRONISATION_BIDIRECTIONNELLE.md`. Les compteurs de nourrissage 108/109 ne sont jamais écrits par le POST firmware (cf. ci-dessous).

**Nourrissage manuel (page contrôle FFP3, v6.0.0+ — compteur monotone)** : `POST /api/outputs*/trigger-feed` (auth session, CSRF) — corps JSON `{ "id": <output_id>, "gpio": 108|109 }` (plus de `step`). L'appel fait `state = state + 1` ; réponse `{ success, gpio, counter, feed_cmd_id }`. Le `state` de 108/109 est un **entier croissant** (= nombre total de repas demandés), jamais remis à zéro par le serveur. L'ESP32 lit ce compteur via GET `outputs/state`, le compare à son propre compteur exécuté (NVS) et rattrape l'écart (un repas par poll, plafonné à 5). Plus de séquence reset/trigger, plus de front 0→1, plus d'acquittement firmware. Un client legacy envoyant `step:"reset"` est traité en no-op. Voir section nourrissage dans `SYNCHRONISATION_BIDIRECTIONNELLE.md`.

**Pour que l'ESP32 applique ces commandes**, il doit **lire la même table** en faisant un GET sur le **même environnement** :

- Si vous pilotez depuis **aquaponie-control-test** : l’ESP32 doit faire `GET /ffp3/api/outputs-test/state` (table ffp3Outputs2).
- Si vous pilotez depuis **aquamobile-control-test** (profil wroom-s3-test) : l'ESP32 doit faire `GET /ffp3/api/outputs3-test/state` (table ffp3Outputs3).
- Si vous pilotez depuis **aquamobile-control** (profil wroom-s3-prod) : l’ESP32 doit faire `GET /ffp3/api/outputs3/state` (table ffp3OutputsS3).
- Si vous pilotez depuis **aquaponie-control** (prod) : l’ESP32 doit faire `GET /ffp3/api/outputs/state` (table ffp3Outputs).

**À vérifier en priorité (côté ESP32)** :

1. **URL de poll** : l’ESP32 utilise-t-il `/api/outputs-test/state` quand vous êtes en env test, et `/api/outputs/state` en prod ?
2. **Application des valeurs** : le firmware applique-t-il bien les champs reçus (GPIO, state) aux relais/paramètres après chaque GET réussi ?

Si l’URL de poll et la page de contrôle sont sur le même environnement (test↔test ou prod↔prod), le serveur renvoie bien les dernières valeurs écrites par la page. Si l’effet n’apparaît pas sur l’ESP32, la cause est alors côté firmware (poll, parsing ou application des états).

**Deux sources en BDD (pompe aquarium, GPIO 16)** : la colonne **etatPompeAqua** dans les **lignes de mesures capteurs** (POST `post-data*`) reflète le dernier état rapporté par le firmware. Le **GET** utilisé par l’ESP32 pour appliquer les commandes est construit à partir de la table **outputs** (`ffp3Outputs*`, ligne **gpio = 16**), mise à jour par la synchro POST (`OutputRepository::syncStatesFromSensorData`) et par les actions web. Pour un diagnostic du type « la BDD indique ON mais le module reste OFF », comparer explicitement **gpio 16 dans outputs** avec **etatPompeAqua** dans la dernière insertion capteurs : ce ne sont pas la même ligne ni le même usage (commande poll vs dernier relevé).

---

## 🔑 Alignement clés API production (plus de données reçues)

Le serveur **rejette** les POST sans auth valide (**401**, rien en BDD). Vérifier **deux secrets distincts** :

| Côté | Variable | Rôle |
|------|----------|------|
| Serveur `.env` | `API_KEY` | Champ POST `api_key` (mode legacy / fallback) |
| Firmware `secrets_config.h` | `Secrets::API_KEY` | **Identique** à `API_KEY` serveur |
| Serveur `.env` | `API_SIG_SECRET` | HMAC en-têtes `X-Sig-*` (FFP5CS v13.80+) |
| Firmware `secrets_config.h` | `Secrets::API_SIG_SECRET` + `#define SECRETS_INCLUDE_API_SIG_SECRET 1` | **Identique** à `API_SIG_SECRET` serveur |

**Comportement serveur (prod testé)** :

- `api_key` invalide, sans en-têtes HMAC → **401**
- En-têtes `X-Sig-*` présents mais signature fausse → **401** « Signature incorrecte » (donc `API_SIG_SECRET` est configuré côté serveur)
- Si le firmware envoie des en-têtes HMAC mais le serveur n’a pas `API_SIG_SECRET` → **500** « Configuration serveur manquante »

**Checklist rapide** :

1. `.env` prod : `HMAC_STRICT_MODE=false` tant que tous les appareils n’envoient pas HMAC (sinon **401** systématique).
2. Si le firmware a `SECRETS_INCLUDE_API_SIG_SECRET` : aligner `API_SIG_SECRET` firmware ↔ serveur ; RTC ESP32 synchronisé NTP (fenêtre `SIG_VALID_WINDOW`, défaut 300 s).
3. Sinon (legacy) : aligner uniquement `API_KEY` ; désactiver l’include HMAC firmware ou laisser secret vide.
4. Endpoint prod WROOM : `POST /ffp3/post-data` (pas `-test`) ; profil `wroom-prod` / `PROFILE_PROD`.
5. Logs serveur : `PostData: rejet auth … code=401` dans cronlog / error_log.

---

## 🔍 Diagnostic Erreur HTTP 500

Si `/ffp3/post-data-test`, `/ffp3/post-data3-test`, `/ffp3/post-data3` ou `/ffp3/post-data` renvoie 500 :

### Possibilité 1: **Erreur PHP côté Slim**
```
Consulter les logs PHP/serveur web (ex: /var/log/apache2/error.log)
```

### Possibilité 2: **Erreur SQL (INSERT/UPDATE)**
Vérifier que **tous les GPIO existent** dans `ffp3Outputs2` :

```sql
SELECT gpio, name, state 
FROM ffp3Outputs2 
WHERE gpio IN (2, 15, 16, 18, 100, 101, 102, 103, 104, 105, 106, 107, 108, 109, 110, 111, 112, 113, 114, 115, 116, 118, 119, 120, 121, 122, 123)
ORDER BY gpio;

-- Doit retourner 21 lignes
-- Si lignes manquantes, exécuter: ffp3/migrations/INIT_GPIO_BASE_ROWS.sql
```

---

## 🔍 Diagnostic : données non publiées en ligne (mails OK)

Lorsque l’ESP32 cesse d’envoyer des données alors que les mails partent correctement, vérifier côté **serveur** :

1. **Logs PHP** : rechercher `PostData OK sensor=...` (succès 200) vs `PostData: ...`, `Clé API incorrecte` (401), `Champs requis manquants` (400), `Erreur insertion données` (500). Corréler avec les horodatages des logs série firmware (`[HTTP] POST ...`, code réponse, durée).
2. **Cohérence API_KEY** : la valeur dans `.env` (`API_KEY`) doit être identique à celle du firmware (`include/config.h` ou secrets). En cas de signature HMAC, vérifier aussi `API_SIG_SECRET` et la fenêtre `SIG_VALID_WINDOW`.
3. **Durée d’exécution** : si les requêtes POST dépassent systématiquement ~15–18 s, le client ESP32 peut timeout avant de recevoir la réponse. Vérifier les timings dans les logs (`timing_ms: insert=... sync=... total=...`) et optimiser BDD/cache si besoin.

Côté **firmware**, les logs série à rechercher : `[netRPC] Pool plein`, `[netRPC] Requête abandonnée: file net pleine`, `[netRPC] Timeout (... ms), abandon`, `[Sync] POST échoué (...)`, `[Sync] Envoi POST bloqué`, et `GET /api/remote-flags` pour vérifier `sendEnabled`.

---

## 📊 Résumé Endpoints

### ESP32 → Serveur (POST)

**Environnement TEST** (wroom-test actuel):
```
URL: http://iot.olution.info/ffp3/post-data-test
Route: /ffp3/post-data-test (Slim → PostDataController::handle)
Méthode: POST
Content-Type: application/x-www-form-urlencoded

Payload (exemple) : `api_key` (valeur côté firmware dans `include/config.h` ApiConfig::API_KEY ; côté serveur dans `.env` API_KEY), puis champs capteurs et GPIO. Ne pas dupliquer la clé en clair dans la doc.

Exemple (31 paramètres) :
api_key=<valeur .env>
&sensor=esp32-wroom
&version=11.35
&TempAir=28.0
&Humidite=60.0
&TempEau=28.0
&EauPotager=209
&EauAquarium=209
&EauReserve=209
&diffMaree=0
&Luminosite=813
&etatPompeAqua=0
&etatPompeTank=0
&etatHeat=0          ← État chauffage
&etatUV=1
&bouffeMatin=8
&bouffeMidi=12
&bouffeSoir=19
&tempsGros=2
&tempsPetits=2
&aqThreshold=18
&tankThreshold=80
&chauffageThreshold=18
&mail=oliv.arn.lau@gmail.com
&mailNotif=checked
&resetMode=0
&tempsRemplissageSec=5
&limFlood=8
&WakeUp=0
&FreqWakeUp=6
&bouffePetits=0
&bouffeGros=0
&tideEvent=none
&tideTrend=1
&tideNoiseMm=20
&tideWindowMs=15000
&tideExtremeMm=214
```

**Unités (niveaux d’eau)** : les champs `EauPotager`, `EauAquarium` et `EauReserve` sont enregistrés en base en **millimètres**. L’interface web (pages aquaponie, dashboard FFP3, API temps réel capteurs) les expose en **centimètres** (conversion ÷10 côté serveur, affichage décimal avec virgule).

**Mesure absente (capteur invalide)** : le firmware peut **omettre** un ou plusieurs champs `Eau*` du POST (corps HMAC sans la clé). Le serveur insère alors `NULL` en BDD pour ce capteur ; le reste de la ligne (températures, pompes, etc.) est enregistré normalement. Côté UI, la valeur absente s’affiche « — » sans bloquer la page ni le polling temps réel. Politique firmware : `SensorConfig::WaterLevelFallbackPolicy` (flags compile-time par capteur).

**Sémantique marée (distance uniquement)** :
- `EauAquarium` reste une **distance capteur -> surface** (pas une hauteur d'eau).
- `diffMaree` côté firmware = `(distance passée sur fenêtre - distance actuelle)` ; valeur positive = surface qui remonte vers le capteur.
- Les champs `tideEvent/tideTrend/tideNoiseMm/tideWindowMs/tideExtremeMm` sont optionnels et utilisés pour l'observabilité min/max.
- **Diagnostic d'écho ultrason** (ffp5cs ≥ 15.33, serveur ≥ 6.57.0) : `wlAquaDiag` et `wlPotaDiag` =
  `<etat>,<timeouts>,<rejets>,<mm>` — etat `ok | no_echo | out_of_range | disabled`, tirs sans écho et échos
  hors plage du cycle, distance du dernier écho rejeté (0 = aucun). Placés dans le **bloc suffixe signé**
  entre `tideExtremeMm` et `configSynced` (`Ffp3HmacPostBody::SUFFIX_KEYS` ↔ `ffp3_post_body.cpp`), omis si
  le capteur n'a pas été lu. Rangés dans `wlAquaStatus/Timeouts/Rejected/RawMm` (idem `wlPota*`) après
  `migrations/2026_11_ffp3_echo_diag.sql` ; ignorés tant que la migration n'est pas appliquée. Valeur
  malformée → ignorée (`App\Domain\EchoDiagnostic::parse`). Visibles dans `iot_latest` et cités dans
  l'alerte « Capteur EauAquarium absent / figé ».
- **Migration BDD** : exécuter `migrations/002_add_tide_event_columns.sql` sur prod et test pour persister ces champs (sinon ignorés silencieusement par le repository).

```
Actions serveur:
1. INSERT INTO `ffp3Data*` — colonnes de durées/config/WakeUp/`Pression`/`configSynced` si la colonne existe en BDD (sinon ignorées).
2. UPDATE `ffp3Outputs*` (GPIO) ← synchro état / seuils (dont durées si `configSynced`).
3. POST **ACK-only** (`ack_command` / `ack_status`) : pas d’INSERT mesure ; heartbeat board uniquement.
```

### Serveur → ESP32 (GET)

**Environnement TEST** (wroom-test actuel):
```
URL: http://iot.olution.info/ffp3/api/outputs-test/state
Fichier: /path/to/ffp3/public/index.php
Route: Slim Framework → OutputController::getOutputsState()
Méthode: GET

Réponse JSON : clés numériques (GPIO) + clés symboliques (alignées `gpio_mapping.h` / VARIABLE_NAMING.md). L’ESP32 accepte les deux formats. Champs additionnels pour la page de contrôle : `dataStates`, `dataStatesReadingTime`, `triggerOtaCheck` (une fois) — l’ESP32 n’utilise que les clés GPIO et `triggerOtaCheck`. Depuis **serveur 5.0.300**, `triggerOtaCheck` est posé puis consommé via la table **`ffp3OtaTrigger`** (fiable sous PHP-FPM multi-workers) ; voir `migrations/CREATE_FFP3_OTA_TRIGGER_TABLE.sql`.

Exemple (extrait) :
```json
{
  "2": "0", "15": "1", "16": "0", "18": 0,
  "100": "...", "101": "1", "102": "18", "103": "80", "104": "18",
  "105": "8", "106": "12", "107": "19", "108": "0", "109": "0", "110": "0",
  "111": "2", "112": "2", "113": "5", "114": "8", "115": "0", "116": "6",
  "118": "88", "119": "140", "120": "45", "121": "88", "122": "140", "123": "45",
  "etatHeat": "0", "etatUV": "1", "etatPompeAqua": "0", "etatPompeTank": 0,
  "mail": "...", "mailNotif": "1", "aqThreshold": "18", "tankThreshold": "80",
  "chauffageThreshold": "18", "bouffeMatin": "8", "bouffeMidi": "12", "bouffeSoir": "19",
  "bouffePetits": "0", "bouffeGros": "0", "resetMode": "0",
  "tempsGros": "2", "tempsPetits": "2", "tempsRemplissageSec": "5",
  "angleReposGros": "88", "angleDistribGros": "140", "angleInterGros": "45",
  "angleReposPetits": "88", "angleDistribPetits": "140", "angleInterPetits": "45",
  "limFlood": "8", "WakeUp": "0", "FreqWakeUp": "6"
}
```

Source : `OutputCacheService::getOutputsState()` (SELECT gpio, state depuis table outputs + noms symboliques via `OutputSyncService::getGpioMapping()`).
```

---

## 🩺 Traçabilité des contacts, OTA et horloge (serveur 6.59.0)

Incident du 06/11/2026 (`docs/DIAGNOSTIC_FFP3_PERTE_CONTACT_2026-11-06.md`). Rien n'affaiblit
l'authentification : on **ajoute** de la trace et un endpoint **signé**.

### Heure serveur dans toute réponse firmware

`POST /post-data*`, `POST /heartbeat*`, `POST /ota-report*` répondent **toujours** (200 comme 401/400)
avec `Date: <RFC 7231 GMT>` et `X-Server-Ts: <epoch>`. `/ota-report` ajoute `"server_ts"` au JSON.
Le firmware se recale dessus quand NTP échoue, puis re-signe (fenêtre `SIG_VALID_WINDOW`).

### `POST /ffp3/ota-report` (et `/ota-report-test`, `/ota-report3`, `/n3pp/ota-report`, `/msp1/ota-report`…)

Rapport d'événements du firmware. **HMAC obligatoire** : en-têtes `X-Sig-Timestamp / X-Sig-Nonce /
X-Sig-Hmac` (HMAC-SHA256 `ts\nnonce\nbody`, contrat ffp5cs ≥ 13.80) **ou** `timestamp` + `signature`
dans le corps (contrat n3pp / msp). Aucun repli `api_key` → 401. Corps `application/x-www-form-urlencoded` :

```
board=esp32-wroom-a1b2c3&version=15.34&uptime=42&src=ota_report
&events=[{"q":7,"t":1793981517,"u":30,"e":"check","d":"remote=15.33 local=15.31"},
         {"q":8,"t":1793981520,"u":33,"e":"start","d":"15.31->15.33 size=1575872"},
         {"q":9,"t":0,"u":90,"e":"progress","d":"25%"}]
```

`q` = séquence firmware (acquittement / dédoublonnage), `t` = horloge firmware (0 = inconnue),
`u` = uptime, `e` ∈ `check | start | progress | done | fail | rollback | marked_valid | wifi_fail |
ntp_ok | sleep | wake | panic …` (≤ 32 caractères), `d` = détail (≤ 255), ≤ 32 événements par
rapport, `src` ∈ `ota_report | heartbeat_log | boot`. Réponse :

```json
{"status":"ok","acked":[7,8,9],"stored":3,"server_ts":1793979558}
```

Le firmware purge de son anneau NVS les séquences acquittées ; un doublon est acquitté sans réinsertion.
Table : `device_events` (`migrations/2026_11_contact_diagnostics.sql`).

### Heartbeat enrichi (optionnel, rétrocompatible)

Champs supplémentaires acceptés par `/heartbeat*` (FFP3) et `/n3pp|msp1/heartbeat` — un firmware
antérieur n'en envoie aucun, rien ne change pour lui :

| Champ | Sens | Colonne |
|---|---|---|
| `rssi` | dBm | `rssi` |
| `version` | version firmware | `version` |
| `rst` | raison du dernier boot (`POWERON`, `SW`, `PANIC`, `TASK_WDT`, `BROWNOUT`…) | `resetReason` |
| `part` | partition en cours (`app0` / `app1`) | `partition` |
| `ota` | état de l'image (`valid`, `pending`, `new`, `invalid`, `undefined`) | `otaState` |
| `fails` | boots ratés consécutifs | `failedBoots` |
| `safe` | 1 = mode sans échec | `safeMode` |
| `clk` | décalage mesuré horloge firmware − serveur (s) | `clockOffsetS` |
| `wifi_ms`, `wifi_tries` | durée et tentatives de connexion Wi-Fi | `wifiConnectMs`, `wifiAttempts` |
| `blk` | plus grand bloc libre du tas (octets) — fragmentation (ffp5cs ≥ 15.35) | `maxBlock` |
| `idle` | % idle CPU sur 2 cœurs, dernier intervalle (ffp5cs ≥ 15.35) | `idlePct` |
| `nvs` | % d'entrées NVS utilisées (ffp5cs ≥ 15.35) | `nvsUsedPct` |
| `board` | identifiant de carte (= `X-Ota-Board`) | → `device_events.board` |
| `boot=1` | premier heartbeat après boot → événement `boot` dans `device_events` | — |
| `log` | journal de bord (même JSON que `events` ci-dessus) → `device_events` (`heartbeat_log`) | — |

Le CRC32 du heartbeat FFP3 porte toujours sur `uptime=…&free=…&min=…&reboots=…` seul. Le heartbeat
FFP3 sans en-têtes `X-Sig-*` est accepté (compat) mais journalisé `auth_mode=crc_only` : il **ne compte
pas** comme contact authentifié pour clore une alerte « hors ligne ».

### Journal des contacts et des téléchargements OTA

- `device_contacts` : une ligne par POST / heartbeat / rapport OTA, accepté ou rejeté (motif
  `signature_invalid`, `signature_incomplete`, `strict_mode`, `api_key_invalid`, `crc_mismatch`,
  `missing_fields`, `duplicate`, `rate_limited`, `server_error`…), `clock_offset_s`.
- `ota_events` : chaque requête `/ota/**` (manifeste ou binaire) avec IP, canal, `X-Ota-Board`,
  `X-Ota-Version`, Range, statut, octets servis / taille, durée, `complete`.
- Pause / canari : `OTA_PAUSED_CHANNELS`, `OTA_CANARY_CHANNELS`, `OTA_CANARY_BOARDS` (réglages de
  supervision) → le fichier n'est **pas** servi, réponse `503` + `Retry-After: 1800` ; le firmware doit
  traiter 503 comme « pas de mise à jour maintenant ». En-têtes conseillés côté firmware sur `/ota/**` :
  `X-Ota-Board: <type>-<id>` et `X-Ota-Version: <version courante>`.

Lecture : outil MCP `iot_contact_timeline` (`docs/MCP.md` § 13), procédure `docs/PROCEDURE_PERTE_CONTACT.md`.

---

## 🔧 Diagnostic HTTP 500 (post-data / heartbeat)

En cas de `HTTP 500` sur un endpoint d'ingestion, les causes habituelles sont :

1. Erreur PHP dans le contrôleur (`PostDataController::handle`).
2. Erreur SQL (GPIO ou colonne manquant dans la table outputs/data de l'environnement).
3. Problème de permissions / connexion MySQL.
4. Payload inattendu (champ requis absent — voir « Validation des champs POST »).

**Démarche** :

1. Récupérer la **référence d'erreur** affichée à l'utilisateur (ex. `bb3262da436c`) et la
   chercher dans le cronlog applicatif Monolog : journal `cronlog-AAAA-MM-JJ.txt` (non public depuis 6.64.0 : SSH `tail`, gestionnaire de fichiers cPanel ou outil MCP `iot_read_file`)
   (voir `docs/DEBUG_ERREURS_SERVEUR.md`).
2. Consulter le log Apache du serveur (`error.log`) pour la trace PHP brute.
3. Vérifier la présence des tables/colonnes attendues via les scripts `migrations/` (ex.
   `00_diagnostic_prod.sql`, `99_validate_prod.sql`) — voir `migrations/README.md`.

> Les identifiants BDD réels ne sont jamais en dur : ils proviennent du `.env`
> (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`). Pour un diagnostic local, utiliser
> `tools/verify_environments.php` qui lit ces variables.
