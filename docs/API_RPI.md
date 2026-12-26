# API serveur — Raspberry Pi + BME280 (famille `rpi`)

Contrat HTTP entre le **script Python d'un Raspberry Pi** qui lit un capteur **BME280** (I²C)
et le serveur Slim 4. Disponible depuis le serveur **6.66.0** ; **plusieurs Raspberry** (champ
`device`) et **mesures rejouées horodatées** (champ `measured_at`) depuis **6.67.0** (§ 6).

| Mesure | Source | Unité |
|--------|--------|-------|
| Température de l'air | BME280 | °C |
| Humidité relative | BME280 | % |
| Pression | BME280 | hPa — **absolue au capteur**, non ramenée au niveau de la mer |
| Température CPU, charge, WiFi, uptime | Raspberry Pi | diagnostic |

Cadence recommandée : **une mesure postée toutes les 60 s** (le serveur s'en sert pour la santé).
Famille « mesure seule » (comme le banc énergie) : **pas** de table outputs (GPIO), **pas**
d'endpoint heartbeat, pas d'alertes.

---

## 1. Vue d'ensemble

| Domaine | Prod | Test (mise au point du script) |
|---------|------|------|
| Env Slim (`TableConfig`) | `prod` | `rpi_test` (`isTest()` = true) |
| Préfixe URL | `/rpi` | `/rpi-test` |
| Table BDD | `rpiData` | `rpiDataTest` |
| Page publique | `GET /rpi` | `GET /rpi-test` |
| POST Raspberry | `POST /rpi/post-data` | `POST /rpi-test/post-data` |
| API temps réel | `/rpi/api/realtime/*` | `/rpi-test/api/realtime/*` |

Code : [`RpiPostDataController`](../src/Controller/Rpi/RpiPostDataController.php),
[`RpiSensorRepository`](../src/Repository/RpiSensorRepository.php),
[`RpiRealtimeDataProvider`](../src/Service/Realtime/RpiRealtimeDataProvider.php),
affichage [`RpiCatalog`](../src/Display/Catalog/RpiCatalog.php),
routes [`config/routes_rpi.php`](../config/routes_rpi.php),
migration [`migrations/2026_12_rpi_tables.sql`](../migrations/2026_12_rpi_tables.sql),
multi-appareils [`migrations/2026_12_rpi_tables_devices.sql`](../migrations/2026_12_rpi_tables_devices.sql)
et [`RpiDeviceDirectory`](../src/Service/Rpi/RpiDeviceDirectory.php),
contrat [`contracts/rpi.json`](../contracts/rpi.json).

---

## 2. POST données (`/rpi[-test]/post-data`)

**Content-Type :** `application/x-www-form-urlencoded`.

### 2.1 Authentification (identique aux firmwares ESP32)

Par ordre de priorité ([`HmacAuthTrait`](../src/Controller/Concerns/HmacAuthTrait.php)) :

1. **Body-signing** — en-têtes `X-Sig-Timestamp`, `X-Sig-Nonce`, `X-Sig-Hmac` :
   `X-Sig-Hmac = hex(HMAC-SHA256(timestamp + "\n" + nonce + "\n" + corps_brut, API_SIG_SECRET))`.
   Une signature invalide **ne rejette pas** à elle seule (repli sur 2 puis 3), sauf `HMAC_STRICT_MODE=true`.
   ⚠️ Sur l'hébergement de prod, le corps brut peut être illisible côté PHP (`php://input` vide
   sous mod_php) : ce mode peut alors échouer **en silence** et retomber sur 2. D'où la recommandation
   ci-dessous d'envoyer **aussi** le mode 2.
2. **HMAC legacy** — champs `timestamp` + `signature` dans le corps :
   `signature = hex(HMAC-SHA256(str(timestamp), API_SIG_SECRET))`, ou
   `hex(HMAC-SHA256(f"{timestamp}|{post_id}", API_SIG_SECRET))` + champ `post_id` si le serveur
   exige le nonce (`HMAC_NONCE_REQUIRED`, réglable dans la supervision).
   Un seul des deux champs → **401** ; signature fausse → **401**.
3. **Clé API** — champ `api_key` comparé (`hash_equals`) à `API_KEY`.

Secrets **partagés** avec les autres familles : `API_KEY`, `API_SIG_SECRET` (valeurs du `.env` du
serveur, à recopier dans la configuration du Raspberry, **jamais** dans un dépôt Git). Fenêtre
`SIG_VALID_WINDOW` (défaut 300 s) : **l'horloge du Raspberry doit être synchronisée** (NTP,
`timedatectl` → « System clock synchronized: yes »), sinon 401.

**Recommandation pour le Raspberry** : `timestamp` + `signature` (mode 2) dans le corps
**et** en-têtes `X-Sig-*` (mode 1) calculés sur ce même corps. Pas de `api_key` si le HMAC est
configuré (la clé ne circule alors jamais).

### 2.2 Champs

Obligatoires :

| Champ | Type | Description |
|-------|------|-------------|
| `sensor` | string ≤ 30 | Identifiant — `rpi` (tronqué à 30) |
| `version` | string ≤ 30 | Version du script Raspberry (SemVer, tronquée à 30) |

Numériques — **tous optionnels** : absent, vide ou non numérique → `NULL` en BDD (la ligne est
quand même enregistrée). Colonne BDD = nom du champ. **N'envoyer un champ que s'il a été mesuré** :
un BME280 qui n'a pas répondu ⇒ omettre `TempAir`/`Humidite`/`Pression` (jamais de 0 ou de
valeur par défaut), et incrémenter `I2cErreurs`.

| Champ | Type BDD | Unité | Description |
|-------|----------|-------|-------------|
| `TempAir` | DOUBLE | °C | Température de l'air (BME280) |
| `Humidite` | DOUBLE | % | Humidité relative (BME280) |
| `Pression` | DOUBLE | hPa | Pression au capteur, non ramenée au niveau de la mer (BME280 / BMP280) |
| `TempCpu` | DOUBLE | °C | Température du SoC (`/sys/class/thermal/thermal_zone0/temp` ÷ 1000) |
| `ChargeCpu` | DOUBLE | — | Load average 1 min (`os.getloadavg()[0]`) |
| `Rssi` | INT | dBm | Signal WiFi (`/proc/net/wireless`) — omis en Ethernet |
| `I2cErreurs` | INT | — | Lectures BME280 en échec depuis le démarrage du script |
| `Uptime` | BIGINT | s | Temps depuis le démarrage du Raspberry (`/proc/uptime`) |

Optionnels, multi-appareils (6.67.0, détail § 6) :

| Champ | Type | Description |
|-------|------|-------------|
| `device` | string 1-30, `[A-Za-z0-9-]` | Identifiant du Raspberry (ex. `raspN3-f873`). Absent ou vide → « Raspberry principal (sans identifiant) ». Autre format → **400** `device invalide`, rien n'est enregistré |
| `measured_at` | entier (epoch, s) | Heure de **mesure** d'une mesure rejouée depuis la file locale. Retenue si elle tombe dans [maintenant − 24 h ; maintenant + 5 min], sinon ignorée (journalisée) |

`reading_time` = heure de **mesure** : heure de réception par le serveur (`APP_TIMEZONE`), ou
`measured_at` s'il est accepté. `received_at` = heure de **réception**, toujours fixée par le serveur.

### 2.3 Réponses

| Code | Corps (text/plain) | Cas |
|------|--------------------|-----|
| **200** | `Donnees enregistrees avec succes` | Mesure insérée |
| **400** | `Donnees manquantes` / `Champs sensor et version requis` / `device invalide` | Corps vide, `sensor` ou `version` absent/vide, `device` mal formé |
| **401** | `Cle API invalide` / `Signature incorrecte` / `Signature incomplete` / `post_id requis (nonce HMAC)` | Auth refusée (horloge décalée, mauvais secret, mode nonce…) |
| **405** | `POST requis` | Autre méthode |
| **429** | `Trop de requetes` | Rate-limit (si `FIRMWARE_RATE_LIMIT_MAX` > 0) |
| **500** | `Configuration serveur manquante` / `Erreur serveur` | Secret absent, table non créée, erreur SQL… |

Côté script : sur erreur réseau / 5xx / 429, **garder la mesure en file locale** et réessayer
(sans dépasser la fenêtre de 300 s pour une mesure déjà signée : re-signer au renvoi, avec
`timestamp` = heure du renvoi et `measured_at` = heure de la mesure) ; sur 400/401, journaliser
sans boucler.

### 2.4 Exemples

Clé API (test rapide, depuis le Raspberry) :

```bash
curl -X POST https://iot.olution.info/rpi-test/post-data \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "api_key=$API_KEY" \
  --data 'sensor=rpi&version=1.0.0&TempAir=22.4&Humidite=47.9&Pression=1012.8' \
  --data 'TempCpu=48.7&ChargeCpu=0.12&Rssi=-58&I2cErreurs=0&Uptime=86400'
# → 200 Donnees enregistrees avec succes
```

HMAC (Python 3, bibliothèque standard + `requests`) :

```python
import hashlib, hmac, secrets, time, urllib.parse
import requests

def post_mesure(url: str, secret: str, champs: dict[str, str], nonce_requis: bool = False) -> requests.Response:
    ts = int(time.time())
    corps = {"sensor": "rpi", "version": "1.0.0", **champs, "timestamp": str(ts)}
    if nonce_requis:
        corps["post_id"] = secrets.token_hex(8)
        message = f"{ts}|{corps['post_id']}"
    else:
        message = str(ts)
    corps["signature"] = hmac.new(secret.encode(), message.encode(), hashlib.sha256).hexdigest()

    brut = urllib.parse.urlencode(corps)                      # corps EXACT envoyé (et signé)
    nonce = secrets.token_hex(8)
    x_sig = hmac.new(secret.encode(), f"{ts}\n{nonce}\n{brut}".encode(), hashlib.sha256).hexdigest()
    return requests.post(url, data=brut, timeout=15, headers={
        "Content-Type": "application/x-www-form-urlencoded",
        "X-Sig-Timestamp": str(ts), "X-Sig-Nonce": nonce, "X-Sig-Hmac": x_sig,
    })
```

---

## 3. API temps réel (lecture seule, publique)

Préfixe `/rpi/api/realtime` (prod) ou `/rpi-test/api/realtime` (test) —
[`RpiRealtimeApiController`](../src/Controller/Rpi/RpiRealtimeApiController.php).

| Route | Réponse |
|-------|---------|
| `GET …/sensors/latest[?device=]` | `{timestamp, reading_time, sensors: {TempAir: …, …, Uptime: …}, device, device_label, device_declared}` |
| `GET …/sensors/since/{timestamp}[?device=]` | `{count, readings: [{timestamp, reading_time, sensors}, …], device, device_label, device_declared}` (ordre chronologique de mesure) |
| `GET …/system/health[?device=]` | `{online, last_reading, last_reading_ts, last_reading_ago_seconds, uptime_percentage, readings_today, …, device, device_label, device_declared}` |
| `GET …/devices` | `{timestamp, default_device, count, devices: [{device, label, location, declared, device_id, last_reading, last_received, readings_24h, health: {…}}]}` (6.67.0 ; sans les Pi réservés aux admins pour les autres, 6.69.0) |
| `GET …/outputs/state` | `{timestamp, outputs: []}` (aucune sortie) |
| `GET …/alerts/active` | `{timestamp, count: 0, alerts: []}` |

**`?device=`** (6.67.0) : identifiant envoyé par le Pi (`raspN3-f873`) ou `_principal` (mesures sans
identifiant). Format invalide → **400** `{"error": "device invalide"}` ; identifiant valide mais
inconnu → réponse vide (aucune mesure, hors ligne). **Sans `?device=`** : l'**appareil par défaut** =
le premier Raspberry **déclaré** (catalogue `iotDevices`, ordre du catalogue) qui a des mesures ;
sinon le Raspberry **reçu le plus récemment** ; sinon le premier déclaré ; sinon `_principal`. Tant
qu'un seul client 1.0.0 poste (aucun `device`), c'est donc exactement l'ancien comportement. Le champ
`device` de chaque réponse dit quel appareil a été servi ; `…/devices` les liste tous.

**Réservé aux admins (6.69.0)** : un Pi dont la fiche `iotDevices` porte `admin_only = 1` est
absent de `…/devices` et du choix par défaut pour qui n'est pas administrateur ; `?device=` le
désignant → **404** `{"error": "device inconnu"}` (admin connecté : réponse normale).

Santé (**par appareil**) : **en ligne** si la dernière **réception** date de **moins de 300 s** ;
`uptime_percentage` = lectures **reçues** sur **24 h** / 1440 attendues (86400 s ÷ 60 s), plafonné à
100 % ; `readings_today` = lectures reçues aujourd'hui. Une mesure rejouée compte au moment où elle
arrive (elle ne fait pas passer un Pi muet pour « en ligne »). Le connecteur MCP (`iot_overview`,
`iot_health_report`) applique le même seuil, Pi par Pi.

---

## 4. Page publique

`GET|POST /rpi` et `/rpi-test` ([`RpiDataController`](../src/Controller/Rpi/RpiDataController.php),
template `rpi_data.twig`, rendu générique `monitoring_page.twig`) : cartes live (température,
humidité, pression, température/charge CPU, WiFi, échecs de lecture), polling temps réel et
3 graphiques Highstock — **Température et humidité**, **Pression**, **Raspberry Pi** (CPU).
Alerte « capteur figé » sur température / humidité / pression. Formulaire de période (POST + jeton
CSRF), export CSV et presets d'affichage (Simple, Étendu…) comme sur `/energie`.
Le lien de menu s'active depuis `/supervision` (rubrique Pages, « Raspberry Pi (BME280) », clés `rpi` /
`rpi-test`). **Une seule entrée de menu** pour tous les Pi (6.69.0) : les anciennes entrées propres à
un Pi (`rpi-<device>`) ne s'affichent plus et la déclaration d'un Pi n'en crée plus.

**Mesures reçues seulement (6.69.0)** : une carte ou une courbe dont la colonne n'a reçu **aucune**
valeur du Pi affiché sur les **7 jours** qui précèdent sa dernière mesure est masquée, quel que soit
le preset (ex. humidité d'un Pi équipé d'un BMP280, WiFi d'un Pi en Ethernet) ; bandeau « Non mesuré
par ce Raspberry : … ». Un Pi sans aucune mesure ne masque rien. Mécanisme générique :
`AbstractDataController::unavailableColumns()` → `LayoutResolver::resolve(…, $unavailableColumns)`.
Un Pi réservé aux admins demandé par un autre visiteur est remplacé par le Pi par défaut, sans
mention de l'appareil demandé.

**Multi-appareils (6.67.0)** : sélecteur « Raspberry : » (un lien `?device=<clé>` par Pi, point vert
s'il est en ligne) ; sans `?device=`, l'appareil par défaut (§ 3). **Toute** la page est limitée à
l'appareil choisi : cartes, graphiques, alerte « capteur figé », export CSV (fichier
`rpi_data_<device>_….csv`, le formulaire garde `?device=`), polling temps réel (`?device=` ajouté aux
appels) et navigation de période. Les graphiques sont tracés à l'heure de **mesure** : une mesure
rejouée apparaît à sa place réelle au rechargement de la page (le polling live ne suit que les
mesures plus récentes que la dernière affichée).

---

## 5. Déploiement

1. Tables `rpiData` / `rpiDataTest` : `migrations/2026_12_rpi_tables.sql` (additive → **appliquée
   seule par le CRON** `AutoMigrateCommand` après déploiement, ou via l'outil MCP `iot_migrate`).
   Docker local : `docker/mysql/init/94-rpi.sql`. Tant que la table manque, `/rpi[-test]` affiche
   « Capteur Raspberry pas encore installé » (HTTP 200, `noindex`).
2. Vérifier `API_KEY` / `API_SIG_SECRET` dans le `.env` du serveur (mêmes valeurs que les autres firmwares).
3. Raspberry : mettre au point sur `https://iot.olution.info/rpi-test/post-data`, puis basculer sur
   `/rpi/post-data`. Horloge NTP obligatoire pour le HMAC.
4. Supervision : déclarer chaque Raspberry dans le catalogue `iotDevices` (§ 6.3).

---

## 6. Plusieurs Raspberry et mesures rejouées (6.67.0)

### 6.1 Identifier chaque Pi — champ `device`

- Valeur : 1 à 30 caractères `[A-Za-z0-9-]` (ex. `raspN3-f873`, `salle-12`). Les espaces autour sont
  retirés ; une valeur vide équivaut à l'absence du champ.
- Absent → colonne `device` NULL → appareil **principal** (clé `_principal`, libellé « Raspberry
  principal (sans identifiant) ») : c'est le comportement du client 1.0.0, inchangé.
- Mal formé → **400** `device invalide` (contact journalisé `device_invalid`), aucune insertion.
- Un `device` inconnu du catalogue est **enregistré quand même** et apparaît partout comme
  « appareil non déclaré » (§ 6.3).
- La casse n'est pas distinctive : `raspN3-6d1d` et `raspn3-6d1d` sont le même Pi (annuaire, page, API,
  santé). S'il est déclaré, c'est la graphie du Board du catalogue qui est affichée.
- Côté Raspberry (`/etc/n3-rpi/config.env`) : `DEVICE_FIELD=device`.

### 6.2 Horodater une mesure rejouée — champ `measured_at`

- Valeur : entier, secondes depuis l'epoch Unix (UTC), heure à laquelle la mesure a été **prise**.
- Acceptée si elle tombe dans **[maintenant − 86 400 s ; maintenant + 300 s]** (horloge du serveur) :
  `reading_time` = cette heure, convertie dans le fuseau du serveur (`APP_TIMEZONE`).
- Hors fenêtre, non entière ou illisible : **ignorée** — la mesure est enregistrée à l'heure de
  réception et un avertissement `measured_at hors fenetre ignore` / `measured_at illisible ignore`
  est journalisé (pas de rejet : la donnée n'est pas perdue).
- `received_at` (heure de réception) est toujours enregistré : la **santé** (en ligne, uptime,
  `readings_today`) se calcule dessus.
- Côté Raspberry : `MEASURE_TIME_FIELD=measured_at`.

> ⚠️ **Intégrité de `measured_at`** : seul le mode **body-signing** (en-têtes `X-Sig-*`, HMAC sur le
> corps brut) le protège — toute modification du corps invalide la signature. En **HMAC legacy**
> (`signature` = HMAC de `timestamp` ou `timestamp|post_id`) et en **clé API**, `measured_at` (comme
> `device` et toutes les mesures) **n'est pas couvert** par la signature. Sur l'hébergement de prod,
> le corps brut peut être illisible (§ 2.1) : le mode legacy prend alors le relais, sans protéger
> `measured_at`. Garder HTTPS.

> ℹ️ Pas de déduplication côté serveur : si une réponse 200 se perd et que le Pi renvoie la même
> mesure, elle est enregistrée deux fois (même `reading_time`).

### 6.3 Déclarer un Pi (catalogue `iotDevices`)

`/supervision#rpi-devices-section` (rubrique Appareils) → tableau « Raspberry Pi connus » (prod et test :
appareils déclarés et observés, dernière réception, état). Un appareil **non déclaré** a un bouton
**Déclarer** qui pré-remplit l'assistant « Ajouter un appareil » :

| Champ assistant | Valeur |
|-----------------|--------|
| Famille | `rpi` |
| Identifiant | `n3-rpi-<device en minuscules>` (ex. `n3-rpi-raspn3-f873`) |
| Libellé | nom lisible (ex. « Salle n³ ») |
| Board | **valeur `device` envoyée par le Pi** (vide = Raspberry principal) — format vérifié |
| Environnement | `prod` ou `rpi_test` (la déclaration vaut pour les deux ; celle de l'env courant l'emporte) |
| Lieu / notes | salle, emplacement |

La page et la carte Live de l'appareil pointent alors sur `/rpi[-test]?device=<device>` et
`/rpi[-test]/api/realtime/system/health?device=<device>`.

**Modifier / supprimer** (6.68.0) : dans le tableau du « Catalogue d'appareils » (et via le bouton
**Modifier** du tableau « Raspberry Pi connus »), un administrateur modifie le **libellé**, le **Board**
(valeur `device`), l'**environnement**, le **lieu / notes** et l'état **actif** d'une fiche, ou la
**supprime** (confirmation ; les mesures déjà reçues restent en base). Un Pi **renommé** ou changé
d'environnement emporte sa page, sa carte Live et son entrée de menu propre (`rpi[-test]-<device>`) ; une
fiche désactivée ou supprimée retire cette entrée. Les entrées partagées `rpi` / `rpi-test` ne sont jamais
touchées. L'identifiant et la famille ne se modifient pas : supprimer la fiche puis déclarer à nouveau.
Une fiche déclarée avec un Board **vide** désigne le « Raspberry principal » (mesures sans `device`) :
pour un Pi qui envoie `device`, renseigner le Board avec cette valeur (majuscules et
minuscules indifférentes).

### 6.4 Schéma

Migration additive [`2026_12_rpi_tables_devices.sql`](../migrations/2026_12_rpi_tables_devices.sql)
(appliquée seule par le CRON `AutoMigrateCommand` ou par `iot_migrate`) sur `rpiData` et `rpiDataTest` :
`device VARCHAR(30) NULL`, `received_at DATETIME NULL`, index `(device, reading_time)` et
`(device, received_at)`. Tant qu'elle n'est pas appliquée, le serveur reste compatible : insertion
sans ces colonnes (le `device` reçu est journalisé puis perdu), tout est rattaché au Raspberry principal.

### 6.5 Connecteur MCP

`iot_overview` et `iot_health_report` : un module / une entrée **par Raspberry** (`rpi:<env>:<device>`),
avec `device`, `device_label`, `device_location`, `device_declared`, statut sur l'heure de réception.
`iot_latest`, `iot_series`, `iot_sensor_health` : paramètre `device` ; sans lui, résultat
`per_device` (un bloc par Raspberry) dès qu'il y en a plusieurs.

---

## 7. Page de contrôle et Pi réservés aux admins (6.69.0)

`GET /rpi-control` (prod) et `/rpi-control-test` (rpi_test) —
[`RpiControlController`](../src/Controller/Rpi/RpiControlController.php), template `rpi_control.twig`,
opérateur et plus (session ou token, comme `/energie-control`) :

- **Raspberry connus** (ceux que la personne peut voir) : lieu, état, dernière réception, mesures
  reçues / non reçues sur 7 jours (exactement ce que la page de suivi affiche), lien `?device=` ;
- **Réservé aux admins** (colonne visible des administrateurs seulement, Pi déclarés) : case qui
  appelle `POST /admin/api/devices/{id}/visibility` (`admin_only` = 0|1, jeton CSRF) — 403 non-admin,
  404 fiche inconnue, **409** tant que la migration n'est pas appliquée ;
- **éditeur des presets** `rpi` (communs à tous les Pi).

Schéma : migration additive [`2026_12_iot_devices_admin_only.sql`](../migrations/2026_12_iot_devices_admin_only.sql)
(`iotDevices.admin_only TINYINT(1) NOT NULL DEFAULT 0`, appliquée par le CRON / `iot_migrate`) ;
sans elle, tout reste public. Annuaire : `RpiDeviceDirectory::visibleEntries()`, `defaultKeyFor()`,
`isAccessible()` (comparaison **insensible à la casse**, comme la colonne `device` en MySQL :
`RASPN3-…` ne contourne pas la restriction), `canonicalKey()`. Garde-fous : une fiche **désactivée**
garde son drapeau (le Pi redevient « observé » mais reste réservé) ; si aucun Pi n'est visible, le
défaut est la clé `_aucun` (aucune donnée), jamais un Pi réservé ; si le catalogue `iotDevices` est
illisible, **rien** n'est public (fail-closed). Supprimer la fiche efface le réglage.
Non filtré : la supervision (déjà réservée aux admins) et le connecteur MCP.

