# 📚 Index de la documentation — Serveur unifié n³ IoT

**Version du projet** : voir [`VERSION`](../VERSION) (actuellement **6.54.5**)
**Dernière mise à jour de l’index** : 3 novembre 2026

Backend PHP (Slim 4) pour [iot.olution.info](https://iot.olution.info) : collecte des
données (msp1, n3pp, ffp3, poissonglouton, banc énergie), contrôle des sorties, galeries photo.

> Point d’entrée : `public/index.php`. Vue d’ensemble et démarrage : [`../README.md`](../README.md).

---

## 🔌 API & endpoints

| Fichier | Description |
|---------|-------------|
| [ENDPOINTS_ESP32_SERVEUR.md](ENDPOINTS_ESP32_SERVEUR.md) | Contrat complet des endpoints ESP32 ↔ serveur (post-data, heartbeat, outputs, realtime, pgl). |
| [API_MSP1_N3PP.md](API_MSP1_N3PP.md) | API des modules MSP1 (météo) et N3PP (serre). |
| [API_REALTIME_MSP_N3PP.md](API_REALTIME_MSP_N3PP.md) | API temps réel (LIVE) MSP1 / N3PP. |
| [API_ENERGIE.md](API_ENERGIE.md) | Banc énergie INA226 (panneau / batterie / conso) : POST `/energie[-test]/post-data`, API temps réel, page. |
| [API_RPI.md](API_RPI.md) | Raspberry Pi + BME280 (température / humidité / pression) : POST `/rpi[-test]/post-data` (HMAC, exemple Python), API temps réel, page `/rpi`. |
| [DISPLAY_PRESETS.md](DISPLAY_PRESETS.md) | Presets d'affichage des pages de suivi (catalogue, API, éditeur MSP1/N3PP/ENERGIE/FFP3). |
| [CONTRACTS_AND_DEVICES.md](CONTRACTS_AND_DEVICES.md) | Contrats `contracts/*.json`, alignement firmware↔serveur, catalogue `iotDevices` (Phase 1 A+D). |
| [API_REALTIME_OUTPUTS_CONTRAT.md](API_REALTIME_OUTPUTS_CONTRAT.md) | Contrat de l’API d’état des sorties (`/api/outputs/state`). |
| [COMPAT_FLOTTE_DEPLOYEE.md](COMPAT_FLOTTE_DEPLOYEE.md) | Rollbacks serveur pour la flotte non reflashable (clés plates n3pp/msp, seuil « silencieux »). |
| [OTA_N3PP_MSP.md](OTA_N3PP_MSP.md) | Mises à jour OTA des firmwares N3PP / MSP. |
| [MCP_ACTIVATION.md](MCP_ACTIVATION.md) | **Tuto simple** : activer le connecteur MCP (serveur + Claude / Cursor / ChatGPT / Gemini) + scripts `mcp-activate.ps1` / `mcp-check-discovery.php`. |
| [MCP.md](MCP.md) | **Connecteur MCP** (Claude, Cursor, ChatGPT, Gemini Enterprise) : endpoint `/mcp`, outils, OAuth, mise en prod, dépannage. |
| [MCP.md § 8](MCP.md#8-mémoire-persistante) | Mémoire persistante du connecteur (`iot_recall` / `iot_remember` / `iot_forget`, notes semées, refus des secrets). |
| [MCP.md § 9](MCP.md#9-rapport-de-santé) | Rapport de santé du site : règles vert / orange / rouge, rapport quotidien par le CRON, `GET /health/report.json`, workflow `health-check.yml`. |
| [MCP.md § 10](MCP.md#10-consultation-des-journaux-et-fichiers-lecture-seule) | Consultation des journaux et fichiers en lecture seule (admin) : racines, anti-traversée, masquage des secrets. |
| [MCP.md § 11](MCP.md#11-activer-en-production) | **Activer en production** : migrations, `.env`, cron cPanel, vérifications, pare-feu, smoke, ajout du connecteur, secrets du workflow. |
| [MCP_PILOTAGE.md](MCP_PILOTAGE.md) | Pilotage via MCP (désactivé par défaut) : liste blanche, plages, plan → apply, garde-fous biologiques. |

## 🔐 Sécurité & authentification

| Fichier | Description |
|---------|-------------|
| [AUTHENTICATION.md](AUTHENTICATION.md) | Modes d’authentification (session, jeton, HMAC, API key). |
| [SECURITE_ROTATION_API_KEY.md](SECURITE_ROTATION_API_KEY.md) | Procédure de rotation de la clé API. |
| [MCP.md § Sécurité](MCP.md#3-sécurité) | OAuth 2.1 du connecteur MCP (PKCE, CIMD/DCR, rotation des refresh tokens, jetons hachés). |

## ⚙️ Fonctionnement & services

| Fichier | Description |
|---------|-------------|
| [SYNCHRONISATION_BIDIRECTIONNELLE.md](SYNCHRONISATION_BIDIRECTIONNELLE.md) | Synchronisation bidirectionnelle des sorties (serveur ↔ ESP32). |
| [ETAT_SYNCHRONISATION_SERVEUR.md](ETAT_SYNCHRONISATION_SERVEUR.md) | État de la synchronisation côté serveur. |
| [LIVE_MODE_IMPLEMENTATION.md](LIVE_MODE_IMPLEMENTATION.md) | Implémentation du mode LIVE (polling temps réel). |
| [TIMEZONE_MANAGEMENT.md](TIMEZONE_MANAGEMENT.md) | Gestion des fuseaux horaires (Europe/Paris). |
| [ERROR_ALERT_SERVICE.md](ERROR_ALERT_SERVICE.md) | Service d’alerte sur erreurs (`ErrorAlertService`). |
| [ARCHITECTURE_MAILS_ARBITRAGE.md](ARCHITECTURE_MAILS_ARBITRAGE.md) | Audit + plan cible d’arbitrage des e-mails (serveur primaire / ESP en relais), toutes familles (ffp5cs, n3pp, uploadphotosserver). |
| [DEBUG_ERREURS_SERVEUR.md](DEBUG_ERREURS_SERVEUR.md) | Diagnostic d’erreurs serveur à partir d’une référence (HTTP 500). |
| [CLEAR_CACHE_OPTIONS.md](CLEAR_CACHE_OPTIONS.md) | Options de vidage du cache. |
| [SERVEUR_DISTANT_GUIDE.md](SERVEUR_DISTANT_GUIDE.md) | Guide du serveur distant. |
| [CONFIG_SERVEUR_FFP3_URLS.md](CONFIG_SERVEUR_FFP3_URLS.md) | Routage Apache/Nginx des URLs `/ffp3/*` vers `public/index.php`. |

## 🎨 UI / Frontend

| Fichier | Description |
|---------|-------------|
| [TIMELAPSE.md](TIMELAPSE.md) | Timelapse galeries : plages rapides, API photos (échantillonnage uniforme, cache versionné), export vidéo, normalisation v2 (deflicker) serveur. |
| [DARK_MODE.md](DARK_MODE.md) | Implémentation du mode sombre. |
| [CHECKLIST_QA_UI_ENTREES.md](CHECKLIST_QA_UI_ENTREES.md) | Checklist QA réutilisable pour les pages d’entrée. |
| [AUDIT_UI_ACCUEIL_LOGIN_NAV.md](AUDIT_UI_ACCUEIL_LOGIN_NAV.md) | Audit UI accueil / login / navigation. |
| [AUDIT_UI_UX_2026-12.md](AUDIT_UI_UX_2026-12.md) | Audit UI / UX complet (décembre 2026) : constats priorisés et lots de correction. |
| [AUDIT_UI_MOBILE_LAPTOP_GLOBAL_2026-03.md](AUDIT_UI_MOBILE_LAPTOP_GLOBAL_2026-03.md) | Audit UI mobile / laptop (mars 2026). |
| [AUDIT_GRAPHIQUES_HIGHCHARTS.md](AUDIT_GRAPHIQUES_HIGHCHARTS.md) | Audit des graphiques Highcharts. |
| [AUDIT_PAGE_CONTROL_DISTANT.md](AUDIT_PAGE_CONTROL_DISTANT.md) | Audit de la page de contrôle distant. |
| [AUDIT_COHERENCE_AQUAPONIE_CONTROL_2026-06.md](AUDIT_COHERENCE_AQUAPONIE_CONTROL_2026-06.md) | Audit de cohérence aquaponie / contrôle (juin 2026). |

## 🛠️ Analyses & rapports (instantanés)

| Fichier | Description |
|---------|-------------|
| [DIAGNOSTIC_FFP3_NIVEAU_AQUARIUM_2026-11.md](DIAGNOSTIC_FFP3_NIVEAU_AQUARIUM_2026-11.md) | Diagnostic 30/10→06/11/2026 : EauAquarium figé (81 mm) puis NULL, 196 coupures pompe « marées », angle mort NULL — verdicts code+données, correctifs proposés. |
| [DIAGNOSTIC_FFP3_PERTE_CONTACT_2026-11-06.md](DIAGNOSTIC_FFP3_PERTE_CONTACT_2026-11-06.md) | Diagnostic 06/11/2026 : perte de contact du WROOM FFP3 à 16:40 juste après la publication OTA 15.33 — chronologie, check OTA à chaque réveil, rollback, horloge en avance d'un cycle (double comptage), verdict et ce qui manquait. |
| [PROCEDURE_PERTE_CONTACT.md](PROCEDURE_PERTE_CONTACT.md) | Procédure courte « un module ne répond plus » : `iot_contact_timeline`, lecture du verdict, quoi faire sur place, ce qui reste invérifiable à distance et le matériel pour le couvrir. |
| [AUDIT_BUGS_2026-07.md](AUDIT_BUGS_2026-07.md) | Audit de bugs transverse (sécurité, logique, robustesse) — constats vérifiés + options de correction. Jumeau : `n3_firmwires/docs/AUDIT_BUGS_2026-07.md`. |
| [AUDIT_SIMPLIFICATION_BACKEND.md](AUDIT_SIMPLIFICATION_BACKEND.md) | Audit de simplification du backend. |
| [PLAN_ACTION_BDD_2026_07.md](PLAN_ACTION_BDD_2026_07.md) | Plan d'action BDD (audits 05/07/2026) : 41 actions, arbitrages verrouillés, **Annexe B élagage qualitatif** (rétention temporelle annulée). |

## 🚀 Déploiement (`deployment/`)

| Fichier | Description |
|---------|-------------|
| [deployment/DEPLOYMENT_GUIDE.md](deployment/DEPLOYMENT_GUIDE.md) | Guide complet de déploiement serveur. |
| [deployment/CRON.md](deployment/CRON.md) | Tâches CRON (déploiement git + applicatif FFP3, rapport de santé MCP, `cron_last_run.json`). |
| [deployment/CACHE_MANAGEMENT.md](deployment/CACHE_MANAGEMENT.md) | Gestion du cache au déploiement. |
| [deployment/INSTALL_HOOKS.md](deployment/INSTALL_HOOKS.md) | Installation des hooks git (`post-merge`, `pre-commit`). |
| [deployment/QUE_FAIRE_COTE_SERVEUR.md](deployment/QUE_FAIRE_COTE_SERVEUR.md) | Actions à effectuer côté serveur. |

## 📝 Changelog (`changelog/`)

| Fichier | Description |
|---------|-------------|
| [changelog/README.md](changelog/README.md) | Politique de maintenance du changelog (rolling window). |
| [changelog/archive/](changelog/archive/) | Historique archivé des entrées de changelog. |

Le changelog courant (fenêtre récente) est à la racine : [`../CHANGELOG.md`](../CHANGELOG.md).

---

## 📂 Archives historiques (`archive/`)

Instantanés conservés pour référence. **Non maintenus** — ne reflètent pas
nécessairement l’état actuel du code.

- `archive/migrations/` — migrations historiques (Slim 4, timezone, homogénéisation v4.4.0).
- `archive/diagnostics/` — diagnostics ponctuels (audit projet, ESP32, tables test).
- `archive/fixes/` — correctifs versionnés (HTTP 500, endpoints, outputs v11.36).
- `archive/implementations/` — guides d’implémentation par version (realtime/PWA v4, contrôle, GPIO).
- `archive/cleanup/`, `archive/corrections/`, `archive/deployment/` — divers historiques.

---

## 🔄 Maintenance de cet index

Lors de l’ajout d’une documentation :

1. Placer le fichier dans `docs/` (vivant) ou `docs/archive/<catégorie>/` (instantané historique).
2. Ajouter une entrée dans la section appropriée ci-dessus.
3. Mettre à jour la date de l’index.

Un document est **archivé** quand il est spécifique à une version passée, qu’il
décrit un correctif/diagnostic ponctuel résolu, ou qu’il a été consolidé ailleurs.

---

**© olution — Serveur unifié n³ IoT**
