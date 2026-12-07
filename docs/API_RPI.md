# API serveur — Raspberry Pi + BME280 (famille `rpi`)

Contrat HTTP entre le **script Python d'un Raspberry Pi** qui lit un capteur **BME280** (I²C)
et le serveur Slim 4. Disponible depuis le serveur **6.66.0**.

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
| `Pression` | DOUBLE | hPa | Pression absolue au capteur (BME280) |
| `TempCpu` | DOUBLE | °C | Température du SoC (`/sys/class/thermal/thermal_zone0/temp` ÷ 1000) |
| `ChargeCpu` | DOUBLE | — | Load average 1 min (`os.getloadavg()[0]`) |
| `Rssi` | INT | dBm | Signal WiFi (`/proc/net/wireless`) — omis en Ethernet |
| `I2cErreurs` | INT | — | Lectures BME280 en échec depuis le démarrage du script |
| `Uptime` | BIGINT | s | Temps depuis le démarrage du Raspberry (`/proc/uptime`) |

`reading_time` est fixé par le serveur à la réception (heure `APP_TIMEZONE`).

### 2.3 Réponses

| Code | Corps (text/plain) | Cas |
|------|--------------------|-----|
| **200** | `Donnees enregistrees avec succes` | Mesure insérée |
| **400** | `Donnees manquantes` / `Champs sensor et version requis` | Corps vide, `sensor` ou `version` absent/vide |
| **401** | `Cle API invalide` / `Signature incorrecte` / `Signature incomplete` / `post_id requis (nonce HMAC)` | Auth refusée (horloge décalée, mauvais secret, mode nonce…) |
| **405** | `POST requis` | Autre méthode |
| **429** | `Trop de requetes` | Rate-limit (si `FIRMWARE_RATE_LIMIT_MAX` > 0) |
| **500** | `Configuration serveur manquante` / `Erreur serveur` | Secret absent, table non créée, erreur SQL… |

Côté script : sur erreur réseau / 5xx / 429, **garder la mesure en file locale** et réessayer
(sans dépasser la fenêtre de 300 s pour une mesure déjà signée : re-signer au renvoi) ; sur 400/401,
journaliser sans boucler.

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
| `GET …/sensors/latest` | `{timestamp, reading_time, sensors: {TempAir: …, …, Uptime: …}}` |
| `GET …/sensors/since/{timestamp}` | `{count, readings: [{timestamp, reading_time, sensors}, …]}` (ordre chronologique) |
| `GET …/system/health` | `{online, last_reading, last_reading_ts, last_reading_ago_seconds, uptime_percentage, readings_today, …}` |
| `GET …/outputs/state` | `{timestamp, outputs: []}` (aucune sortie) |
| `GET …/alerts/active` | `{timestamp, count: 0, alerts: []}` |

Santé : **en ligne** si la dernière mesure date de **moins de 300 s** ; `uptime_percentage` =
lectures reçues sur **24 h** / 1440 attendues (86400 s ÷ 60 s), plafonné à 100 %. Le connecteur
MCP (`iot_overview`, `iot_health_report`) applique le même seuil.

---

## 4. Page publique

`GET|POST /rpi` et `/rpi-test` ([`RpiDataController`](../src/Controller/Rpi/RpiDataController.php),
template `rpi_data.twig`, rendu générique `monitoring_page.twig`) : cartes live (température,
humidité, pression, température/charge CPU, WiFi, échecs de lecture), polling temps réel et
3 graphiques Highstock — **Température et humidité**, **Pression**, **Raspberry Pi** (CPU).
Alerte « capteur figé » sur température / humidité / pression. Formulaire de période (POST + jeton
CSRF), export CSV et presets d'affichage (Simple, Étendu…) comme sur `/energie`.
Le lien de menu s'active depuis `/supervision` (section « Raspberry Pi (BME280) », clés `rpi` /
`rpi-test`).

---

## 5. Déploiement

1. Tables `rpiData` / `rpiDataTest` : `migrations/2026_12_rpi_tables.sql` (additive → **appliquée
   seule par le CRON** `AutoMigrateCommand` après déploiement, ou via l'outil MCP `iot_migrate`).
   Docker local : `docker/mysql/init/94-rpi.sql`. Tant que la table manque, `/rpi[-test]` affiche
   « Capteur Raspberry pas encore installé » (HTTP 200, `noindex`).
2. Vérifier `API_KEY` / `API_SIG_SECRET` dans le `.env` du serveur (mêmes valeurs que les autres firmwares).
3. Raspberry : mettre au point sur `https://iot.olution.info/rpi-test/post-data`, puis basculer sur
   `/rpi/post-data`. Horloge NTP obligatoire pour le HMAC.
4. Supervision : appareil `n3-rpi-01` (catalogue `iotDevices`, semé à la création de la table ;
   sur une base existante, l'ajouter via l'assistant « Ajouter un appareil », famille `rpi`).
