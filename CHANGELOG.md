# Changelog FFP3 Datas

Toutes les modifications notables de ce projet sont documentees dans ce fichier.
Le format est base sur [Keep a Changelog](https://keepachangelog.com/fr/1.0.0/)
et ce projet adhere a [Semantic Versioning](https://semver.org/lang/fr/).

## Politique de maintenance

- Ce fichier reste volontairement court (fenetre recente).
- Les entrees anciennes sont archivees dans `docs/changelog/archive/`.
- Les garde-fous automatiques sont assures par `tools/changelog-maintenance.ps1`.
- Rotation recommandee : conserver les 40 dernieres entrees, taille cible <= 300KB.

## [6.77.0] - 2026-12-28

### Ajout — Connecteur MCP : caméras, photos, mises à jour, réglages du site et journal (`docs/MCP.md` § 14)
- **Caméras** : `iot_camera_status` (état, diagnostic, réglages demandés et appliqués) et une ligne par caméra dans `iot_overview` ;
  `iot_camera_settings` règle image, heures de prise de vue et veille d'une caméra ou des trois, tout ou rien, avec les mêmes
  bornes que la page de contrôle (`GalleryCameraSettings`).
- **SQL en lecture** : une requête fausse donne le message de la base (`sql_failed`), valeurs et comptes masqués, au lieu d'« erreur interne ».
- **Photos** : `iot_gallery_quality` mesure luminosité, zones brûlées et teinte verte heure par heure, avec comparaison de deux
  périodes ; `iot_gallery_sheet` réunit 2 à 12 photos datées sur une image.
- **Mises à jour OTA** : `iot_ota_status` donne la version publiée et installée de chaque carte et caméra ; une carte éteinte depuis
  plus de 7 jours n'est plus confondue avec une carte en retard. `iot_ota_channel` suspend ou reprend un canal.
- **Site** : `iot_site_config` (lecture), `iot_site_setting`, `iot_notification_policy`, `iot_device_registry`, `iot_nav_page`,
  `iot_gallery_restore` ; `iot_gallery_list` montre la corbeille (`trash`). Un code est demandé pour réduire une alerte ou rendre
  public un appareil réservé.
- **Journal des interventions** (`site_journal`, migration additive `2026_12_site_journal.sql`, CRON) : `iot_journal` et
  `iot_journal_write` ; chaque réglage changé par le connecteur y est noté, et `iot_contact_timeline` le rapproche des pertes de contact.
- Écritures fermées par défaut : `MCP_CAMERA_CONTROL_ENABLED` et `MCP_SITE_ADMIN_ENABLED`, sans effet sur le pilotage des pompes.

### Correctifs
- **État des caméras plus juste** (connecteur et pages galerie) : une caméra réglée sur une longue veille n'est plus dite hors ligne entre deux réveils, et une carte S3 de l'aquaponie, qui partage son numéro de carte, ne la fait plus passer pour connectée.
- **Corbeille photo** : restaurer n'écrase plus une photo du même nom déjà dans la galerie ; la page signale celles restées en corbeille.
- Lire un réglage ne crée plus la table `serverSettings` (erreur MariaDB 1792 dans les lectures du connecteur) ; `iotDevices` et
  `navPages` ne sont plus créées à l'intérieur d'une transaction.
- Page de connexion du connecteur : la permission d'écriture ne parle plus seulement de pompes et de chauffage.
- **Dépendance** : `egulias/email-validator` 4.0.7 (deux failles publiées le 28/12/2026).
- La page des réglages annonçait « important » comme mode d'alerte par défaut ; le code applique « full ». Affichage seul.

## [6.76.1] - 2026-12-27

### Amélioration — Bloc de période des pages de suivi
- « Filtrage des données » devient **« Choisir la période »** (aquaponie, potager, élevage, énergie, Raspberry), avec un
  calendrier au lieu d'un entonnoir ; « Période personnalisée » devient « Autres dates ».
- Correctif — **Poissonglouton** : le formulaire de dates et l'export CSV, qui menaient à une erreur 405 (la page montre
  toujours les 72 dernières heures), ne s'affichent plus. Le bloc y est titré « Période affichée ».
- Éditeur d'affichage : ce bloc s'appelle « Période et état du système » pour toutes les familles.
- Tests : `PeriodBlockTitleTest`.

## [6.76.0] - 2026-12-26

### Améliorations — Administration, lot 4 de l'audit UI/UX (`docs/AUDIT_UI_UX_2026-12.md`)
- **Supervision en cinq rubriques** (État, Appareils, Pages, Réglages, Maintenance) avec sommaire ; une seule est
  affichée à la fois. Hauteur : 2 300 à 4 300 px sur ordinateur au lieu de 18 200, 2 300 à 5 500 px sur téléphone au lieu
  de 27 200. Chaque rubrique a son adresse (`/supervision#reglages`), le bouton Retour fonctionne et les liens existants
  (`#rpi-devices-section`) ouvrent la bonne. Sans JavaScript, tout reste affiché. Les pages de test et les groupes de
  réglages opérationnels sont repliés. Aucun lien, réglage ni interrupteur de menu n'est retiré.
- **Menu sur ordinateur** : il passe à la ligne au lieu de couper « Admin » et le bouton de thème.
- **Un seul système de dialogue** : `confirmModal` (renvoie aussi une promesse) et `alertModal`, chargés sur toutes les
  pages, remplacent les boîtes du navigateur. Bouton rouge pour une perte, vert sinon ; Échap annule.
- **Journal HMAC, cache et script de déploiement** : ces pages n'avaient aucun menu sur téléphone.
- **Presets d'affichage** : enregistrer ou supprimer affiche un message discret au lieu d'une boîte d'alerte.
- Correctif : une ancre pouvait arrêter la Supervision au mauvais endroit (`#wrapper` défilait en plus de la page).
- Tests : `UiAuditLot4Test`.

## [6.75.1] - 2026-12-26

### Correctif — un Raspberry n'est plus dédoublé selon les majuscules de `device`
- L'annuaire (`RpiDeviceDirectory::merge()`, `entry()`) et la recherche du connecteur MCP distinguaient `raspn3-6d1d`
  (fiche déclarée) de `raspN3-6d1d` (valeur envoyée) : la fiche passait « hors ligne » et un doublon « appareil non
  déclaré » recevait les mesures. Les deux graphies désignent désormais le même Pi ; celle du catalogue est affichée et
  la restriction « réservé aux admins » suit. Les mesures en base ne sont pas modifiées. Reprend la PR #126.
- Un identifiant déclaré composé uniquement de chiffres (« 1234 ») ne fait plus planter l'annuaire.
- Tests : `RpiMultiDeviceTest`, `RpiMultiDeviceMcpTest`. Doc : `docs/API_RPI.md` §§ 6.1 et 6.3.

## [6.75.0] - 2026-12-26

### Améliorations — Lecture des données, lot 3 de l'audit UI/UX (`docs/AUDIT_UI_UX_2026-12.md`)
- **Première mesure visible dès l'arrivée** sur les pages de suivi (aquaponie, potager, élevage, énergie, Raspberry,
  Poissonglouton) : bandeau, titre et marges resserrés. Poissonglouton affiche ses compteurs avant l'état du système.
- **Choix de la période au-dessus des graphiques** : 1 h à 30 j, « Avant » / « Après », dates affichées. Simples liens,
  qui fonctionnent sans JavaScript et conservent l'affichage et le Raspberry choisis. Les durées partent de la dernière
  mesure reçue, et non de l'heure actuelle : un module arrêté montre ses dernières données au lieu d'une page vide.
  « Choisir les dates » mène au formulaire, resté en bas de page avec l'export CSV. Même principe sur `/tide-stats`.
- **Période passée** : les mesures reçues en direct ne s'ajoutent plus à son graphique ; les cartes gardent la dernière valeur.
- **Filtre de période** : boutons, dates et « Intervalle » ne sont plus coupés, sur ordinateur comme sur téléphone.
- **Connexion** : texte du bouton en blanc (contraste oublié au lot 2).
- Retirés : `period-nav.js` et `_set_period_js.twig`, devenus inutiles. Tests : `UiAuditLot3Test`.

## [6.74.0] - 2026-12-26

### Améliorations — Interface, lot 2 de l'audit UI/UX (`docs/AUDIT_UI_UX_2026-12.md`)
- **Nourrissage** : un appui n'envoie plus qu'une commande. Elle était renvoyée jusqu'à 3 fois quand la réponse se
  perdait, soit jusqu'à 3 repas. Sans réponse, la page relit le compteur et dit si le repas est demandé, s'il ne l'est
  pas, ou s'il faut vérifier le compteur.
- **Pompe aquarium** : l'arrêt et « Forcer OFF » demandent confirmation ; la mise en marche et « Auto » restent directs.
- **Niveaux d'eau** : l'axe est inversé et titré « Distance capteur → eau (cm) » ; la courbe monte quand l'eau monte.
  Les cartes rappellent qu'une petite distance veut dire plus d'eau. Description et glossaire corrigés. Les valeurs,
  les seuils, l'API et les données enregistrées ne changent pas.
- **Contrastes** (WCAG AA) : vert `#007561` et orange `#C24B00` pour les textes en thème clair, textes secondaires plus
  clairs en thème sombre, texte blanc lisible sur les boutons, les bandeaux, les en-têtes de tableau et le badge SYNC,
  réglages de la Supervision lisibles en thème sombre. Les courbes gardent leurs couleurs. Nouvelles variables `--accent-solid` et `--focus-ring`.
- **Clavier et lecteurs d'écran** : contour visible sur les interrupteurs, listes et champs ; nom sur les interrupteurs
  de la Supervision, les réglages, « Mode Live », « Auto-scroll », « Intervalle » et le curseur du timelapse ; tableaux
  larges défilables au clavier.
- Tests : `UiAuditLot2Test`.

## [6.73.0] - 2026-12-26

### Corrections — Interface, lot 1 de l'audit UI/UX (`docs/AUDIT_UI_UX_2026-12.md`)
- **Cases à cocher invisibles** : catégories d'alertes, éditeur d'affichage, « Compte actif », corbeille des galeries.
- **Interrupteurs de la page Supervision** : les trois réglages HMAC et les six réglages opérationnels étaient empilés
  au même endroit et restaient gris même activés. Chacun est à sa place et montre son état.
- **Pages de contrôle** : messages de réussite et d'échec du nourrissage, de changement détecté et de synchronisation
  interrompue enfin affichés ; commandes placées avant l'éditeur d'affichage sur `/aquaponie-control` ; badge SYNC à
  côté du bouton Menu et non plus dessus ; panneaux entiers sur téléphone.
- **Thème sombre** : formulaires et liste des utilisateurs, vue active et Raspberry actif de nouveau lisibles.
- **`/admin/hmac-audit`, page de vidage du cache, script de déploiement** : ces pages ne s'affichaient plus
  (`block('nav_active')` inexistant) ; thème sombre et logo corrigés, y compris sur la page d'erreur 500.
- **Page 404** : page du site avec retour à l'accueil pour un navigateur (`NotFoundController`) ; les cartes et les
  robots reçoivent toujours le texte court `Not found.`.
- **Connexion** : le bouton affiche « Connexion... » pendant l'envoi. **Timelapse** : barre de défilement visible en
  thème clair.
- **CSS et JS** : la version est ajoutée à toutes les adresses (`?v=`) ; un correctif s'affiche dès la mise à jour, sans
  attendre la fin du cache d'un mois. Repli hors ligne du service worker adapté.
- Tests : `UiAuditLot1Test`, `NotFoundControllerTest`.

## [6.72.1] - 2026-12-26

### Corrections — Application installée, page d'accueil, API temps réel
- **Application installée (service worker)** : quand le serveur était injoignable, une page d'accueil enregistrée des
  semaines plus tôt s'affichait comme si elle était à jour, avec le statut « Erreur ». Aucune page HTML n'est plus mise
  en cache : une page « Serveur injoignable » avec un bouton « Réessayer » s'affiche à la place. Les polices Google
  ne sont plus bloquées. Les téléphones se mettent à jour seuls à la prochaine ouverture en ligne.
- **Accueil** : texte raccourci, valable quelles que soient les cartes masquées ; heures affichées à Casablanca
  (elles étaient en heure de Paris) ; mention du point orange, jamais affiché, retirée.
- **Thème sombre** : icône du bouton de thème de nouveau visible sur ordinateur.
- **API** : `…/sensors/since/{timestamp}` (publique) est limitée aux dernières 48 h. Un timestamp très ancien chargeait
  toute la table, origine probable de l'épuisement mémoire (2 Go) du 26/12 à 12 h 08.
- Tests : `ServiceWorkerTest`, `HomePageTest`, `RealtimeSensorsSinceWindowTest`.

## [6.72.0] - 2026-12-25

### Ajout — Carte SD de caméra qui n'enregistre pas
- Page `/gallery/<slug>/control`, « État de la caméra » : nouvel état `sd=2` (« présente mais n'enregistre pas »), signalé
  en alerte. Envoyé par le firmware caméra >= 2.85. Pas de migration.
- Tests : `GalleryCameraDiagTest`.
- Dépendance `laravel/serializable-closure` (tirée par `php-di`) 2.0.13 → 2.2.0 : avis de sécurité GHSA-m597-c24f-qfh7,
  qui bloquait la CI depuis le 24/12. En prod : `composer install` à lancer à la main.

## [6.71.0] - 2026-12-23

### Ajout — Réglages d'image des caméras à distance, diagnostic, renvois reconnus
- **Page `/gallery/<slug>/control`** : exposition, balance des blancs, luminosité, contraste et créneau photo
  (GPIO 109-114), validés côté serveur, « Par défaut (caméra) » = `auto`. Lus par le firmware caméra >= 2.83 au
  réveil suivant. Pas de migration : la ligne est créée au premier enregistrement.
- **État de la caméra** (GPIO 115, jamais renvoyé au firmware) : carte SD, photos non livrées, échecs caméra, signal
  WiFi, réglages appliqués, cause du dernier démarrage, joints au POST version (`GalleryCameraDiag`).
- **Upload** : une photo renvoyée (même `X-Capture-Seq` et même `X-Captured-At`) est reconnue avant le rate-limit et
  acquittée comme la première fois (200 galerie, 202 corbeille) au lieu de créer un doublon ou de répondre 429.
- Dépendances : `slim/slim`, `slim/psr7`, `twig/twig`, `symfony/mime`, `symfony/mailer`, `vlucas/phpdotenv` montées dans leur
  version majeure actuelle (avis de sécurité de novembre-décembre, `composer audit` vert). **En prod : `composer install`
  à lancer à la main**, le `git pull` du CRON ne met pas `vendor/` à jour.
- Tests : `GalleryCameraDiagTest`, `GalleryControlRepositoryTest`, `GalleryUploadControllerTest`.

## [6.70.0] - 2026-12-15

### Ajout — Carte « Capteurs d'ambiance » (Raspberry Pi) sur la page d'accueil
- `home.twig` : la page d'accueil (tuiles écrites à la main) n'avait aucune carte pour les Raspberry. Nouvelle carte
  « Capteurs d'ambiance » (texte collège, lien vers `/rpi` et le glossaire), visible selon l'interrupteur de menu `rpi`
  comme les autres tuiles.
- Témoin live agrégé sur `/rpi/api/realtime/devices` (liste PUBLIQUE : les Pi réservés aux admins n'y figurent pas
  pour un visiteur) : LIVE si au moins un Pi est en ligne, date = réception la plus récente. `fetchOne()` accepte un
  `transform` par module.
- Test : `tests/Ui/HomeRaspberryCardTest.php`.

## [6.69.0] - 2026-12-14

### Ajout — Page `/rpi-control`, mesures reçues seulement, Raspberry réservés aux admins
- **`/rpi-control`** (prod) et **`/rpi-control-test`** (rpi_test), opérateur+, sur le modèle d'`/energie-control`
  (`RpiControlController`, `rpi_control.twig`) : Raspberry connus (lieu, état, dernière réception, mesures reçues /
  non reçues sur 7 jours, lien vers leur page), case **« Réservé aux admins »** (administrateurs, Pi déclarés) et
  éditeur des presets `rpi`. Liens depuis la supervision.
- **Page `/rpi` : seulement ce que le Pi mesure.** Une carte / courbe dont la colonne n'a reçu aucune valeur du Pi
  affiché sur les 7 jours précédant sa dernière mesure est masquée quel que soit le preset (humidité d'un BMP280,
  WiFi d'un Pi en Ethernet) ; bandeau « Non mesuré par ce Raspberry ». Générique :
  `AbstractDataController::unavailableColumns()` → `LayoutResolver::resolve(…, $unavailableColumns)` /
  `DisplayPresetService::pageContext(…)` ; `RpiSensorRepository::columnsWithData()`.
- **Raspberry réservé aux admins** : colonne `iotDevices.admin_only` (migration additive
  `2026_12_iot_devices_admin_only.sql`, CRON ; absente = tout public). Pour les autres visiteurs : absent du sélecteur,
  du choix par défaut, de `…/api/realtime/devices` et de `/rpi-control` ; `?device=` → page sur le Pi par défaut (rien
  n'est révélé), API → 404 `device inconnu`. Bascule `POST /admin/api/devices/{id}/visibility` (CSRF, 409 sans
  migration). Garde-fous : identifiant comparé sans tenir compte de la casse (comme MySQL), fiche désactivée toujours
  réservée, aucun Pi visible → clé `_aucun` (jamais un Pi réservé par défaut), catalogue illisible → rien de public.
- **Menu : une seule entrée Raspberry** (page avec sélecteur) : la déclaration d'un Pi ne crée plus d'entrée propre ;
  les anciennes (`rpi-<device>`) ne s'affichent plus ni ne sont renvoyées par la bascule du menu
  (`TemplateRenderer::isPerDeviceRpiNavKey()`) ; plus d'interrupteur de menu par Pi dans la supervision.
- **Textes** : page `/rpi` générique (« capteurs d'ambiance », BME280 ou BMP280), légende du capteur déduite des mesures,
  « Lectures du capteur en échec » ; glossaire : rubrique « Raspberry Pi & capteurs d'ambiance » (Raspberry Pi,
  BME280 / BMP280, I²C, pression atmosphérique et au capteur, humidité relative, charge CPU, signal WiFi) ; descriptions MCP ;
  cadre « Air ambiant ».
- Non filtré à ce stade : le connecteur MCP (comptes autorisés) peut encore lire un Pi réservé.
- Tests : `LayoutResolverTest` (+3), `RpiMultiDeviceTest` (+9), `CsrfMiddlewareTest` (+1), `IotDeviceRepositoryTest` (+2), `RpiRoutesTest` (+6),
  `DeviceAdminEditTest` (+3), `DeviceAdminRpiTest` (+1), `TemplateRendererNavTest`. Docs : `docs/API_RPI.md` § 4, § 7,
  `docs/DISPLAY_PRESETS.md`, `migrations/README.md`.

## [6.68.0] - 2026-12-08

### Ajout — Modifier / supprimer n'importe quel appareil enregistré depuis la supervision
- `/supervision`, « Catalogue d'appareils » : colonnes **Lieu / notes** et **Actions** (administrateurs) sur
  **toutes** les fiches (toutes familles, appareils historiques compris, actives ou non) avec **Modifier**
  (formulaire en ligne : libellé, Board, environnement, lieu / notes, actif) et **Supprimer** (confirmation ;
  les mesures déjà reçues sont conservées). Raccourci **Modifier** pour chaque Pi déclaré dans « Raspberry Pi
  connus ». Routes existantes `POST /admin/api/devices/{id}` et `…/{id}/delete` (CSRF).
- Raspberry (`rpi`) : Board (Pi renommé) ou environnement modifié → page et carte Live recalculées
  (`/rpi[-test]?device=`) et entrée de menu propre au Pi déplacée ; fiche désactivée ou supprimée → entrée
  retirée. Entrées partagées `rpi` / `rpi-test` jamais touchées ; autres familles : URLs inchangées.
- `update` valide l'environnement (liste `TableConfig::environments()`), la longueur du libellé (128) et des
  notes (255), comme la création.

### Correctif — un appareil historique supprimé ne réapparaît plus
- Le seed d'`IotDeviceRepository` réinsérait les 11 appareils historiques (ffp3, msp1, n3pp, energie, rpi,
  pgl) à la première écriture suivante : leur suppression était sans effet. Une suppression est désormais notée
  dans la nouvelle table **`iotDevicesDeleted`** (migration additive `2026_12_iot_devices_deleted.sql`, aussi
  auto-créée par le repository, reflétée dans `docker/mysql/init/93-iot-devices.sql`) ; le seed l'ignore, et
  redéclarer l'appareil efface la marque.
- Tests : `DeviceAdminEditTest` (15 cas), `IotDeviceRepositoryTest` (+2). Docs : `docs/API_RPI.md` § 6.3,
  `docs/CONTRACTS_AND_DEVICES.md`.

## [6.67.0] - 2026-12-08

### Ajout — Famille « rpi » multi-appareils (champ `device`) et mesures rejouées horodatées (`measured_at`)
- **Plusieurs Raspberry Pi** dans les tables `rpiData` / `rpiDataTest`, distingués par le champ POST
  optionnel **`device`** (1-30 caractères `[A-Za-z0-9-]`, sinon **400 « device invalide »** sans
  insertion ; contact journalisé `device_invalid`). Sans `device` (client 1.0.0) : colonne NULL,
  « Raspberry principal (sans identifiant) » — comportement inchangé, en test comme en prod.
- **`measured_at`** (epoch, s) : heure de mesure d'une mesure rejouée depuis la file locale du Pi,
  retenue comme `reading_time` si elle tombe dans [maintenant − 24 h ; maintenant + 5 min] (fuseau
  `APP_TIMEZONE`), sinon ignorée et journalisée (mesure enregistrée à l'heure de réception). Nouvelle
  colonne **`received_at`** (heure de réception) : la **santé** (en ligne < 300 s, uptime sur 1 440
  lectures/jour, `readings_today`) se calcule désormais sur la réception, **par appareil**.
  `measured_at` n'est couvert par le HMAC qu'en mode body-signing `X-Sig-*` (pas en legacy ni clé API).
- Migration **additive** `migrations/2026_12_rpi_tables_devices.sql` (colonnes `device`,
  `received_at`, index `(device, reading_time)` et `(device, received_at)`) — appliquée seule par le
  CRON AutoMigrate / `iot_migrate` ; reflétée dans `docker/mysql/init/94-rpi.sql`. Tant qu'elle manque,
  l'ingestion reste celle de 6.66 (le `device` reçu est journalisé, la mesure n'est pas perdue).
- **API** `/rpi[-test]/api/realtime/*` : paramètre **`?device=`** (identifiant ou `_principal`) sur
  `sensors/latest`, `sensors/since/{ts}`, `system/health` ; sans paramètre, **appareil par défaut**
  (premier Pi déclaré qui a des mesures, sinon le plus récemment reçu) ; chaque réponse indique
  `device` / `device_label` / `device_declared`. Nouvelle route **`…/devices`** : chaque Pi avec sa santé.
- **Page `/rpi[-test]`** : sélecteur de Raspberry (`?device=`) ; cartes, graphiques, alerte « capteur
  figé », export CSV (`rpi_data_<device>_….csv`), polling live et navigation de période limités à
  l'appareil choisi ; presets conservés. Crochet générique `AbstractDataController::decorateContext()`
  (sans effet pour les autres familles) ; `realtime-updater.js` accepte une chaîne de requête
  (`apiQuery`) ; `period-nav.js` conserve `device`.
- **Annuaire** `App\Service\Rpi\RpiDeviceDirectory` : appareils déclarés dans `iotDevices` (famille
  `rpi`, `board` = valeur `device` du Pi, `notes` = lieu) + appareils observés dans la table. Un Pi non
  déclaré reste enregistré et s'affiche « appareil non déclaré » ; la **supervision** liste les Pi
  (prod / test, dernière réception, état) avec un bouton **Déclarer** qui pré-remplit l'assistant
  (nouveau champ « Lieu / notes ») ; l'assistant vérifie le format de `board` pour `rpi` et crée page
  et carte Live propres à l'appareil (`?device=`). Graine `n3-rpi-01` : `board` NULL (principal).
- **MCP** : `iot_overview` et `iot_health_report` présentent un module / une entrée par Raspberry
  (`rpi:<env>:<device>`, statut sur la réception) ; `iot_latest`, `iot_series`, `iot_sensor_health`
  acceptent `device` et, sans lui, répondent `per_device` (un bloc par Pi). Portée par
  `McpReadRepository::withRpiDevice()` ; annuaire `Mcp\Support\RpiDevices` sur la connexion lecture
  seule, câblé explicitement (dépendance optionnelle, `ContainerWiringTest`).
- Contrat `contracts/rpi.json` (champs `device`, `measured_at`), `docs/API_RPI.md` § 6,
  `docs/ENDPOINTS_ESP32_SERVEUR.md`, `CLAUDE.md` / `.cursorrules`.
- Tests : POST avec / sans `device`, `device` invalide, `measured_at` dans / hors fenêtre, intégrité
  `X-Sig-*`, base non migrée ; portée appareil du repository et santé sur la réception ; annuaire ;
  migration additive et idempotente ; API `?device=` / `…/devices` / page ; outils MCP par appareil ;
  déclaration d'un Pi depuis la supervision.

## [6.66.1] - 2026-12-07

### Sécurité — Dépendance `minishlink/web-push` retirée (`composer audit` vert)
- `composer audit` signalait 17 avis sur `master` (job CI « Audit sécurité des dépendances » rouge) :
  `spomky-labs/pki-framework` (12), `symfony/http-client` (3), `web-token/jwt-library` (2), plus des
  paquets `web-token/jwt-*` abandonnés. Tous arrivaient par `minishlink/web-push` ^8.0.
- Cette bibliothèque n'est utilisée par **aucun** code serveur (aucun envoi de notification push ; le
  service worker ne fait que recevoir) : elle est retirée de `composer.json`, ce qui retire du lock
  20 paquets transitifs (web-token, spomky-labs, Guzzle, `symfony/http-client`, paragonie…), aucun
  n'étant appelé directement. Une simple montée de version n'était pas possible : les correctifs de
  `web-token/jwt-library` (≥ 4.2.10) exigent PHP 8.2 alors que le projet cible PHP 8.1.
- Si l'envoi de notifications push est un jour implémenté : `minishlink/web-push` ≥ 10 (PHP 8.2).
- `docs/deployment/DEPLOYMENT_GUIDE.md` : plus de vérification de `vendor/minishlink`.

## [6.66.0] - 2026-12-07

### Ajout — Famille « rpi » : Raspberry Pi + BME280 (température / humidité / pression)
- Nouvelle famille « mesure seule » sur le modèle du banc énergie (ni outputs ni heartbeat) :
  un script Python sur Raspberry Pi lit un BME280 (I²C) et poste toutes les 60 s.
- Environnement `rpi_test` (`TableConfig`, `Env`, `EnvironmentMiddleware`, MCP) ;
  `TableConfig::getRpiDataTable()` → `rpiData` / `rpiDataTest`.
- Ingestion `POST /rpi[-test]/post-data` (`RpiPostDataController`) : même authentification que les
  firmwares (`X-Sig-*`, `timestamp`+`signature`, repli `api_key`), dépendances optionnelles câblées
  explicitement. Champs : `TempAir`, `Humidite`, `Pression` (hPa absolue), `TempCpu`, `ChargeCpu`,
  `Rssi`, `I2cErreurs`, `Uptime` — tous optionnels (absent → `NULL`).
- Page publique `/rpi` et `/rpi-test` (`RpiCatalog` : cartes live, alerte capteur figé, graphiques
  température/humidité, pression, CPU ; période, export CSV, presets) et API `/rpi[-test]/api/realtime/*`
  (en ligne si mesure < 300 s, uptime sur 1 440 lectures/jour).
- Migration additive `2026_12_rpi_tables.sql` (appliquée par le CRON) + init Docker `94-rpi.sql` ;
  contrat `contracts/rpi.json` ; appareil `n3-rpi-01` (catalogue `iotDevices`) ; section
  « Raspberry Pi (BME280) » de la supervision (bascule du lien de menu).
- MCP : famille `rpi` dans `FieldCatalog` (`iot_overview`, `iot_latest`, `iot_series`…) ; seuil hors
  ligne des familles « mesure seule » centralisé (`FieldCatalog::measureOnlyOfflineSeconds()` :
  énergie 90 s, rpi 300 s) au lieu d'un cas particulier `energie` dans `OverviewTool` et
  `HealthReportBuilder`.
- Doc : `docs/API_RPI.md` (contrat complet, exemple Python de signature HMAC), endpoints, inventaire.
- Tests : `RpiPostDataControllerTest`, `RpiRoutesTest`, `RpiRealtimeDataProviderTest`, environnements,
  routes publiques, câblage DI, alignement du contrat.

## [6.65.2] - 2026-11-26

### Correctif — Journaux toujours servis quand le DocumentRoot est `public/`
- Les refus ajoutés en 6.64.0 sont dans le `.htaccess` de la racine du dépôt. En production le
  DocumentRoot est `public/` : ce fichier n'est pas lu, et `GET /cronlog.txt` (ou `error_log`,
  `hmac-audit.log`, archives `.gz`) redevient 200 dès que le SAPI web recrée le fichier
  (cwd = `public/`, constaté le 24/11/2026). `public/.htaccess` refuse maintenant ces noms
  (`FilesMatch`), sans toucher la route `/admin/hmac-audit`.
- Le `.htaccess` racine n'interdit plus le préfixe nu `hmac-audit` (la règle `.log` / `.gz`
  couvre `hmac-audit.log`) : avec un DocumentRoot à la racine, `GET /admin/hmac-audit` était un 403
  avant même l'authentification.
- Test : `RoutesConfigSecurityTest::testPublicHtaccessDeniesLogFilesByName`.

## [6.65.1] - 2026-11-24

### Correctif — Statut caméra du timelapse : dernier contact ignoré
- `GalleryCameraStatus` ne lisait que le format brut `Y-m-d H:i:s`, alors que
  `GalleryControlRepository::getLastBoardRequest()` rend `d/m/Y H:i:s` en heure de Casablanca
  (`BoardRepository::formatTimestamp`). Le contact était donc ignoré : la caméra msp1, qui
  interroge le serveur toutes les quelques minutes sans envoyer de photo depuis le 20/11/2026,
  apparaissait « HORS LIGNE » au lieu de « CONNECTÉE, SANS PHOTO ». Les deux formats sont lus.
- Tests : `GalleryCameraStatusTest::testDisplayFormattedContactFromRepositoryIsRead`.

## [6.65.0] - 2026-11-24

### Fonctionnalité — Timelapse : nuits masquées, seuil de nuit unique, vrai statut caméra, heure de Casablanca
- **Nuits masquées par défaut** : case « Masquer les nuits » (cochée, mémorisée dans le navigateur) ;
  l'API `/api/gallery/{slug}/photos` accepte `night=hide` et retire les photos de nuit **avant**
  l'échantillonnage (`meta.night_hidden`, `meta.night_unknown`, `meta.night_luma`). Sans le paramètre,
  l'API rend toujours toutes les photos (compatibilité). Le bandeau indique « N photos de nuit masquées ».
- **Seuil de nuit unique** `GALLERY_NIGHT_LUMA` (défaut 32 / 255, Supervision → Galeries photo) :
  remplace la constante `DARK_FRAME_LUMA` du CRON de normalisation et sert aussi au filtre du
  timelapse. La luminance mesurée (`params.mean_luma` du méta) est relue : changer le seuil ne
  demande pas de renormaliser. Photo pas encore analysée → affichée.
- **Vrai statut caméra** au lieu du « EN LIGNE » fixe (`App\Service\GalleryCameraStatus`) :
  EN LIGNE (photo < 2 h), CONNECTÉE, SANS PHOTO (contact `Boards.last_request` < 30 min sans photo
  récente — cas de la caméra msp1 le 24/11/2026), HORS LIGNE (cas ffp3 : rien depuis le 11/11),
  avec la version firmware caméra (GPIO 100).
- **Heures en heure de Casablanca** (`DisplayTime::DISPLAY_TZ` → `TIMELAPSE_BOOT.timeZone`) :
  horloge, horodatage incrusté, échelle, champs Début / Fin et vidéo exportée, quel que soit le
  fuseau du navigateur.
- **Mise en page** : en-tête commun des pages de suivi (`partials/_hero_data.twig`) et bandeau de
  statut coloré (vert / orange / rouge).
- **Dépendances (sécurité)** : `twig/twig` 3.27.1 → 3.31.1 (CVE-2026-133763 à -133772 : sandbox,
  autoescaping), `web-token/jwt-library` 3.4.10 → 3.4.13 (JWE/JWS, avis du 08/11/2026),
  `spomky-labs/pki-framework` 1.4.2 → 1.6.3, et leurs dépendances symfony/console, symfony/string,
  polyfills. `composer audit` faisait échouer la CI (« Audit sécurité des dépendances »).
- Docs : `docs/TIMELAPSE.md`. Tests : `GalleryCameraStatusTest`,
  `GalleryListPhotosTest::testNightHideRemovesDarkPhotosBeforeSampling`.

## [6.64.0] - 2026-11-24

### Sécurité — Journaux et photos brutes plus servis par Apache ; mail d'alerte avec l'erreur réelle
- **Journaux publics** (constaté le 24/11/2026) : `GET /cronlog.txt` → 200 (sortie du `git pull` de la
  crontab, 490 Ko) et `GET /error_log.AAAA-MM-JJ.gz` → 200. Le DocumentRoot étant la racine du dépôt,
  Apache servait tout fichier existant avant le routeur. Nouvelles règles `.htaccess` :
  `(^|/)(cronlog|error_log|hmac-audit)[^/]*$` et `\.(log|gz)$` → 403 (racine ou sous-dossier).
- **Photos brutes** : `GET /uploads/{slug}/<photo>.jpg` → 200, y compris pour une photo mise à la
  corbeille (`uploads/trash/`). `RewriteRule ^uploads/ - [F,L]` : les photos ne passent plus que par
  `/gallery/{slug}/files/` (photo encore en galerie) et `/admin/gallery/{slug}/trash/files/` (admin).
- **Mail « Erreur répétée »** : il ne donnait que le message normalisé (« Exception non gérée ») et
  renvoyait vers le journal. Il liste maintenant chaque erreur distincte des 5 dernières minutes
  (5 au plus) : message réel, page (méthode + URL **sans query string**), fichier:ligne **relatif au
  dépôt**, nombre d'occurrences et heure de la dernière. Le sujet reprend le message normalisé.
- **Docs** : les liens vers `https://iot.olution.info/public/cronlog.txt` (déjà 404) sont remplacés
  par la lecture SSH / cPanel / `iot_read_file` ; exemple de mail à jour (`docs/ERROR_ALERT_SERVICE.md`).
- Tests : `RoutesConfigSecurityTest::testHtaccessBlocksLogsAndRawUploads`,
  `ErrorAlertServiceTest::testAlertBodyGivesRealErrorPageAndCodeWithoutSecrets`.

## [6.63.0] - 2026-11-18

### Fonctionnalité — Potager masqué par défaut, capteurs désactivés, journaux et quota disque
- **Page aquaponie** : l'ultrason du bac potager est fixe (décision du 18/11/2026). Carte `EauPotager`
  masquée par défaut (et dans « simple »), série `EauPotager` en **légende décochée** dans tous les
  presets intégrés : un clic l'affiche. Un preset enregistré (éditeur de `/aquaponie-control`) qui la
  remet en « affiché » l'emporte. Aucune donnée retirée (stockage, export, connecteur).
- **Capteur désactivé ≠ capteur figé** : quand le diagnostic d'écho firmware (`wlAquaStatus` /
  `wlPotaStatus`) vaut `disabled`, `iot_sensor_health` renvoie le statut `disabled` (information,
  `disabled_fields`, hors `suspect_fields`), le rapport de santé le range dans `sensor_info` (aucune
  raison orange) et la carte de la page affiche « Capteur désactivé par le firmware » au lieu de
  l'alerte « figé ». Contrôles serveur (marées, trop-plein, niveau bas) et alertes e-mail inchangés.
- **Même date « figé depuis »** : le rapport de santé analyse la même fenêtre (48 h) et fait le même
  calcul que `iot_sensor_health` (avant : 12 h contre 48 h) ; « depuis au moins le » si le début est
  hors fenêtre. `EauReserve` est jugée figée **seulement** si la pompe de réserve a tourné pendant la
  répétition (réserve immobile pompe à l'arrêt = normal).
- **Journaux** : `cronlog.txt` nu (sortie de la ligne `git pull` de la crontab, 118 Mo — Monolog écrit
  seulement les copies `cronlog-AAAA-MM-JJ.txt`) et `error_log` sont archivés chaque nuit en
  `<nom>.AAAA-MM-JJ.gz`, **vidés** sur place, archives supprimées après `LOG_RETENTION_DAYS` jours
  (défaut 30, réglage BDD/.env) — nouveau `LogRotationCommand` dans l'orchestrateur CRON.
- **Disque** : le volume partagé (`disk_free_space`) n'est plus qu'une information ; les règles jugent
  le **quota du compte** (`quota -w`, sinon `DISK_QUOTA_BYTES` + `du`, sinon « inconnu » sans alerte).
  Le rapport liste les journaux de plus de 50 Mo (bloc `logs`).
- **Refactorisation** : `Config\SensorFieldMap`, source unique des capteurs physiques, colonnes de
  diagnostic d'écho et champs jugés « figés » (FieldCatalog, rapport de santé, outil MCP, alertes
  dérivées, page de suivi, conversion mm → cm).
- Tests : catalogue / presets / rendu FFP3, `SensorHealthToolTest`, `McpHealthTest`,
  `LogRotationCommandTest`, `SensorFieldMapTest`, `ContainerWiringTest`.

## [6.62.1] - 2026-11-18

### Correctif — Graphique des niveaux d'eau cadré sur les courbes
- **Page aquaponie, « Niveaux d'eau »** : l'axe des ordonnées partait toujours de 0, ce qui écrasait
  les variations (marées de quelques cm). Les aires Highcharts (`areaspline`) se remplissent jusqu'à
  0 par défaut (`threshold: 0`), ce qui force le zéro sur l'axe. Nouvelle option de série du catalogue
  `fit_to_data` (→ `threshold: null` dans `n3-layout-charts.js`) : l'aire se remplit jusqu'au bas du
  graphique et l'axe se cadre sur les courbes, comme pour la température. Activée sur Aquarium,
  Réserve et Potager ; `minRange` de 5 cm sur l'axe pour qu'un niveau quasi stable ne remplisse pas
  toute la hauteur. Test : `Ffp3CatalogTest::testWaterLevelAxisFitsTheCurvesInsteadOfStartingAtZero`.

## [6.62.0] - 2026-11-15

### Correctif — Erreurs remontées par la production le 14/11/2026
- **`GET /energie` → 500 (4×)** : `2026_10_energie_tables.sql` contenait un `INSERT … navPages`, donc
  « non additive » : `AutoMigrateCommand` l'ignorait et `energieData` / `energieDataTest` n'existaient
  pas. L'`INSERT` est retiré (lien déjà semé par `NavPageRepository`) → le CRON (ou `iot_migrate`) crée
  les tables seul. `AbstractSensorRepository` rend « aucune donnée » quand la table manque
  (`App\Util\MissingTable` : 42S02 / 1146 seulement, les autres erreurs SQL remontent) ;
  `AbstractDataController` affiche « Banc énergie pas encore installé » (HTTP 200, `noindex`) ;
  les outils MCP renvoient l'erreur explicite `table_missing` au lieu d'une erreur interne.
- **`GET /serre` → 500 (1×)** : « Failed to write cache file …/var/cache/twig/86/… ».
  `App\Util\TolerantTwigCache` rend la page sans cache et journalise un WARNING ;
  `App\Util\CacheDirectoryPurger` (vidage admin et `bin/clear-cache.php`) ne supprime plus que les
  fichiers, garde l'arborescence et recrée la racine. `iot_health_report` : bloc `cache` et raison
  orange `cache_non_inscriptible`.
- **Alerte `ffp3:sensor-absent:EauAquarium` restée ouverte** : la clôture ne dépend plus de l'envoi de
  l'e-mail « rétabli » (filtré en mode `important`) ; elle a lieu après 3 mesures valides consécutives
  (`SENSOR_RECOVERY_MIN_READINGS`). Le prochain passage du CRON clôt l'alerte en cours.
- **Fausses alertes P1 « Niveau d'eau aquarium bas » (~37 e-mails du 11 au 13/11)** :
  `App\Service\WaterLowGuard` exige un niveau bas confirmé sur 3 mesures et un capteur fiable sur
  24 mesures (`wlAquaStatus` = ok, `wlAquaTimeouts` = 0, couverture ≥ 80 %). Sinon, l'alerte part en
  P3 « mesure peu fiable ». Anti-rebond : un seul e-mail P1 par incident, puis un rappel toutes les
  6 h (`var/cache/water_low_state.json`, réglages `WATER_LOW_*`).
- **Vérifié, rien à corriger** : `ClockDriftAlertService` (table `device_contacts` présente et
  alimentée, aucun WARNING les 14 et 15/11).

## [6.61.1] - 2026-11-14

### Correctif — Rétablissement pompe MCP et confirmation SQL (repris de la PR IOT_n3 #47, ex-6.53.1)
- **Pompe aquarium** : `McpRestoreCommand` écrivait GPIO 16 avec un id 0. `OutputWriter`
  refusait l'écriture sans erreur, le cron marquait l'échéance « faite », et la pompe restait
  arrêtée (le POST firmware avait épinglé GPIO 16 à 0 pendant le forçage 117 = 2). Le
  rétablissement écrit maintenant 16 par GPIO, et n'est clos que si 117 vaut 0 et 16 vaut 1.
  Un nouvel arrêt ou un passage en maintenance annule le minuteur précédent.
- **`iot_sql`** : un `UPDATE LOW_PRIORITY`, un nom `schema.table` ou une virgule
  (`UPDATE a, ffp3Outputs`) échappait à la détection de table. La confirmation
  « outputs de production » et l'interdiction d'écrire dans les tables MCP n'étaient
  plus exigées. Un `WHERE` présent seulement dans une chaîne ne compte plus comme filtre.
- **Tests** : `ContactTimelineToolTest` neutralise le facteur nuit (GPIO 126). Il dépendait de
  l'heure réelle et n'était vert qu'entre 8 h et 19 h (période attendue 6000 s au lieu de 2000 s).

## [6.61.0] - 2026-11-11

### Ajout — Le serveur applique seul ses migrations additives (diagnostic d'écho ultrason jeté depuis 6.57.0)
- **Constat** : `2026_11_ffp3_echo_diag.sql` jamais appliquée en production → `wlAquaDiag` / `wlPotaDiag`
  envoyés par ffp5cs 15.35 ignorés (colonnes absentes), capteur ultrason aquarium muet depuis le 31/10 sans
  cause lisible. Même cas pour `2026_11_heartbeat_resources.sql`.
- **CRON `AutoMigrateCommand`** (en tête de chaque run) : applique les migrations ENTIÈREMENT additives du
  dépôt (ADD COLUMN / ADD INDEX / CREATE TABLE / CREATE INDEX) restées en attente ; examen dès que
  `migrations/` change (déploiement git) et au plus toutes les `AUTO_MIGRATE_INTERVAL_SECONDS` (900 s).
  Fichier en échec retenté après 24 h ou dès correction ; `AUTO_MIGRATE_EXCLUDE` (CSV) ; coupure par
  `AUTO_MIGRATE_ENABLED=false` (réglage opérationnel admin, groupe Maintenance, ou `.env`). Journal
  `[auto-migrate]`, audit `cron:migrate`, e-mail système (info si appliqué, alerte si échec).
- **`bin/migrate.php [--dry-run]`** (CLI gardé) ; appelé par `bin/deploy.sh` et le hook `post-merge`.
- **`iot_migrate` actif par défaut** (`MCP_MIGRATIONS_ENABLED=true`, code de confirmation inchangé) et
  nouvelles actions `plan_all` / `apply_all` (toutes les migrations en attente, un seul code). Conséquence :
  le scope `iot.control` est désormais annoncé par défaut.
- Moteur commun `Mcp\Sql\MigrationRunner` (outil MCP, CRON, CLI) ; `MigrationCatalog::hash()` / `fingerprint()`.

## [6.60.0] - 2026-11-07

### Ajout — Heartbeat : ressources mémoire / CPU / NVS (analyse charge ESP FFP3 du 07/11)
- Colonnes `maxBlock` (plus grand bloc libre du tas), `idlePct` (% idle CPU) et `nvsUsedPct` (% NVS)
  sur les tables heartbeat (`migrations/2026_11_heartbeat_resources.sql`, additive) ; champs `blk`,
  `idle`, `nvs` du heartbeat (ffp5cs ≥ 15.35, `contracts/ffp3.json`), écrits seulement si la colonne existe.
- `iot_contact_timeline` affiche le plus grand bloc libre sur chaque heartbeat.
- Note de contrat : depuis ffp5cs 15.35, `min` est le plancher heap depuis le boot (avant : plancher
  historique rechargé de la NVS, identique sur plusieurs boots).

## [6.59.0] - 2026-11-07

### Ajout — Pertes de contact diagnosticables (incident FFP3 WROOM du 06/11/2026)
- **Diagnostic** `docs/DIAGNOSTIC_FFP3_PERTE_CONTACT_2026-11-06.md` : chronologie 06/11 (dernier POST
  16:39:18, dernier heartbeat 16:40:27, OTA 15.33 publiée 16:01:42, caméra du site toujours active),
  check OTA à chaque réveil (3 s après le mail de réveil), rollback ESP-IDF activé mais validation sur
  simple uptime, horloge firmware en avance d'un cycle de veille par réveil (`getSleptTime` ajoute une
  durée déjà comptée par l'horloge système), bloc suffixe `wlAquaDiag` sans effet sur la signature.
  Verdict : OTA 15.33 la plus probable. Procédure courte : `docs/PROCEDURE_PERTE_CONTACT.md`.
- **Outil MCP `iot_contact_timeline`** (`Mcp\Timeline\ContactTimelineBuilder` + `ContactLossClassifier`,
  pur et testé) : frise fusionnée (POST acceptés en rafales, requêtes rejetées avec motif et décalage
  d'horloge, heartbeats enrichis, OTA serveur / firmware, publications, photos de la caméra du site,
  e-mails, erreurs), dernier contact, prochain réveil attendu, classification probabiliste de la cause
  (OTA, crash, Wi-Fi, horloge/signature, alimentation, serveur) avec preuves pour / contre et liste
  de l'invérifiable. Résumé `contact_loss` dans `iot_overview` et `iot_health_report`.
- **Journal des contacts** `device_contacts` (`ContactRecorder`) dans TOUS les contrôleurs d'ingestion
  (POST FFP3 / N3PP / MSP1 / énergie, heartbeats, rapport OTA) : accepté ou rejeté, motif, mode
  d'auth réel, `clock_offset_s`. Alerte P4 `ClockDriftAlertService` (3 rafales > `CLOCK_DRIFT_ALERT_SECONDS`).
  Toute réponse firmware porte `Date` + `X-Server-Ts` (`/ota-report` : `server_ts` JSON).
- **Journal OTA** : `ota_events` (chaque manifeste / binaire servi par `OtaFileController` : IP, canal,
  `X-Ota-Board`, Range, statut, octets / taille, durée, complet), `ota_releases` (publications détectées
  chaque minute par `OtaReleaseSyncService` : version, canal, carte, empreinte, taille, horodatage,
  auteur git), endpoint signé `POST /<famille>/ota-report` (`OtaReportController`, HMAC obligatoire) →
  `device_events` (check / start / progress / done / fail / rollback / marked_valid, journal de bord, boot).
- **Garde-fous de déploiement** : `OTA_PAUSED_CHANNELS`, `OTA_CANARY_CHANNELS`, `OTA_CANARY_BOARDS`
  (`OtaChannelPolicy`, 503 + Retry-After, aucun octet servi) ; alerte P1 « Module muet après
  téléchargement OTA » (`OtaSilenceAlertService`, `OTA_SILENT_AFTER_DOWNLOAD_WAKEUPS`).
- **Heartbeat enrichi** (firmware ffp5cs ≥ 15.34, n3pp ≥ 4.76, msp ≥ 2.79) : `rst`, `part`, `ota`,
  `fails`, `safe`, `clk`, `wifi_ms`, `wifi_tries`, `rssi`, `version`, `board`, `boot`, `log` → colonnes
  optionnelles des tables heartbeat + `device_events`. Contrat `contracts/ffp3.json` (`heartbeatFields`).
- Migration additive `migrations/2026_11_contact_diagnostics.sql` (tables créées aussi à la première écriture).

### Correctif — Supervision de disponibilité
- `HeartbeatMonitorRepository` : colonne de date par table (`ffp3Heartbeat*` → `timestamp`, autres →
  `reading_time`) — « Unknown column 'reading_time' » rendait la supervision heartbeat FFP3 aveugle
  à chaque passage horaire. Idem `McpReadRepository::lastHeartbeat`.
- `AvailabilityNotifier` : un rétablissement n'est émis que sur un contact **authentifié postérieur**
  au dernier contact connu à l'ouverture (test reproduisant le faux « Réception des données rétablie »
  du 06/11 à 19:40, dû au seuil nuit qui s'allonge).
- Modèle de **réveil attendu** (`Availability\WakeScheduleModel`) : période = max(FreqWakeUp × facteur
  nuit, rafales observées), verdict par **réveils manqués** (`OFFLINE_MISSED_WAKEUPS`, défaut 2),
  e-mail « N réveils manqués, le premier attendu vers HH:MM, prochain vers HH:MM ».
  `DatabaseContactEvidence` câblée dans `DeviceHealthService` et `SystemHealthService` (CRON + container).

### Correctif — Cache Twig
- `TemplateRenderer` : test d'écriture réel du dossier de cache ; non inscriptible (fichiers créés par
  un autre compte sur l'hébergement : CRON vs web) → rendu **sans cache** + une ligne d'error_log au
  lieu d'une erreur 500 sur `/` et `/serre` ; `TWIG_CACHE_DIR` pour déplacer le cache.

## [6.58.0] - 2026-11-06

### Ajout — MCP : outils SQL ciblés (du plus étroit au plus large)
- `iot_db_schema` (admin, lecture seule, métadonnées) : tables (moteur, lignes estimées, taille),
  colonnes et index d'une table, et état de chaque `migrations/*.sql` face au schéma réel
  (`MigrationCatalog` / `MigrationFile` : applied, pending, partial, table_missing, unverifiable).
- `iot_sql_select` (admin, lecture seule, `MCP_SQL_SELECT_ENABLED` défaut true) : une lecture SQL
  (SELECT/WITH/SHOW/DESCRIBE/EXPLAIN), transaction READ ONLY, délai et lignes plafonnés, secrets et
  e-mails masqués ; toute écriture refusée. Lecture partagée avec `iot_sql` (`SqlReader`, extrait).
- `iot_migrate` (admin, `MCP_MIGRATIONS_ENABLED` défaut false, scope `iot.control`) : applique UN
  fichier `migrations/*.sql` du dépôt, uniquement s'il est additif (ADD COLUMN / ADD INDEX / CREATE
  TABLE / CREATE INDEX) ; plan puis code de confirmation `sql_migration` ; instructions déjà en place
  et tables absentes sautées (rejouable), partiel non idempotent refusé ; journal + audit.
- Doc `docs/MCP.md` § 12 (tableau des outils SQL, blocs `.env`), `.env.example`, instructions MCP.

## [6.57.0] - 2026-11-06

### Ajout — FFP3 : diagnostic d'écho ultrason remonté par le firmware (ffp5cs 15.33)
- Contrat POST `wlAquaDiag` / `wlPotaDiag` = `<etat>,<timeouts>,<rejets>,<mm>` (etat `ok | no_echo |
  out_of_range | disabled`) : distingue à distance « aucun écho » (câble, alimentation, capteur HS) de
  « écho hors plage » (objet / eau / condensation au contact). `App\Domain\EchoDiagnostic` (parse strict,
  valeurs malformées ignorées), bloc suffixe HMAC aligné firmware (`Ffp3HmacPostBody`), contrat `ffp3.json`.
- Stockage : `migrations/2026_11_ffp3_echo_diag.sql` (colonnes `wlAqua*` / `wlPota*`, idempotent) ;
  champs ignorés tant qu'elle n'est pas appliquée (`columnExists`).
- MCP : champs `wl*Status/Timeouts/Rejected/RawMm` au catalogue, colonnes **optionnelles**
  (`McpReadRepository` ne les sélectionne que si elles existent : aucun outil cassé avant migration).
- Alerte « Capteur EauAquarium absent / figé » : ligne « Diagnostic du firmware » avec l'interprétation.

## [6.56.0] - 2026-11-06

### Correctif — FFP3 : plus de coupure pompe sur capteur figé / muet, alerte « capteur absent »
- `CronOrchestrator::checkTideSystem` : décision par `TideCutGuard` (pur, testé) sur la fenêtre
  des 60 dernières mesures (`SensorStatisticsService::lastReadingsWindow` : lignes, valeurs non
  nulles, valeurs distinctes, écart-type). Plus de coupure si le capteur est absent, si la
  couverture < 80 % ou si une seule valeur se répète (capteur figé). Disjoncteur
  `TIDE_MAX_PUMP_CUTS_PER_DAY` (défaut 6 / 24 h glissantes) : au-delà, pompe laissée en marche et
  alerte unique « Coupures « marée » suspendues ». Incident 30/10 : 196 coupures en 37 h.
- `Ffp3DerivedAlertService` : alerte Critique « Capteur EauAquarium absent » (≥ 6 mesures vides
  d'affilée) ou « figé » (même valeur ≥ 12 mesures et ≥ 2 h), Info « rétabli » au retour ; un
  e-mail par transition (`SensorPresenceEvaluator`, réglages `SENSOR_*` du catalogue). Incident
  visible dans les alertes en cours MCP.
- Rapport de santé : orange `capteur_muet` / `capteur_fige` (FFP3 en ligne, analyse 12 h).
- Doc : cadence CRON réelle constatée à 5 min (`docs/deployment/CRON.md`), suivi des correctifs
  dans `docs/DIAGNOSTIC_FFP3_NIVEAU_AQUARIUM_2026-11.md`. Firmware associé : ffp5cs 15.32.

## [6.55.0] - 2026-11-06

### Ajout — MCP : diagnostic capteur à distance (suite incident FFP3 EauAquarium)
- Fichiers MCP (admin, lecture seule) : `src/` et `templates/` rejoignent les racines par
  défaut de `iot_list_files` / `iot_read_file` / `iot_grep_files`, avec les mêmes garde-fous
  (secrets masqués, `.env` réduit aux noms, binaires refusés, plafonds, `realpath` confiné).
- Nouvel outil `iot_sensor_health` (lecture) : par capteur, statut ok / intermittent / absent /
  frozen / no_data, dernière valeur non nulle, début et durée du silence et du figement,
  couverture (défaut 48 h, ≤ 30 j). Capteurs physiques : `FieldCatalog::sensorFields()`.
- `iot_latest` : bloc `missing_fields` quand un capteur physique est vide (dernière valeur
  non nulle sur ≤ 30 j, depuis quand, nombre de mesures) — il disparaissait sans signal.
- Diagnostic de référence : `docs/DIAGNOSTIC_FFP3_NIVEAU_AQUARIUM_2026-11.md`.

## [6.54.5] - 2026-11-05

### Correctif — CSP OAuth : POST authorize bloqué (Claude / Cursor)
- Pages OAuth : `form-action` autorise les hôtes de redirection (Claude, Cursor, ChatGPT,
  Gemini) — Chrome applique aussi cette directive au 302 post-consentement.
- Service worker : ne plus intercepter `/oauth/*`, `/mcp`, `/.well-known/oauth-*` ;
  bump cache `n3-iot-v5.1.9`.
- Formulaire authorize : `action=""` (URL courante).

## [6.54.4] - 2026-11-05

### Correctif — CI merge multi-clients
- PHPStan : repli `$_POST` dans `formParams` sans `isset`/`is_array` redondants.
- `composer update` symfony/filesystem + http-client (avis sécurité du 2026-11-04).

## [6.54.3] - 2026-11-05

### Correctif — Login OAuth MCP (`n3_users`) plus robuste
- `/oauth/authorize` : même parsing de formulaire que `/oauth/token` (`formParams` + repli
  `$_POST`) ; message dédié si le mot de passe n’arrive pas (WAF) ; log compte connu ou non.
- Doc activation / dépannage si `/login` OK mais OAuth refuse.

## [6.54.2] - 2026-11-05

### Correctif — Smoke MCP sous Windows (TLS) + commandes migrations localhost
- `tools/mcp-smoke.php` : CA natif, message curl #60, abandon propre si HTTP 0 (plus d’warnings
  sur les endpoints manquants).
- Doc activation : migrations `-h localhost` ; note smoke / CA Windows.

## [6.54.1] - 2026-11-03

### Ajouté — Tuto d'activation MCP multi-IA + scripts
- `docs/MCP_ACTIVATION.md` : étapes serveur communes puis Claude / Cursor / ChatGPT / Gemini.
- `tools/mcp-activate.ps1` (secrets, bloc `.env`, check via `curl.exe`, cursor, gemini) ;
  `tools/mcp-check-discovery.php` (well-known + 401 `/mcp`, messages HTTP 0/404).
- Liens depuis `docs/MCP.md` et `docs/README.md`.
- Diagnostic : HTTP **404** = `MCP_ENABLED` off ; HTTP **0** en PHP = CA TLS Windows.

## [6.54.0] - 2026-11-03

### Ajouté — Connecteur MCP multi-clients (Cursor, ChatGPT, Gemini Enterprise)
- Redirections OAuth **intégrées** : Cursor web, Cursor legacy `cursor://…`, ChatGPT
  (`connector_platform_oauth_redirect`), Gemini Enterprise (`vertexaisearch…/oauth-redirect`) ;
  loopback Cursor `:8787` déjà couvert.
- Défauts CIMD / Origin élargis (ChatGPT, Cursor) ; métadonnées AS : `client_secret_post` /
  `client_secret_basic` en plus de `none`.
- Client **confidentiel statique** `.env` (`MCP_OAUTH_CONFIDENTIAL_CLIENT_ID` / `_SECRET`) pour
  Gemini Enterprise ; secret exigé au `/oauth/token` (form ou Basic).
- Doc `docs/MCP.md` § 5.1 (Cursor `mcp.json`, ChatGPT, Gemini) ; Gemini grand public hors portée.

## [6.53.0] - 2026-11-03

### Ajouté — Connecteur MCP : mode productivité (admin, `.env`)
- **`iot_set_output`** : pilotage direct (admin) si `MCP_CONTROL_REQUIRE_PLAN=false` ; même
  validation / verrou de ligne / `ControlAuditLogger` que `iot_apply_plan` ; cibles prod via
  `MCP_CONTROL_ALLOWED_TARGETS` + `MCP_CONTROL_ALLOW_PRODUCTION`.
- **Garde-fous biologiques réglables** (`MCP_CONTROL_BIO_SAFEGUARDS`, plage chauffage,
  `MCP_FEED_DAILY_MAX`, `MCP_CONTROL_PUMP_STOP_MAX_MINUTES`) et levables
  (`override_bio_safeguards` + motif + confirmation). Arrêt pompe avec rétablissement auto
  (`mcp_scheduled_restores` + `McpRestoreCommand` chaque minute) ou mode **maintenance**.
- **Confirmation par code** hors Claude (`ConfirmationGate`) : e-mail à 6 chiffres, 10 min,
  usage unique, 3 essais, empreinte des arguments ; `MCP_CONFIRM_SKIP` / `iot_confirm_unlock`.
- **`iot_sql`** : une instruction, transaction, `dry_run`, `max_affected_rows`, timeout ;
  DDL / GRANT / UPDATE sans WHERE / outputs prod → confirmation ; LOAD DATA / OUTFILE /
  SHUTDOWN et colonnes secrètes interdits.
- **`iot_device_action`** (reset, OTA), **`iot_gallery_delete`**, **`iot_accounts`**
  (`MCP_PRIVACY_BYPASS` : noms/e-mails, jamais les secrets).
- Migration `2026_11_mcp_productivite.sql` ; blocs `.env` productivité / protégé dans
  `docs/MCP.md` § 12 ; tests `tests/Mcp/Productivity/*`.

## [6.52.0] - 2026-11-03

### Ajouté — Connecteur MCP : exploitation (mémoire, santé, fichiers)
- **Mémoire persistante** (inspirée des outils `remember` / `recall` / `forget` du connecteur
  Moodle « olution », réimplémentée) : `iot_recall` (recherche par sujet, texte et étiquettes,
  notes « à revérifier » au-delà de `MCP_MEMORY_STALE_DAYS`), `iot_remember` (création, ou mise
  à jour du même sujet avec rafraîchissement de `verified_at`), `iot_forget` (auteur ou
  administrateur). Portées `site` / `user`, taille et nombre bornés, **refus de tout contenu qui
  ressemble à un secret** (`Mcp\Support\SecretScanner` : clés API, Bearer, JWT, jetons GitHub /
  Anthropic, mots de passe, URL avec identifiants, hachés, clés privées). Six notes semées, tirées
  de la documentation (nomenclature ffp3/ffp5cs, `s3` = production, suffixes de tables, GPIO clés,
  journaux et CRON, interprétation d'`EauAquarium` / `diffMaree` / `PontDiv`). Les `instructions`
  d'`initialize` demandent de consulter `iot_recall` en début de tâche et d'enregistrer le stable.
- **Rapport de santé** : `iot_health_report` (version, PHP, latence BDD, taille des tables, CRON et
  retards, appareils de production en ligne / hors ligne avec firmware, erreurs et notifications
  24 h / 7 j, dernière photo par galerie, disque libre, jours avant expiration TLS, connexions MCP
  actives) avec statut `vert` / `orange` / `rouge` selon des règles explicites
  (`Mcp\Health\HealthRules`, documentées) ; `iot_health_history` (N derniers rapports, évolution).
- **Rapport régulier** : `HealthReportCommand` dans `CronOrchestrator` (sous son verrou), quotidien
  à 7 h par défaut (`MCP_HEALTH_REPORT_*`), stockage dans `mcp_health_reports` + purge, e-mail via
  `NotificationService` si orange/rouge (`NotificationService::sendScheduledReport()` pour le mode
  `daily`, qui respecte le mode `none`). L'orchestrateur trace chaque passage dans
  `var/cache/cron_last_run.json`.
- **`GET /health/report.json`** : jeton dédié `MCP_HEALTH_TOKEN` dans l'en-tête `X-Health-Token`
  (comparaison en temps constant), 404 si non configuré, 401 sinon, limiteur 30 / 10 min / IP ;
  indépendant de `MCP_ENABLED`. Workflow `.github/workflows/health-check.yml` (quotidien +
  `workflow_dispatch`) : échoue si `rouge`, succès expliqué sans secrets.
- **Journaux et fichiers en lecture seule** (rôle admin) : `iot_list_files`, `iot_read_file`
  (`offset`/`limit` ou `tail`, plafond `MCP_FILE_MAX_BYTES`), `iot_grep_files` (littéral ou regex
  bornée), `iot_cron_status` (dernier passage de l'orchestrateur et de chaque sous-tâche, retards).
  Racines `MCP_FILE_ROOTS` (défaut : journaux, `var/`, journal d'erreurs PHP, `config/`, `docs/`,
  `migrations/`, `.htaccess`, `run-cron.php`) ; `realpath` avec liens symboliques maintenus dans
  leur racine ; binaires refusés ; `.env` réduit aux noms de variables ; secrets des journaux masqués.
- Migration `migrations/2026_11_mcp_exploitation.sql` (+ `docker/mysql/init/97-mcp-exploitation.sql`).
- `tools/mcp-smoke.php` appelle aussi `iot_health_report`. Doc : `docs/MCP.md` §§ 8-11, dont
  **« Activer en production »** (liste ordonnée et exhaustive).
- Tests : `tests/Mcp/Exploitation/` (mémoire, santé, fichiers, masquage) et
  `tests/Integration/McpExploitationMariaDbIntegrationTest.php` ; `ContainerWiringTest`,
  `RoutesConfigSecurityTest` à jour.

## [6.51.0] - 2026-11-02

### Ajouté
- **Connecteur MCP pour Claude** (`POST /mcp`, désactivé tant que `MCP_ENABLED=false`) —
  serveur MCP Streamable HTTP **sans état**, réponses JSON (pas de SSE), JSON-RPC 2.0
  (requête unique ou lot), protocoles 2025-11-25 / 2025-06-18 / 2025-03-26 / 2024-11-05,
  `GET`/`DELETE /mcp` → 405, notifications → 202, validation `Origin` et `MCP-Protocol-Version`.
  Noyau maison `src/Mcp/` (le SDK `mcp/sdk` 0.9 a été évalué : trop de dépendances pour le
  mutualisé, API encore 0.x). Doc : `docs/MCP.md`.
- **16 outils** : `iot_overview`, `iot_server_health`, `iot_describe`, `iot_latest`, `iot_series`
  (agrégation SQL par bucket, ≤ 500 points, ≤ 180 j), `iot_stats`, `iot_tides`
  (`TideAnalysisService`), `iot_energy`, `iot_pgl_stats`, `iot_outputs_state`, `iot_alerts`,
  `iot_contract_check`, `iot_gallery_list`, `iot_gallery_latest` (photo renvoyée en image JPEG
  ≤ 800 px via GD), et le pilotage `iot_plan_output_change` / `iot_apply_plan`.
- **Serveur d'autorisation OAuth 2.1 embarqué** (`src/OAuth/`) conforme aux exigences des
  connecteurs Claude : métadonnées RFC 9728 (`resource` = `<base>/mcp`) et RFC 8414, 401 +
  `WWW-Authenticate: Bearer resource_metadata=…`, CIMD (client_id URL, fetch ≤ 3 s, cache) et
  DCR RFC 7591, PKCE S256 obligatoire, redirection claude.ai exacte et loopback Claude Code
  port ignoré, code à usage unique (60 s), **rotation des refresh tokens avec révocation de la
  famille en cas de réutilisation**, révocation RFC 7009, jetons opaques **hachés sha256**,
  page de connexion + consentement (`templates/oauth/`), scopes `iot.read` / `iot.control` /
  `offline_access` dérivés du rôle `n3_users` relu à chaque requête.
- **Garde-fous** : `env` validé (défaut `prod`, `MCP_ALLOWED_ENVS`), bascule `TableConfig`
  remise à zéro en `finally`, outils de lecture en transaction `READ ONLY` annulée, connexion
  SQL lecture seule optionnelle (`DB_MCP_USER`/`DB_MCP_PASS`, `Database::getReadOnlyConnection()`),
  aucune donnée personnelle ni secret renvoyé, limitation de débit dédiée, journal `[mcp]`.
- **Pilotage MCP** (désactivé par défaut, operator+, **tables de test uniquement** par défaut) :
  plan → apply avec liste blanche et plages (`ControlPolicy`), arrêt de la pompe aquarium et
  « forcer OFF » interdits, nourrissage plafonné (`MCP_FEED_DAILY_MAX`, compté **par table
  cible**), chauffage 18–28 °C, revérification de l'état sous verrou de ligne à l'application,
  audit `ControlAuditLogger` (identité `mcp:<user>`, succès et échecs). Cibles autorisées par
  couples `famille:env` (`MCP_CONTROL_ALLOWED_TARGETS`) jugés sur la **table réellement écrite**
  (`Mcp\Control\ControlTarget`) ; la production n'est pilotable qu'avec
  `MCP_CONTROL_ALLOW_PRODUCTION=true` (défaut false, garde-fous biologiques maintenus).
  Doc : `docs/MCP_PILOTAGE.md`.

### Sécurité (relecture indépendante de la PR #100, avant fusion)
- **B1 (bloquant)** — un environnement n'est « de test » que pour sa famille : `ffp3` en
  `n3pp_test` / `msp_test` / `energie_test` écrivait dans `ffp3Outputs` (production), `n3pp` /
  `msp1` en `test` / `test3` / `s3test` dans leurs tables de production. Le pilotage refuse
  désormais au plan ET à l'application toute cible dont la table résolue par `TableConfig` est
  de production ; `MCP_CONTROL_ALLOWED_ENVS` est remplacé par `MCP_CONTROL_ALLOWED_TARGETS`.
- **I1** — les jetons MCP sont liés à une empreinte du mot de passe (`credential_epoch`) et
  révoqués sur changement de mot de passe, de rôle, désactivation ou suppression du compte.
- **M1** pages OAuth non encadrables (`frame-ancestors 'none'`, `.htaccess` en `setifempty`) ;
  **M2** documentation : `Authorization: Bearer <ADMIN_TOKEN>` devient opérant sous CGI ;
  **M3** lots JSON-RPC ≤ 20 ; **M4** CIMD `*` : IP publique épinglée, IPv6 privées refusées (classement
  déterministe sans `filter_var` : plages IPv4 explicites, IPv4 mappée `::ffff:` pointée ou
  hexadécimale et NAT64 jugées sur l'IPv4 extraite, seul `2000::/3` admis en IPv6) ;
  **M5** ressource obligatoire sur les jetons ; **M6** 5 échecs / 15 min par compte sur la page
  OAuth ; **M7** `SELECT … FOR UPDATE` entre relecture et écriture du pilotage.
- Contre-vérification : le compteur d'échecs par compte ne se contourne plus par des variantes
  que la collation `utf8mb4_unicode_ci` ramène au même compte (« ádmin », « ADMIN », espace final,
  accent combinant, espace sans chasse, pleine chasse) : clé `id:<id>` du compte résolu + clé du
  nom normalisé (NFKC, sans diacritiques ni caractères de format, minuscules), même message que
  le compte existe ou non. La clé HMAC de `credential_epoch` est dérivée d'un secret serveur
  (`MCP_CREDENTIAL_SECRET`, sinon `API_SIG_SECRET`, sinon repli fixe journalisé) ; tourner ce
  secret révoque les connexions MCP.
- Tests : matrice 3 familles × 8 environnements (aucune table de production modifiée), plafond
  par table, audit succès/échec, intégration MariaDB (refus `ffp3:n3pp_test`, verrou, mot de passe).
- Migration `migrations/2026_11_mcp_oauth.sql` (+ `docker/mysql/init/96-mcp-oauth.sql`) ;
  purge horaire des jetons / codes / plans expirés (`McpOAuthPurgeCommand` dans `CronOrchestrator`).
- `tools/mcp-smoke.php` : smoke OAuth + MCP de bout en bout ; `tests/Support/dev-router.php` :
  routeur `php -S` qui sert `/.well-known/*` par Slim comme le `.htaccess`.

### Modifié
- `.htaccess` : transmission de l'en-tête `Authorization` à PHP-FPM/CGI
  (`E=HTTP_AUTHORIZATION`) et routage de `/.well-known/oauth-*` vers Slim même si un dossier
  `.well-known/` (AutoSSL) existe.
- `ControlAuditLogger::logAction()` accepte une identité explicite (optionnelle).

## [6.50.0] - 2026-11-02

### Corrigé
- **Mise à jour en direct des graphiques** (toutes les pages de suivi) — avec Highcharts 12,
  `series.xData` n'existe plus : `ChartUpdaterGeneric` n'ajoutait plus aucun relevé live aux
  courbes, et la relecture du dernier point (`point.update()` sur la série du navigator)
  déclenchait l'avertissement Highcharts #15. Lecture via `dataTable`, point identique ignoré.
- **Courbes en escalier** — les modules sur batterie (FFP3) renvoient au réveil la valeur
  d'avant la veille (≈ 30 min) : plateau puis saut vertical. Ces points « réchauffés » sont
  omis du tracé, colonne par colonne (`ChartDataService::staleWakeIndexes`, `payload.stale`) ;
  axe des températures (≥ 6 °C) et de l'humidité (≥ 30 %) avec une amplitude minimale.
- **Tendances** — régression sur le temps (et non l'index : relevés en rafales), recalculée
  sur la plage zoomée ; LTTB prend pour référence la 1re colonne qui a des données (le niveau
  aquarium, muet, réduisait le sous-échantillonnage à un tirage quasi uniforme).

### Ajouté
- **Aquaponie — tendances réserve / potager et moyennes mobiles** (aquarium, réserve,
  potager ; fenêtre 30 min), dans la légende comme sur l'ancienne page (≤ 6.45.0) ;
  option catalogue `trend_kind: moving_avg`.
- **Cartes : dernière valeur valide** quand la mesure courante est vide (« Pas de mesure
  récente. Dernière valeur valide : 8,1 cm le 31/10… ») et **« capteur figé ? »** quand
  toutes les mesures de la période sont identiques (option `stuck_check` : aquarium,
  températures, humidités FFP3 / N3PP / MSP1).

## [6.49.0] - 2026-11-02

### Corrigé
- **Aquaponie — marqueurs de marée** — les triangles pleine mer / basse mer ne
  s'affichaient plus (script exécuté avant la création différée des graphiques) ;
  ajoutés désormais via `n3LayoutCharts.onReady()`.
- **Aquaponie — graphique « Paramètres physiques »** — Chauffage / Lumière (0/1)
  tracés sur l'axe des °C (axe forcé à 0) et Humidité / Luminosité sur un axe
  commun (humidité écrasée) : retour à un axe par grandeur + axe d'événements masqué.
- **Option `step` des séries** ignorée par le catalogue : désormais transmise à Highcharts.
- **Couleurs en double** (Pompe aqua = UV) et **libellé « UV »** pour `etatUV`
  (GPIO 15 = Lumière) → « Lumière ».
- **Cadre sans carte** : le graphique occupe toute la largeur (`alt-chart-column-full`).
- Test `DisplayPresetServiceTest::testEditorData…` cassé depuis 6.46.0 (index des presets).
- `EnergieRoutesTest` en échec sans `.env` (CI rouge sur `master` depuis 6.41.0) :
  la clé API de test est de nouveau posée quand aucune clé n'est chargée.

### Amélioré
- **Défaut « Étendu » pour tous les visiteurs** (affichage historique) : la
  préférence « Simple » pour lecteurs / anonymes (6.46.0) est retirée. Un autre
  défaut se choisit dans l'éditeur (« par défaut »).
- **Pastilles** : un preset intégré non personnalisé identique à un autre
  (Visite / Élèves = Simple, Technique = Étendu) n'est plus proposé → 2 pastilles
  tant que rien n'est personnalisé.
- **Choix mémorisé par cookie** `n3_preset_<page>` lu côté serveur (fin du double
  chargement `localStorage` + `location.replace`) ; migration automatique.
- **Aquaponie** — section **« Suivi des paramètres chimiques »** (analyses des
  élèves, 3 graphiques + légende) réintégrée, visible dans tous les presets ;
  couleurs historiques (aquarium orange) ; Réserve décochée par défaut ; pompes,
  chauffage, lumière, nourrissage en **marqueurs « ON »** ; graphique Actionneurs
  en **chronogramme** ; cartes d'état **Marche / Arrêt** ; note « distance capteur
  → surface » restaurée ; intro sans affirmation figée.
- **MSP1** — « Mesures manuelles » gardées dans la vue Simple.
- **Live** — un capteur tracé dans plusieurs graphiques les met tous à jour
  (`sensor_map[].targets`, `onLane` pour les marqueurs).

## [6.48.0] - 2026-11-02

### Corrigé
- **Normalisation galerie v2** (`GalleryNormalizeService`) — la v1 corrompait les photos :
  valeurs non bornées après l'étirement de contraste (hautes lumières et couleurs saturées
  noircies / décalées), nuits éclaircies jusqu'au gris (histogramme calculé avant le décalage
  de luminosité, étirement non plafonné ×15). Désormais : tables de correspondance 3×256
  bornées, auto-levels partiel plafonné (×1,35) calculé après gains, photos de nuit laissées
  intactes, grille d'échantillonnage déterministe. Méta versionnée `foo.jpg.v2.json` : les
  copies v1 ne sont plus servies ni promues et sont recalculées automatiquement.
- **Purge des originaux** — ne « ressuscite » plus les photos mises en corbeille (copies
  orphelines supprimées), ignore les copies périmées, remplacement atomique, EXIF conservé.
- **Corbeille** — mise en corbeille / suppression nettoient `.normalized/` ; une photo dont
  l'original a disparu n'est plus jamais servie (404).
- **Timelapse — export** : conseils calculés sur les images réellement chargées (charge ∝
  images × largeur), preset *Qualité* réellement à 30 fps, panneau de conseils non reconstruit
  à chaque image (zone `aria-live`), rechargement auto quand *Max images* / *1 image sur*
  changent, bouton *Annuler* caché au repos, erreur d'encodeur sans fichier tronqué, capture
  image par image (`requestFrame`), pause en arrière-plan, révocation de l'URL différée, pas
  d'agrandissement au-delà de la source, libellé « MP4 H.264 » seulement si `avc1`.
- **Timelapse — mode « Dernière image »** : bornes relues à chaque minute (ne restait figé sur
  la dernière photo connue au chargement → API 400 silencieuse).
- **API photos** — tri chronologique numérique (changement d'heure), timestamps calculés une
  fois par fichier, répertoires via `GalleryConfig` (même résolution que normalisation/corbeille).

### Ajouté
- **Timelapse — plages rapides 1 j / 1 sem / 2 sem / 1 mois / 6 mois** (chargement immédiat,
  mois calendaires) et bandeau de couverture réelle de la plage ; vitesses affichées en fps
  (2 · 12 · 24 · 30 · 60 · 120).
- **API `/api/gallery/{slug}/photos`** — échantillonnage **uniforme** sur toute la plage
  (première et dernière photo incluses) au lieu de couper la fin ; `meta.effective_step` ;
  URLs versionnées `?v=` (cache `immutable`, jamais de mélange original / copie normalisée).
- **Lissage temporel (deflicker)** de la normalisation sur 5 photos voisines (principe du filtre
  `deflicker` de FFmpeg) ; balance des blancs sur pixels quasi neutres (Huo et al., IEEE TCE 2006).

### Amélioré
- Normalisation : plus récentes d'abord, budget de temps 25 s par batch (CRON et Supervision),
  intervalle par défaut 10 min (au lieu de 1 h), ~6× plus rapide.
- Cache-busting `?v=<version>` de `timelapse.js` / `timelapse-styles.css`.
- Doc : `docs/TIMELAPSE.md`, `docs/deployment/CRON.md`.

## [6.46.0] - 2026-10-30

### Ajouté
- **Presets d'affichage FFP3** — catalogue `Ffp3Catalog`, page
  `aquaponie_data.twig` (shell `monitoring_page`), blocs `tide_panel` /
  `water_balance`, éditeur sur `/aquaponie-control`, API
  `/api/display-presets/ffp3`. `/aquaponie-alt` force le preset `simple`.
- **Presets publics intégrés** — `visite`, `eleves`, `technique` (en plus de
  `simple` / `etendu`) sur toutes les pages catalogue.
- **Éditeur** — glisser-déposer des cartes et séries *dans* chaque cadre
  (ordre persisté dans le layout JSON).

### Amélioré
- **Défaut selon rôle** — lecteurs / anonymes → `simple` ; opérateurs →
  `etendu` (sauf défaut personnalisé en BDD).
- **Payload graphiques** — colonnes LTTB / stats limitées au preset actif.
- Doc : `docs/DISPLAY_PRESETS.md`.

## [6.45.0] - 2026-10-27

### Amélioré
- **Timelapse export option A** — presets *Export fiable* / *Longue période* /
  *Qualité* ; plafond d’encode paramétrable (15/24/30 fps) ; panneau de
  conseils et avertissements (ok/warn/danger) ; confirmation avant export
  lourd. Doc : `docs/TIMELAPSE.md`.

## [6.44.0] - 2026-10-26

### Ajouté
- **Normalisation photos galerie (timelapse)** — `GalleryNormalizeService` :
  copies douces (luminosité, balance des blancs, contraste) dans
  `uploads/{slug}/.normalized/` sans écraser l’original ; serving transparent ;
  batch CRON (`GALLERY_NORMALIZE_*`, plafond par run, anti-retraitement) ;
  actions Supervision (batch manuel + purge originaux). Doc :
  `docs/TIMELAPSE.md`, `docs/deployment/CRON.md`.

## [6.43.0] - 2026-10-26

### Amélioré
- **Timelapse — export vidéo navigateur** — JS extrait dans
  `public/assets/js/timelapse.js` : format réel (MP4/WebM) affiché avant
  export, plafond d’images + sous-échantillonnage + résolution, annulation,
  skip des images manquantes, horloge `performance.now()`, chunks
  MediaRecorder. API `GET /api/gallery/{slug}/photos` renvoie
  `{ photos, meta }` avec `limit`/`step` ; ETag sur
  `/gallery/{slug}/files/{filename}`. Mode démo exposé. Doc :
  `docs/TIMELAPSE.md`.

## [6.42.0] - 2026-10-23

### Ajoute
- **Phase 1 A+D — contrats & catalogue d'appareils** — fichiers
  `contracts/{ffp3,msp1,n3pp,energie,pgl}.json` ; service
  `ContractAlignmentService` + API `GET /admin/api/contract-alignment` ;
  badges de cohérence sur `/supervision`. Table `iotDevices` (migration
  `2026_10_iot_devices.sql`, init Docker `93-iot-devices.sql`) + wizard
  « Ajouter un appareil » et cartes Live dynamiques. Doc :
  `docs/CONTRACTS_AND_DEVICES.md`.

## [6.41.0] - 2026-10-23

### Ajoute
- **Presets d'affichage des pages de suivi (MSP1, N3PP, ENERGIE)** — catalogues
  déclaratifs (`src/Display/`), presets intégrés *Simple* / *Étendu*, table
  `displayPresets`, sélecteur `?preset=` + `localStorage` sur les pages de suivi,
  éditeur sur les pages de contrôle (MSP1/N3PP) et `/energie-control`, API
  `/api/display-presets/{page}` (opérateur+, CSRF). Doc : `docs/DISPLAY_PRESETS.md`.
  Rendu générique via `monitoring_page.twig` + `n3-layout-charts.js` (plus de
  séries Highcharts en dur dans les templates).

## [6.40.1] - 2026-10-04

### Correctif
- **Export CSV de `/meteo` et `/serre` (HTTP 500)** — `MspSensorRepository` et
  `N3ppSensorRepository` n'implémentaient pas `exportCsv()`, appelée par
  `CsvExportService` : le bouton « Exporter CSV » levait une `Error` (méthode
  inexistante) depuis l'import initial. L'export est remonté dans
  `AbstractSensorRepository` (commun MSP1 / N3PP / ENERGIE, doublon ENERGIE supprimé) :
  colonnes `id, sensor, version`, colonnes capteurs, `reading_time` ; tri chronologique ;
  même filtre qualité que les graphiques (N3PP : trames `msp1` et DHT muet 0/0 exclus) ;
  en-tête toujours écrit. Tests de non-régression MSP / N3PP (`SensorCsvExportTest`).

## [6.40.0] - 2026-10-03

### Ajoute
- **Nouvelle famille « énergie » (banc INA226)** — firmware `energie` (ESP32-S3,
  3 × INA226 : panneau solaire, batterie plomb/AGM 12 V bidirectionnelle — courant
  positif = charge, négatif = décharge —, consommation des périphériques), mesure chaque
  seconde, agrégat POST toutes les 10 s. Même schéma que MSP1, en « mesure seule »
  (ni outputs, ni heartbeat, ni alertes) :
  - environnement `energie_test` (`TableConfig`, `EnvironmentMiddleware`, `Env`) et
    `TableConfig::getEnergieDataTable()` → `energieData` (prod) / `energieDataTest` ;
  - ingestion `POST /energie/post-data` et `/energie-test/post-data`
    (`EnergiePostDataController`, auth HMAC `X-Sig-*` / `timestamp`+`signature` avec
    repli `api_key`, secrets partagés ; dépendances HMAC/réglages câblées
    explicitement dans `config/dependencies.php`) — champs numériques optionnels
    (NULL si absents), `InaStatus` en bitmask (présence / saturation / ré-init) ;
  - page publique `/energie` et `/energie-test` (cartes live, polling 15 s, 4
    graphiques Highstock : Puissances, Tensions, Courants, Batterie & énergie ;
    filtre de période et export CSV), API `/energie[-test]/api/realtime/*`
    (en ligne si dernière mesure < 90 s, uptime sur 24 h) ;
  - migration `2026_10_energie_tables.sql` (+ init Docker `92-energie.sql`) et
    lien de menu « Énergie (banc) » → `/energie-test` (seed `navPages` ; liens prod
    et banc pilotables depuis la supervision) ;
  - doc `docs/API_ENERGIE.md` (contrat complet), endpoints et inventaire à jour.
- Partial `_filter_health_row.twig` : libellé d'uptime paramétrable
  (`health_uptime_label`, défaut « Uptime (30j) » inchangé).

## [6.39.1] - 2026-09-01

### Correctif
- **Toggle galerie POST-only** — `/gallery/{slug}/api/outputs/toggle` n'accepte plus
  GET (`CsrfMiddleware` ignore les méthodes sûres) : une page hostile ne peut plus
  muter resetMode / forceWakeUp via une session operator.
- **Marée juste après redémarrage pompe** — le run CRON qui consomme le flag de
  redémarrage saute `checkTideSystem` : l'écart-type encore bas ne recoupe plus
  immédiatement la pompe.
- **FLAT_STATE `off`** — plus d'acquittement one-shot sur `GET /{msp1|n3pp}/api/outputs/state`
  sans livraison des clés plates (reset 110 / arrosage 13 n'étaient plus vus par la flotte).

## [6.39.0] - 2026-08-19

### Ajoute
- **Pression atmosphérique (hPa) pour les familles MSP1 et N3PP** — phase 2 du
  chantier BME280 (firmwares msp v2.74 / n3pp v4.70, détection auto du capteur
  en v2.73/v4.69). Nouveau champ POST `Pression` accepté par `/msp1-post-data`
  et `/n3pp-post-data` (colonne nullable `Pression` sur `msp1Data*` et
  `n3ppData*`, migration `2026_08_add_pression_msp_n3pp.sql` + schéma Docker) :
  le firmware envoie la valeur vide sans BME280 → NULL, aucun impact sur les
  appareils non mis à jour. Affichage : carte « Pression atm. » (masquée tant
  qu'aucune valeur n'existe) et série dédiée avec axe hPa propre sur le
  graphique Températures des pages `/meteo` et `/serre`, temps réel et export
  CSV inclus (colonne ajoutée aux `getSensorColumns()`), doc `API_MSP1_N3PP.md`
  à jour.

### Securite
- `paragonie/sodium_compat` mis a jour v2.5.0 → v2.5.2 (advisory
  PKSA-32g2-byr9-drtw du 2026-08-18 : validation incorrecte de cle publique
  Ed25519, corrige en 2.5.1) — dependance transitive de `web-token/jwt-library`,
  `composer audit` de nouveau vert.

## [6.38.1] - 2026-08-17

### Documentation
- **Contrat `Pluie` (MSP1) documenté à jour du firmware msp v2.72** : la valeur
  postée est désormais bimodale (sortie numérique DO du module projetée sur
  l'échelle historique — 4095 = sec, 100 = mouillé), car GPIO27/ADC2 est
  inutilisable en analogique quand le WiFi est actif et l'ancienne lecture
  renvoyait systématiquement la sentinelle « sonde déconnectée ». Docblock de
  `MspDerivedAlertService` mis à jour ; **aucun changement de logique** —
  seuil `MSP_RAIN_WET_THRESHOLD`, latch et garde sentinelle inchangés (tout
  seuil entre ~200 et 4000 reste valide).

## [6.38.0] - 2026-08-16

### Securite
- `guzzlehttp/guzzle` mis a jour (CVE-2026-69246 high / CVE-2026-69245 medium :
  contournement de verifications basees sur l'hote via host non canonique) —
  `composer audit` de nouveau vert.

### Ajoute
- **Relais auxiliaires AUX1/AUX2 (famille FFP3)** : deux nouvelles sorties commandables
  depuis la page de controle (cartes "Relais AUX 1/2", colonne chauffage-lumiere),
  alignees sur le firmware ffp5cs v15.26 et la carte porteuse 230V 6 canaux.
  - Rangees `ffp3Outputs` GPIO 23/25 auto-creees et reparees a la volee
    (`OutputRepository::ensureAuxRelayRowsExist()`, factorisation du corps commun
    avec les angles servo dans `ensureNamedRowsExist()`).
  - `GET /api/outputs/state` expose les cles numeriques `23`/`25` et les alias
    symboliques `etatAux1`/`etatAux2` (variante S3 du firmware : GPIO physiques 47/48).
  - Tri de la page de controle : relais AUX apres la lumiere.

## [6.37.0] - 2026-07-28

### Hors ligne : un mail à la perte, un mail au retour — fin des notifications récurrentes

Un appareil muet plusieurs jours — **N3PP** au premier chef, mais les trois familles étaient
concernées — déclenchait le **même e-mail à chaque passage horaire du CRON**, et jusqu'à deux
fois pour une seule panne FFP3 (supervision heartbeat *et* supervision du flux de données).
En cause : le seul garde-fou était le cooldown de l'`AlertThrottler` (900 s pour une P1,
soit moins que l'intervalle horaire). Un cooldown borne une *fréquence* ; il ne sait pas
qu'il s'agit du même incident encore ouvert.

La disponibilité est désormais suivie comme un **incident** :

- **`App\Service\Availability\AvailabilityNotifier`** (nouveau) — machine à états
  persistée entre deux runs CRON (`var/cache/availability_state.json`, via le nouveau
  `App\Util\JsonFileStore` dont hérite `DerivedAlertStateStore`) :
  **un e-mail P1 à la bascule en ligne → hors ligne**, **un e-mail P2 « de nouveau en ligne »
  à la bascule inverse** (avec la durée de l'interruption), **rien entre les deux**.
- **`AvailabilityIncident`** conserve les clés historiques (`heartbeat:offline:<famille>`,
  `<famille>:offline`) : continuité du journal `notification_log` et de l'anti-spam, qui
  reste en seconde ligne contre un battement online/offline rapide.
- **Un seul e-mail par panne FFP3** : `DeviceHealthService` passe désormais **avant**
  `SystemHealthService` dans le bucket horaire, et l'incident « appareil silencieux » qu'il
  ouvre fait taire l'alerte « plus de données » du second (même panne, même mail).
- **Aucune alerte perdue** : un envoi qui échoue (SMTP KO, politique muette) ne consomme pas
  la bascule — 3 tentatives puis abandon silencieux, jamais de boucle. Symétriquement, une
  panne dont l'ouverture n'est jamais partie ne déclenche pas d'e-mail de clôture.
- `NotificationService::sendImmediateAlert()` (nouveau) : envoi hors file de synthèse, pour
  que le « de nouveau en ligne » n'atterrisse pas dans un digest horaire.
- Câblage explicite dans `config/dependencies.php` (dépendance optionnelle, donc jamais
  autowirée) + garde-fous dans `ContainerWiringTest` ; tests de non-régression dans
  `tests/Service/Availability/AvailabilityNotifierTest.php`, `DeviceHealthServiceTest`
  et `SystemHealthServiceTest`.

Documentation : `docs/ARCHITECTURE_MAILS_ARBITRAGE.md` (§ 2.3 et § 8).

## [6.36.0] - 2026-07-27

### Observabilité — d'où vient le corps signé par le firmware (`body_source`)

Le correctif 5.1.12 a posé que « sous `x-www-form-urlencoded`, `php://input` est souvent vide
côté mod_php », et toute une machinerie en découle : reconstitution canonique
`Ffp3HmacPostBody`, repli souple de S1, et le constat **F2** côté n3_firmwires.

Cette prémisse a été **déduite d'une série de 401, jamais mesurée** — et elle est en tension
avec la documentation PHP (le vidage n'est prévu que pour `multipart/form-data` ; depuis PHP 5.6
`php://input` est relisible pour `x-www-form-urlencoded`) et avec `slim/psr7` 1.8.0, qui met
explicitement le flux en cache dans un `php://temp` pour qu'il soit relisible
(`ServerRequestFactory::createFromGlobals()`).

Impossible de trancher depuis un poste de développement, et un endpoint de diagnostic aurait
créé une nouvelle surface exposée (cf. 6.35.0). La production répond donc elle-même :

- **`App\Util\SignedBodyResolver`** (nouveau) : résout le corps signé **et** sa provenance —
  `raw_middleware` (capté par `RawPostBodyMiddleware`), `raw_stream` (relu sur le flux),
  `empty` (introuvable). FFP3 ajoute `canonical` quand il reconstruit.
- `body_source` est désormais journalisé sur les quatre chemins de body-signing :
  `HmacAuthTrait`, `AbstractHmacPostDataController`, `PglHmacAuthTrait`,
  `LegacyHeartbeatHandler` — succès **et** rejet.
- Procédure de décision documentée dans `docs/ENDPOINTS_ESP32_SERVEUR.md` et
  `docs/AUDIT_BUGS_2026-07.md` (S1) : `raw_*` → toute la machinerie de reconstitution peut
  être supprimée ; `empty` → la prémisse est confirmée.
- **Robustesse** : côté FFP3, un attribut `RawPostBodyMiddleware` **présent mais vide** partait
  directement en reconstitution canonique sans relire le flux. Le résolveur relit le flux avant
  de conclure au vide.
- **Cohérence** : `LegacyHeartbeatHandler` utilise `ClientIpResolver::resolve()` pour l'IP
  d'audit X-Sig, comme les autres chemins depuis 6.34.0 (au lieu de `$_SERVER['REMOTE_ADDR']`).
- **Tests** : `SignedBodyResolverTest` (attribut prioritaire, repli flux quand l'attribut est
  absent / vide / non-string, `empty` quand rien n'est disponible, valeurs des constantes figées
  car elles partent en journal).

Aucun endpoint créé, aucune donnée nouvelle exposée, aucun changement du contrat HMAC.

## [6.35.0] - 2026-07-27

### Sécurité — les scripts de maintenance étaient exécutables par une requête web (S11)

Constat ouvert par `docs/AUDIT_BUGS_2026-07.md` (**S11**), trouvé en enquêtant sur l'origine
de `php://input` vide (S1).

Le `.htaccess` racine refusait `vendor/ config/ src/ var/ templates/` mais **pas** `tools/`,
`bin/`, `tests/` ni `migrations/`, et le routeur ne prend la main que sur les URL sans fichier
correspondant (`RewriteCond %{REQUEST_FILENAME} !-f`). Avec le DocumentRoot sur la racine du
dépôt — la configuration que ce `.htaccess` met justement en place — un `GET /tools/xxx.php`
était exécuté directement par Apache, hors de Slim : sans authentification, sans CSRF,
sans rate-limit.

Atteignables sans authentification : `cleanup_whitespace.php` (`file_put_contents` sur les
sources), `fix_test_environment.php` et `check_tables_server.php` (`INSERT`/`DELETE`),
`run-phpunit.php` (`unlink`), `diagnostic_esp32.php` (divulgue les 5 premiers caractères de
`API_KEY`), `check_env.php` (config BDD). Quatre scripts n'étaient protégés **que par accident**
(shebang + `declare(strict_types=1)` → erreur fatale à la compilation sous SAPI web).

`run-cron.php` avait bien une garde, mais elle acceptait tout SAPI contenant « cgi » — or
`cgi-fcgi` est celui de **PHP-FPM en contexte web**. Derrière PHP-FPM, `GET /run-cron.php`
déclenchait le `CronOrchestrator` complet (alertes, e-mails, `RestartPumpCommand`) à la demande.

- **`App\Util\CliGuard`** (nouveau) : `isCli()` injectable (SAPI + `$_SERVER`), accepte
  `cli`/`phpdbg`, accepte un SAPI `*cgi*` **uniquement sans marqueur HTTP** (`REQUEST_METHOD`,
  `REQUEST_URI`, `SERVER_PROTOCOL`, `HTTP_HOST`, `REMOTE_ADDR`) — les crontabs `php-cgi`
  continuent de fonctionner, PHP-FPM est fermé — et refuse tout le reste. `assertCli()`
  journalise puis répond `403`.
- **19 scripts** (`tools/`, `bin/`, `run-cron.php`) appellent la garde en tête, via un
  `require_once` en chemin dur placé **avant `vendor/autoload.php`**.
- **`.htaccess`** racine : refus de `tools/ bin/ tests/ migrations/ docker/ docs/ .github/
  .claude/ .cursor`, de `run-cron.php`, des fichiers de configuration racine et des `.md` racine.
- **`tools/.htaccess`**, **`bin/.htaccess`**, **`migrations/.htaccess`** : `Require all denied`,
  indépendants du `.htaccess` racine (remplacé à chaque déploiement).
- **Tests** : `CliGuardTest` (table de décision, 12 combinaisons SAPI × `$_SERVER`) et
  `CliOnlyScriptsTest` (garde-fou structurel : découvre les scripts sur le disque, vérifie que
  la garde précède tout effet de bord, que le chemin du `require_once` résout, que les `.htaccess`
  sont en place et que les points d'entrée web ne sont **pas** gardés).

> ⚠️ Reste côté hébergement : faire pointer le **DocumentRoot sur `public/`** supprimerait la
> classe entière de problèmes. Cf. `docs/deployment/QUE_FAIRE_COTE_SERVEUR.md`.

## [6.34.0] - 2026-07-27

Solde les derniers constats de `docs/AUDIT_BUGS_2026-07.md` (**S8**, **S9**, **S10**).

### Rate-limit firmware : `X-Forwarded-For` n'est plus cru sans condition (S9)

`AbstractPostDataController::enforceFirmwareRateLimit()` et `LegacyHeartbeatHandler`
construisaient leur clé de limitation à partir de `X-Forwarded-For` **pris tel quel**. Cet
en-tête étant fourni par le client, il suffisait de le faire varier pour obtenir un compteur
neuf à chaque requête — la limite était donc inopérante — et de l'usurper pour empoisonner
le compteur d'une IP tierce.

Le durcissement adéquat existait déjà, correct et couvert par des tests, dans
`RateLimitMiddleware::clientIp()` (limiteur de login) : l'en-tête n'est cru que si
`REMOTE_ADDR` appartient à `TRUSTED_PROXIES`. Plutôt que d'en écrire une troisième variante,
cette logique est **extraite** dans `App\Util\ClientIpResolver`, dont les trois appelants
dépendent désormais. Les limiteurs firmware héritent au passage du support **IPv6**
(`inet_pton`, CIDR v4/v6) que la copie naïve n'avait pas. `TRUSTED_PROXIES` vide (défaut)
= aucun proxy de confiance, `X-Forwarded-For` totalement ignoré.

**Constat supplémentaire, mis au jour par les tests de l'extraction** : un masque CIDR
malformé était traité comme `/0`, c'est-à-dire **« faire confiance à tout le monde »**.
`(int) 'abc'` valant `0`, une simple coquille dans `TRUSTED_PROXIES` (`10.0.0.0/abc`, ou même
`10.0.0.0/` avec un masque vide) rouvrait exactement le contournement que cette liste ferme —
un fail-open sur un contrôle de sécurité, silencieux. Le masque doit désormais être
strictement numérique ; un `/0` écrit explicitement reste honoré (choix assumé de
l'exploitant). Le limiteur de login bénéficie du correctif par la même occasion.

### `updated` compte enfin les paramètres réellement persistés (S8)

`OutputRepository::updateMultipleParameters()` incrémentait son compteur sur le retour de
`PDOStatement::execute()`, qui vaut `true` dès que la requête part sans erreur — **y compris
quand elle ne touche aucune ligne** (GPIO absent de la table). L'API annonçait donc des
paramètres « enregistrés » qui ne l'étaient pas. Le compteur s'appuie désormais sur
`rowCount()`. `NOW()` devient `CURRENT_TIMESTAMP` (synonyme exact en MySQL, mais portable
SQLite) : la méthode est enfin couvrable par un test unitaire, là où `NOW()` la réservait à
la suite d'intégration MySQL.

### Robustesse (S10)

- **`RealtimeHealthTrait::sensorUptimePercentage()`** : un intervalle nul levait
  `DivisionByZeroError` (fatale en PHP 8) ; retourne 0 %, comme le garde-fou déjà présent
  dans `uptimePercentage()`.
- **`RealtimeHealthTrait::moduleUptimeSecondsFromDate()`** : `strtotime()` renvoyant `false`
  était additionné comme `0`, affichant une durée de fonctionnement d'environ 56 ans ; une
  date illisible retourne désormais `null`.
- **`ReadingTimeParser`** : le fuseau de stockage était codé en dur à `Europe/Paris` alors que
  `DisplayTime` et `Database::currentUtcOffset()` lisent `APP_TIMEZONE` — changer ce réglage
  aurait décalé silencieusement les horodatages Highcharts. Le fuseau est lu depuis
  `APP_TIMEZONE` (mémoïsé par nom, repli sur le défaut historique si invalide).
- **`AuthService::isAuthenticated()`** : le délai d'expiration n'était appliqué que si
  `auth_time` existait — une session dépourvue de la clé ne périmait **jamais**. Son absence
  est désormais traitée comme une expiration (fail-closed, cohérent avec le repli de rôle de
  la 6.32.0).
- **`SensorReadRepository::getLastReadings()`** : `ORDER BY reading_time DESC` seul rendait la
  « dernière lecture » arbitraire entre deux lignes de la même seconde — or les alertes
  dérivées et la page de contrôle en dépendent. Départage par `id DESC`.

## [6.33.0] - 2026-07-27

### `EXIT_FLOOD` est une transition, pas un état — fin du log toutes les minutes

Constat **S6** de `docs/AUDIT_BUGS_2026-07.md`. `FloodStateMachine::evaluate()` renvoyait
`DECISION_EXIT_FLOOD` dès que le niveau était stable au-dessus du seuil de ré-armement —
**sans vérifier que l'on était effectivement en trop-plein**, et sans réarmer
`aboveResetSinceTs`. Or c'est exactement la situation **nominale** : aquarium jamais en
trop-plein, distance capteur→surface au-dessus de `limFlood + hystérésis`. La condition
était donc vraie en permanence et, le CRON tournant **toutes les minutes**,
`Ffp3DerivedAlertService::checkFlood()` journalisait « Sortie de l'état trop-plein »
≈ 1 440 fois par jour. Aucun mail n'était envoyé, mais le signal était trompeur en
exploitation et noyait les logs.

Deux gardes : la décision n'est renvoyée que si `inFlood` était vrai, et
`aboveResetSinceTs` est remis à zéro après la sortie (la sortie n'est donc émise
qu'une fois). La machine firmware jumelle `ffp5cs/include/automatism/flood_alert.h` reçoit
le même correctif (firmware 15.24) pour conserver la parité annoncée — sans effet
observable de son côté, `_highAquaSent` (seul effet de `ExitedFlood` chez l'appelant)
n'étant jamais lu.

### Hystérésis inversée pour `DIRECTION_HIGH` sans seuil explicite (latent)

Constat **S7**. `AbstractVitalsDerivedAlertService::evaluateLatchedLowValue()` implémente la
variante seuil HAUT en niant valeur et seuils avant de réutiliser `LowValueAlertEvaluator`.
Avec `$clearThreshold = null`, l'évaluateur appliquait sa formule par défaut (`t + t/20`)
aux valeurs **déjà niées**, soit `-1,05 × seuil` : le ré-armement se produisait à
`value < 1,05 × seuil`, c'est-à-dire **au-dessus** du seuil de déclenchement
(`value > seuil`) au lieu d'en dessous. Toute valeur dans `]seuil ; 1,05 × seuil[`
déclenchait puis ré-armait à chaque évaluation — alerte en battement.

**Latent** : les deux seuls appels `DIRECTION_HIGH` (`MspDerivedAlertService::checkHeat()`)
passent un seuil explicite (`seuil - 2 °C`). Le piège n'attendait qu'un appelant omettant le
paramètre — ce que la signature autorise. Le défaut est désormais calculé **avant** la
négation (`seuil - 5 %`). Nouveau `LatchedThresholdDirectionTest` couvrant les deux sens,
avec et sans seuil explicite.

## [6.32.0] - 2026-07-27

### Défense en profondeur — deux fail-open sur des contrôles d'accès

Suite de l'audit `docs/AUDIT_BUGS_2026-07.md` (constats **S4** et **S5**). Aucun des deux
n'est exploitable en l'état, mais tous deux ouvrent dans le mauvais sens.

**S5 — rôle manquant en session → `ROLE_ADMIN`.** `AuthService::getCurrentRole()` repliait
sur le rôle le plus ÉLEVÉ quand `$_SESSION['auth_role']` était absent : une session
authentifiée dépourvue de cette clé (session antérieure à l'introduction du champ survivant
à un déploiement, store de sessions partiellement désérialisé) obtenait silencieusement les
droits d'administration. Le repli est désormais `User::ROLE_READER`, cohérent avec
`hasMinimumRole()` qui applique déjà `?? 99` (fail-closed) au rôle requis. `login()` pose
toujours la clé : seules les sessions anormales sont concernées.

**S4 — exemption CSRF accordée à un canal ambiant.** `CsrfMiddleware` exemptait de jeton CSRF
toute requête acceptée par `AuthService::isAuthenticatedByToken()` — qui teste **en premier**
le cookie `admin_token`, ambiant par nature (posé 30 jours par `setAdminTokenCookie()`, réémis
seul par le navigateur). L'exemption contredisait donc sa propre justification (« un secret
non-ambiant n'est pas falsifiable en cross-site »). `SameSite=Lax` limitait la portée pratique
— un POST cross-site ne transporte pas le cookie — mais ne couvre ni un sous-domaine same-site
compromis, ni un assouplissement futur de l'attribut.

L'exemption ne retient plus que les deux canaux réellement non-ambiants, via le nouveau
`CsrfMiddleware::hasExplicitToken()` : en-tête (`Authorization: Bearer` / `X-Admin-Token`,
déjà exposé par `AuthService::hasValidHeaderToken()`) ou paramètre d'URL `?token=`. Une
écriture portée par le seul cookie exige désormais un `X-CSRF-Token` / `_csrf_token`, comme
n'importe quelle écriture de session. ⚠️ M4 inchangé : le token en query string reste accepté
tant que le front le propage par l'URL.

Tests : repli de rôle (faible + rôle explicite préservé) ; exemption par en-tête admin,
non-exemption par cookie ambiant, et cookie ambiant + jeton CSRF valide → passe.

## [6.31.0] - 2026-07-27

### HMAC `X-Sig-*` : repli au lieu du 401 quand le corps signé est indisponible (N3PP / MSP1 / PGL)

Suite de l'audit `docs/AUDIT_BUGS_2026-07.md` (constat **S1**). Le correctif **5.1.12**
(`php://input` vide sous mod_php + `x-www-form-urlencoded`, corps signé reconstitué via
`Ffp3HmacPostBody`) n'avait été appliqué **qu'à FFP3**. Les trois autres chemins de
body-signing lisaient le corps brut seul et **rejetaient en 401 sans repli `api_key`** :

- `AbstractHmacPostDataController` → `POST /post-data` N3PP / MSP1 ;
- `LegacyHeartbeatHandler` → `POST /*-heartbeat` N3PP / MSP1 ;
- `PglHmacAuthTrait` → `POST /pgl/post-data`, `POST /pgl/heartbeat`.

Or `n3DataPost()` (dépôt n3_firmwires, `shared/n3_data`) pose les en-têtes `X-Sig-*` **dès que
`API_SIG_SECRET` est non vide**, ce que `docs/API_MSP1_N3PP.md` recommande d'activer en
production : suivre cette recommandation coupait toute l'ingestion N3PP/MSP1/PGL.

**Correctif** — une signature `X-Sig-*` présente mais non vérifiable ne rejette plus à elle
seule (même politique additive que `DeviceSignatureValidator` pour la galerie) : la requête
poursuit sur le contrat legacy `timestamp`+`signature` — qui ne dépend PAS du corps et que
`n3DataPost` place justement dans le body — puis sur `api_key`. `HMAC_STRICT_MODE=true`
restaure le rejet 401.

- `authenticatedByHmac` **reste false** en cas de repli : la clé API demeure exigée. La seule
  présence d'un en-tête `X-Sig-*` ne vaut jamais authentification (garde-fou couvert par test).
- L'audit HMAC continue de tracer chaque cas, avec le motif `signature_invalid_soft_fallback`
  pour distinguer un repli d'un rejet.
- FFP3 est **inchangé** (mode strict conservé) : il dispose de la reconstitution canonique.

### Sécurité marée : l'arrêt de pompe du CRON n'était plus annulé par le POST firmware suivant

Constat **S2** du même audit. `PumpService::setState()` écrivait `state` sans `requestTime` ni
`lastModifiedBy`, alors que la clause anti-écrasement d'`OutputRepository` repose exactement sur
ces deux colonnes. Après l'arrêt de pompe déclenché par `CronOrchestrator::checkTideSystem()`, la
ligne portait toujours `lastModifiedBy = 'esp32'` et un `requestTime` ancien : le premier POST
firmware remettait GPIO 16 à l'état renvoyé par l'ESP32 — la sécurité était annulée avant même
que l'appareil ait relu `/api/outputs/state` (poll 6 s côté ffp5cs).

- `PumpService` écrit désormais `requestTime` et `lastModifiedBy = 'cron'` (`PumpService::MODIFIED_BY`).
- `OutputRepository::SERVER_OWNED_SOURCES` (`web`, `cron`) remplace le littéral `'web'` dans la
  clause de priorité : toute source serveur y est protégée pendant sa fenêtre. Sémantique
  inchangée pour `lastModifiedBy IS NULL` (la clause `requestTime IS NULL` reste le garde-fou).

### Détection de colonnes portable (`PRAGMA` SQLite exécuté sur MySQL)

Constat **S3**. `PumpService` interrogeait `PRAGMA table_info`, syntaxe propre à SQLite : en MySQL
la requête levait une `PDOException` silencieusement avalée. Conséquences en production : la garde
« v11.38 » (ne pas toucher aux lignes sans `name`) n'était **jamais** appliquée, et une requête
invalide partait au serveur à chaque écriture de pompe. Détection désormais branchée sur
`PDO::ATTR_DRIVER_NAME` (même approche qu'`OutputCacheService`), mémoïsée **par table** — l'ancien
cache d'instance ignorait le nom de table et aurait réutilisé le verdict d'un autre environnement.

## [6.30.0] - 2026-07-27

### GPIO 18 (pompe réserve) : convention unifiée `1 = ON` — le seed faisait démarrer un remplissage

`PumpService` suivait une logique relais **actif-bas** sur la pompe réserve (`stopPompeTank()`
écrivait `1`, `runPompeTank()` écrivait `0`), inverse du contrat réellement servi au firmware :
`GET /api/outputs/state` transmet la valeur brute et `gpio_parser.cpp` lit `1 = ON` (déclenchement
sur front montant). Un « arrêt » commandait donc un **démarrage** de remplissage. Les deux méthodes
n'avaient plus d'appelant depuis la 6.27.0, mais le piège restait posé.

Deux traces du même héritage étaient, elles, bien actives :

- `OutputCacheService::DEFAULT_STATE` renvoyait `18 => 1` quand la ligne manque en BDD ;
- `migrations/INIT_GPIO_BASE_ROWS.sql` créait la ligne GPIO 18 avec `state = 1`.

Dans les deux cas, une installation neuve servait `18: 1` au premier poll de l'ESP32 — front montant
depuis l'état de boot, donc **remplissage manuel déclenché** sans que personne ne l'ait demandé.

Tout est désormais aligné sur `1 = ON` / `0 = OFF` : `PumpService`, la valeur par défaut et le seed.
Les installations existantes ne sont pas touchées (`ON DUPLICATE KEY UPDATE` ne réécrit pas `state`)
et le POST firmware resynchronise l'état réel toutes les 30 s.

### Replis hors container : mêmes réglages BDD que via le DI

Audit statique des instanciations manuelles (`new App\...`) hors container, à la recherche du même
défaut que la 6.28.0 : 6 sites trouvés, tous des replis `?? new X(...)` dans les constructeurs du
CRON, atteints uniquement en construction directe (tests, script ad hoc) — jamais en production, où
la fabrique DI injecte tout. Les replis de `CronOrchestrator` reçoivent maintenant
`$operationalSettings` (`LogService`, `SensorDataService`, `SensorReadRepository`) et un
`NotificationPolicyResolver` construit sur le `$pdo` déjà disponible, au lieu de retomber sur `.env`
et d'ouvrir une seconde connexion via `Database::getConnection()`.

Les trois sites restants sont intentionnels : les paramètres non passés à `NotificationService` ont
des défauts identiques à ceux de la fabrique DI, `RestartPumpCommand` n'a pas de service de réglages
dans sa portée (le DI lui injecte un `LogService` déjà configuré), et les collaborateurs du
`CronOrchestrator` non listés dans la fabrique sont dérivés en interne du `$pdo` (vérifiés non-null
par `ContainerWiringTest`).

## [6.29.0] - 2026-07-26

### Contrôle d'accès — filtrage par rôle inopérant et authentification BDD inactive

Second volet du défaut de câblage traité en 6.28.0 (PHP-DI n'autowire pas les paramètres de
constructeur optionnels). Ici les dépendances manquantes ne dégradaient pas de la configuration
mais le contrôle d'accès :

- **Filtrage par rôle inopérant** : sans `RoleAccessService`, `AuthGuardMiddleware::hasRoleAccess()`
  retournait `true` pour **tout chemin**. Les `role_requirements` de `config/routes_config.php`
  (`/supervision`, `/admin/*` réservés aux administrateurs, reste en opérateur) n'étaient pas
  appliqués : tout utilisateur authentifié atteignait n'importe quelle page protégée.
- **Authentification BDD inactive** : sans `UserRepository`, `AuthService::authenticateFromDatabase()`
  retournait toujours `null`. Les comptes de la table `n3_users` ne pouvaient pas se connecter —
  seul le couple `ADMIN_USERNAME` / `ADMIN_PASSWORD_HASH` du `.env` fonctionnait — et `last_login`
  n'était jamais mis à jour.
- **Pages d'erreur / 403** : sans `TemplateRenderer`, `ErrorHandlerMiddleware`, `CacheController` et
  la réponse 403 d'`AuthGuardMiddleware` renvoyaient une sortie brute au lieu du template.

Ces trois comportements étaient couverts par des tests unitaires (`AuthGuardMiddlewareTest`,
`RoleAccessServiceTest`, `AuthServiceTest`) qui construisent les objets à la main avec leurs
dépendances : le défaut ne vivait que dans le câblage du container, invisible pour eux.

**Pas de risque de verrouillage** : le contrôle de rôle n'est atteint qu'après authentification, et
l'authentification `.env` attribue `ROLE_ADMIN` (`getCurrentRole()` retombe également sur
`ROLE_ADMIN` si la session ne porte pas de rôle). Les sessions existantes ne sont pas affectées ;
le filtrage prend effet pour les comptes BDD `reader` / `operator`, désormais utilisables.

`FirmwareStateCompat` reçoit aussi son service de réglages en tant qu'entrée du container (les
contrôleurs l'instancient eux-mêmes, mais un futur autowiring hériterait sinon d'un service muet).
Les six nouveaux câblages sont couverts par
`ContainerWiringTest::testOptionalDependencyIsActuallyInjected` (30 cas au total).

## [6.28.0] - 2026-07-26

### Câblage DI — les réglages pilotés en BDD étaient ignorés (repli silencieux sur `.env`)

**PHP-DI n'autowire jamais un paramètre de constructeur optionnel** (`ReflectionBasedAutowiring` :
« Skip optional parameters » ; le `ResolverChain` place `DefaultValueResolver` avant
`TypeHintContainerResolver`). Or c'est la signature de tous les résolveurs « BDD prioritaire,
repli `.env` » du projet : sans entrée DI explicite, la dépendance restait `null` **sans aucune
erreur au build**, et le code retombait silencieusement sur `.env`.

**CRON (`run-cron.php`)** — la fabrique DI injectant les 9 services qui pilotent `$needsDatabase`,
`$pdo` valait `null` et l'orchestrateur laissait vides *tous* ses collaborateurs conditionnels :

- seuil « Aquarium bas » (GPIO 102) et seuil marées (GPIO 129) : valeur BDD ignorée, `.env` / défauts ;
- seuil hors-ligne FFP3 : figé au forfait 3600 s, le seuil dérivé du temps de veille était ignoré ;
- **les trois services d'alertes dérivées ne s'exécutaient jamais** (`runDerivedAlerts()` passait sur
  `null`) : trop-plein FFP3, chauffage ON/OFF, remplissage démarré/terminé, firmware mis à jour,
  sol sec / batterie / arrosage N3PP, batterie / redémarrage / météo MSP1. Combiné au silence du
  firmware quand `serverCoversSharedAlerts()` est vrai, le trop-plein n'était alerté par personne.

`CronOrchestrator` accepte désormais un `?PDO $pdo` et la fabrique lui passe la connexion du
container (SQLite en test) : la logique de construction reste à un seul endroit.

**Réglages opérationnels (`serverSettings` via `OperationalSettingsService`)** — désormais câblés
sur `SystemHealthService` (+ seuil réserve basse GPIO 130), `SensorReadRepository`,
`GallerySyncRepository`, `SensorDataService`, `HmacAuditLogger`, `Ffp3\HeartbeatController`,
`GalleryUploadController`, `Msp/N3ppOutputController`, `Msp/N3ppRealtimeApiController` (manette
`FIRMWARE_FLAT_STATE_MODE` de la 6.26.0, jusqu'ici sans effet depuis la supervision) et
`OtaFileController` (`OTA_REQUIRE_AUTH`).

**Heartbeat n3pp/msp** — `HmacAuditLogger` et `HmacPolicyService` étaient `null` : aucun audit HMAC
n'était enregistré et le **mode strict piloté en BDD était ignoré** (repli sur `.env`), alors que
le heartbeat FFP3 l'appliquait. Les deux sont câblés.

**Garde-fou** : `ContainerWiringTest::testOptionalDependencyIsActuallyInjected` vérifie que ces 24
dépendances optionnelles sont réellement injectées après build (chaîne de propriétés comprise, pour
les dépendances ré-empaquetées), et échoue si un câblage disparaît.

Volet contrôle d'accès du même défaut (`AuthGuardMiddleware`, `AuthService`,
`ErrorHandlerMiddleware`, `CacheController`) : traité en 6.29.0.

## [6.27.0] - 2026-07-26

### Aquarium bas (GPIO 102) : alerte seule — le CRON ne pilote plus la pompe réserve

`CronOrchestrator::checkLowWaterLevel()` n'appelle plus `PumpService::stopPompeTank()`. Le seuil
GPIO 102 (« Aquarium bas », page contrôle) est celui sur lequel le **firmware** ffp5cs *démarre*
le remplissage (`RefillStart::evaluate` : `EauAquarium > seuil` = distance capteur→surface élevée
= niveau bas). Le serveur constate et notifie ; le pilotage de la pompe réserve reste à l'ESP32.

Deux défauts corrigés :

- **Intention inversée** : sur la même condition, le serveur coupait la pompe pendant que le
  firmware la démarrait. La protection « panne sèche » relève du seuil réserve (GPIO 103, verrou
  `RESERVOIR_LOW` du firmware), pas du seuil aquarium.
- **L'arrêt commandait en réalité un démarrage** : `stopPompeTank()` suit la convention legacy
  relais actif-bas (`state = 1`) alors que `GET /api/outputs/state` sert la valeur brute et que le
  firmware lit `1 = ON` (front montant dans `gpio_parser.cpp`). Avec un GET toutes les 6 s et un
  POST toutes les 30 s qui resynchronise le GPIO 18, un remplissage **manuel** était relancé à
  chaque minute tant que le niveau restait bas — et le chemin manuel court-circuite le compteur
  d'essais qui verrouille une pompe inefficace (`RefillEfficiency`, 5 tentatives).

Le mail (P1, clé `ffp3:water-low`, cooldown 15 min) est conservé, avec un texte aligné sur le
firmware : niveau sous la consigne de remplissage, remplissage déclenché par l'ESP32, aucune
action serveur, quoi vérifier si l'alerte persiste.

⚠️ `PumpService::stopPompeTank()` / `runPompeTank()` n'ont plus d'appelant applicatif ; ne pas les
réintroduire sur le GPIO 18 sans convertir d'abord la convention (`stopPompeTank()` → `0`).

## [6.26.0] - 2026-07-26

### Compatibilité flotte déployée — rollback des clés plates n3pp/msp (n3pp 4.57 muet)

⚠️ **Rollback du changement de comportement introduit en 6.25.0**, la flotte ne pouvant pas
être reflashée avant plusieurs semaines. Nouveau réglage opérationnel
`FIRMWARE_FLAT_STATE_MODE` (`off` **par défaut** / `safe` / `full`, groupe Maintenance).

Depuis la 6.25.0, `GET /{module}/api/outputs/state` fusionnait les clés plates à la racine
pour un firmware authentifié : la flotte n3pp/msp adoptait d'un coup la configuration
stockée en BDD, jamais confrontée au terrain. Deux effets de bord peuvent rendre un module
définitivement muet, sans récupération possible par OTA :

- **Boucle de rétroaction sur l'état pompe (n3pp, GPIO 12)** : le serveur recopie la mesure
  `etatPompe` de chaque POST dans la ligne de *commande* GPIO 12
  (`N3ppPostDataController::insertData`) ; le firmware relit cette clé plate et exécute
  `digitalWrite(POMPE, 1)` à chaque réveil, avant sa logique d'arrosage, puis re-poste
  `etatPompe=1`. La boucle s'auto-entretient → pompe alimentée en continu, batterie vidée,
  module qui cesse d'émettre avec les apparences d'une panne d'alimentation.
- **Config appliquée sans garde-fou** : `SeuilPontDiv` (GPIO 103) est lu *sans bornage* par
  le firmware et le champ de l'interface n'a pas de maximum ; une valeur haute, combinée à
  `veilleInfinie` (GPIO 112, défaut 1), envoie le module en veille GPIO-only (aucun réveil
  timer). Idem `FreqWakeUp` (107) à 86400 s, `resetMode` (110) latché, servos msp (104/105).

- `off` (défaut) : aucune clé plate fusionnée → contrat strictement identique à celui
  d'avant la 6.25.0 (l'acquittement one-shot reste effectué, comme avant).
- `safe` : clés fusionnées mais **nettoyées** — GPIO d'état miroir retirés (n3pp 12) et
  valeurs de config hors plage omises (le firmware conserve alors sa valeur locale et
  journalise `[SERVER][GET][WARN] Cle … absente`). Bornes : 102/103 ∈ 0–4095, 107 ∈ 1–86400,
  106/110/111/112 ∈ 0–1, 104/105 selon le module.
- `full` : comportement 6.25.0 tel quel.

Le nettoyage `safe` s'applique aussi à `GET /{module}/api/firmware/outputs/state`, qui reste
toujours servie. Nouveau service `App\Service\FirmwareStateCompat` + tests
(`FirmwareStateCompatTest`, `RealtimeOutputsStateFirmwareFlatTest` étendu).
Checklist de bascule et requêtes de vérification : **`docs/COMPAT_FLOTTE_DEPLOYEE.md`**.

### Corrections — fausse alerte « appareil silencieux » alors que les données arrivent

`DeviceHealthService` surveille la table *heartbeat*, mais depuis la 6.19 avec un seuil
dérivé de la veille (`FreqWakeUp × 2 + 60`, ≈ 21 min en journée) au lieu du forfait
historique de 3600 s. Or heartbeat et POST de mesures sont deux flux indépendants : côté
ffp5cs le heartbeat part au plus une fois par cycle de réveil, en *fire and forget* (aucune
file de reprise, horodatage avancé même en cas d'échec, envoi déclenché pendant la fenêtre
de reconnexion WiFi), là où les mesures partent toutes les 30 s en éveil avec file de
reprise et rejeu SD. **Un seul heartbeat perdu suffisait donc à déclarer « silencieux » un
module dont les données arrivaient parfaitement** (la 6.25.1 n'avait traité que la nuit).

- **Contre-preuve données** : aucune alerte tant que la dernière *mesure* de la famille est
  fraîche (même seuil). Lecture en erreur → ignorée (fail-safe : ne masque jamais une panne).
- **Plancher** : `HEARTBEAT_OFFLINE_THRESHOLD_SECONDS` (défaut 3600 s) redevient effectif —
  le seuil dérivé de la veille ne peut plus que l'**allonger** (facteur nuit FFP3), jamais le
  raccourcir. Le réglage « Délai appareil silencieux » de la supervision, jusqu'ici sans
  effet dès que le résolveur était câblé, repilote donc à nouveau la tolérance.

## [6.25.1] - 2026-07-19

### Corrections — faux positifs « hors ligne » la nuit (FFP3 / ffp5cs)

Suppression des fausses alertes de mise hors ligne reçues la nuit et au petit matin, dues à
deux défauts du calcul de seuil dérivé (`src/Service/OfflineThresholdResolver.php`).

- **Grâce matinale** : à la fin de la fenêtre de nuit (`end`, ex. 6h), le dernier sommeil nuit
  (veille × multiplicateur) débordait encore, mais le serveur repassait immédiatement au seuil
  jour (court) — d'où une fausse alerte « hors ligne » le temps que l'ESP32 finisse ce cycle
  (mail typique vers 6h50). Le régime « nuit » (seuil long) est désormais prolongé d'une durée
  d'un cycle nuit après `end`.
- **Tolérance nuit élargie** : la cadence nuit est longue (veille × multiplicateur) et le WiFi
  plus capricieux ; `TOLERANCE_CYCLES = 2` ne laissait quasi aucune marge (un seul report
  manqué suffisait à alerter). On tolère désormais un cycle manqué de plus la nuit
  (`NIGHT_EXTRA_CYCLES = 1`), sans ralentir la détection en journée.

Exemple `FreqWakeUp = 1800 s` : seuil nuit 3660 s → 16260 s (4 h 31) ; le créneau 6h reste en
régime nuit tant que la grâce court. Aucun changement pour N3PP / MSP1 (pas de facteur nuit).

## [6.25.0] - 2026-07-19

### Config distante firmware (audit C1/C2) — n3pp/msp : la config s'applique à nouveau

⚠️ **Changement de comportement de la flotte** (serveur seul, sans re-flash) : les firmwares n3pp/msp interrogent `/api/outputs/state` (format nested) mais **lisent des clés plates** `myObject["110"]`… → la config serveur (email, notif, `SeuilSec`, `FreqWakeUp`, servo, `VeilleInfinie`, `resetMode`…) **n'était jamais appliquée** (C1), et les commandes one-shot (reset 110, bouffe 108/109) étaient **acquittées côté serveur sans jamais être vues** par le device (C2).

- **Fix** : `AbstractRealtimeApiController::getOutputsState` fusionne désormais l'état **plat** `{gpio: state}` à la racine de la réponse **uniquement pour une requête firmware authentifiée** (`X-Api-Key`). Le polling UI (sans clé) garde la réponse nested inchangée et ne déclenche pas d'ack. Aucun appel supplémentaire : `acknowledgeFirmwareOneShots()` calculait déjà cet état plat (pour l'ack) et le jetait — il le retourne maintenant.
- Fichiers : `src/Controller/AbstractRealtimeApiController.php`, `src/Service/Realtime/AbstractSensorRealtimeDataProvider.php`. Tests : `tests/Controller/RealtimeOutputsStateFirmwareFlatTest.php`.

> 📌 **Impact au déploiement** : à la première requête après mise en prod, les devices n3pp/msp adopteront la config **actuellement stockée** en base (vérifier les valeurs, notamment `resetMode`, avant déploiement). Les 906 tests unitaires passent.

## [6.24.0] - 2026-07-19

### OTA — rollback serveur + durcissement (audit contrat firmware↔serveur, phase 1)

Phase 1 **non bloquante** de l'audit bout-en-bout du contrat firmware↔serveur (voir `docs/AUDIT_CONTRAT_FIRMWARE_SERVEUR_2026-07.md`). Aucune activation d'enforcement de signature ni de retrait du chemin legacy (flotte non re-flashable).

#### Ajouts
- **Système de rollback OTA serveur** (`src/Service/OtaRollbackService.php`, CLI `bin/ota-rollback.php`) : capture (snapshot), liste et **restauration atomique** d'une version OTA servie, avec auto-sauvegarde de l'état courant avant écrasement. Prérequis de récupération avant tout futur enforcement de signature. Doc : `docs/OTA_ROLLBACK.md`. Cibles : n3pp, n3pp-test, msp, msp-test, cam (ffp5cs : rollback Git documenté).

#### Sécurité
- **OTA handler — défense en profondeur (L4)** : au-delà du blocage `..`, vérification `realpath()` que le fichier résolu reste sous la base `ota/` (neutralise un lien symbolique pointant hors base). `src/Controller/Ffp3/OtaFileController.php`.

#### Documentation
- Rapport d'audit complet + **séquence de déploiement sûre** de l'enforcement de signature OTA (`docs/AUDIT_CONTRAT_FIRMWARE_SERVEUR_2026-07.md`) : points OTA (signature P‑521, TLS), HMAC anti-rejeu (legacy epoch-only), config distante (C1/C2 nested vs plat), contrat de champs, versions.
## [6.23.0] - 2026-07-15

### Audit général — sécurité, bugs, performance, code mort, UI/UX

Lot de remédiation issu d'un audit transversal du dépôt. Aucun changement de rupture (l'auth par `?token=` reste fonctionnelle).

#### Sécurité
- **Rate-limiting anti-usurpation** : `X-Forwarded-For` n'est plus fait confiance que si `REMOTE_ADDR` est un proxy déclaré (`TRUSTED_PROXIES`, CSV IP/CIDR, vide par défaut) ; sinon `REMOTE_ADDR`. `src/Middleware/RateLimitMiddleware.php`, `.env.example`.
- **RBAC** : les écritures de réglages opérationnels et de politique d'audit HMAC exigent désormais `isAdmin()` (403 sinon), au lieu du niveau OPERATOR. `OperationalSettingsController`, `HmacAuditController`.
- **Anti-énumération d'utilisateurs (timing)** : `password_verify` factice quand l'utilisateur est absent, côté `.env` (`AuthService`) et table (`UserRepository`).
- **Durcissement session** centralisé (`AuthService::hardenSessionCookie()`), appliqué aussi par `CsrfService` (indépendant de l'ordre d'init).
- **Suppression** des scripts de purge de cache HTTP non authentifiés `public/maintenance/clear-cache.php` et `clear-di-cache.php` (wipe accessible sans auth). Remplacés par la route admin `/admin/clear-cache*` et `bin/clear-cache.php`. Docs mises à jour (dont correction : la variable réelle est `ADMIN_TOKEN`, sans valeur par défaut).
- Support additif du token admin par en-tête sûr (`Authorization: Bearer` / `X-Admin-Token`) et cookie httpOnly. Le token en `?token=` reste accepté (front de contrôle) mais est marqué à migrer (secret en URL — cf. M4, `docs/AUTHENTICATION.md`).

#### Corrections de bugs
- **Export CSV d'une plage vide** ne renvoie plus une 500 : CSV valide (en-têtes seuls). `CsvExportService`, `SensorReadRepository`.
- **Isolation d'environnement** : l'env `test` n'utilise plus l'ID de board `1` (prod) mais `2`. `TableConfig::getPostDataBoardId()`.
- **Digest de notifications** : les entrées ne sont purgées qu'après un envoi mail réussi (plus de perte d'alertes P3/P4 sur panne SMTP). `NotificationDigest`, `NotificationService`.
- **Alertes de transition FFP3** (chauffage / pompe réserve) : l'état n'est latché qu'après un envoi réussi. `Ffp3DerivedAlertService`.
- **Anti-doublon `post_id`** : violation d'unicité traitée en skip idempotent (`SensorRepository`) + migration d'index UNIQUE.
- `SensorStatisticsService::aggregateMany` : accès de clés gardés (`?? null`), fin des warnings PHP 8.

#### Performance
- Index `reading_time` ajouté sur les tables S3 (prod) et variantes non couvertes. `migrations/2026_07_PROD_05_s3_indexes.sql`.
- Cache mémoire request-scoped des réglages serveur (1 requête au lieu de 2×N). `ServerSettingsRepository`.
- `OutputRepository` : lignes GPIO garanties via 1 `SELECT ... IN` au lieu de 6-7 ; résolution de board paresseuse.
- Nettoyage CRON incrémental (fenêtre glissante indexée) et sans COUNT préalable. `SensorDataService`, `CronOrchestrator`.
- Compilation du container DI activée dès que `!TableConfig::isTest()` (couvre l'env s3 de prod). `config/container.php`.
- Décimation LTTB mémoïsée (1 passe au lieu de 2 par page graphique). `ChartDataService`.

#### Code mort
- Suppression de `src/Util/BasePath.php`, `bin/auto-off-gpio.php`, `templates/control_harmonized.twig`, `AuthService::loginLegacy()`. Correction de références mortes dans `migrations/README.md`.

#### Refactoring interne (comportement inchangé)
- **DerivedAlert** : squelette latch/hystérésis mutualisé dans `AbstractVitalsDerivedAlertService::evaluateLatchedLowValue()` (batterie/sol/gel/pluie + canicule via `DIRECTION_HIGH`) ; détecteur de transition booléenne extrait en `BooleanTransitionDetectorTrait` ; `toFloatOrNull()` en `FloatCastTrait` (fin de la double définition Abstract/Ffp3). `N3pp::checkWateringPump()` volontairement non mutualisé (sémantique de latch différente).
- **Realtime** : maths santé/uptime repository-agnostiques extraites en `RealtimeHealthTrait` (partagé base + Ffp3 + Pgl) ; spécificités par famille (seuils online GPIO 116/107, marge, buckets Pgl) préservées.
- **Contrôleurs Output** : blocs identiques N3pp/Msp remontés dans `AbstractOutputController` (`saveNotificationPolicy`, délégations `getStateData`/`updateParameterByName`/`batchUpdateParameters` via hook `outputRepository()`, `getDefaultParams` commun, prédicat actionneur, préambule env). `Ffp3/OutputController` laissé inchangé (n'étend pas la base — re-parentage reporté).

#### UI / UX / PWA
- Accessibilité : filtres de période en `<button>`, `aria-current="page"` sur la nav, `aria-hidden` sur icônes décoratives, skip-link et `base_path` corrigés dans `layout_base.twig`.
- Badge de statut initialisé en état neutre « Vérification… » (plus de « En ligne » optimiste). `dashboard.twig`, `control.twig`.
- Service worker : `RUNTIME_CACHE` versionné + purgé, HTML de navigation en network-first (plus de HTML périmé), éviction bornée. `manifest.json` : champ `id`. Toast d'install harmonisé (`n³ IoT`).

---
## [6.22.3] - 2026-07-12

### Correctif - Galerie : tri par date de capture (dernières photos en tête)
- **Résumé** : la grille et `/api/gallery/{slug}/latest` trient par date embarquée dans le nom (`Y-m-d_H-i-s`), plus par compteur seq. Évite qu'un reset NVS (seq bas) enterre une photo fraîche derrière d'anciens numéros élevés.
- `src/Controller/Gallery/GalleryViewController.php` — `sortNewestFirst($files, $uploadDir)`.

---
## [6.22.2] - 2026-07-12

### Correctif - HMAC galerie optionnel avec fallback api_key
- **Résumé** : sur upload / sync / POST version CAM, une signature `X-Sig-*` invalide (ex. horloge firmware hors fenêtre) ne provoque plus de 401 par défaut : repli sur la clé API déjà validée. Mode strict via `GALLERY_HMAC_STRICT=true`. Firmware uploadphotosserver ≥ 2.65 : HMAC device désactivé par défaut (`CAM_DEVICE_HMAC=0`).
- `src/Security/DeviceSignatureValidator.php` — soft-fail → `null` sauf strict.
- Controllers Gallery (Upload / Sync / Control) — logs info en fallback ; rejet uniquement si `verify() === false`.
- `.env.example` — `GALLERY_HMAC_STRICT=false`.
- Tests unitaires mis à jour (soft + strict).

---
## [6.22.1] - 2026-07-10

### Correctif - GET firmware plat+ack (/api/firmware/outputs/state) et ack one-shot si X-Api-Key sur realtime MSP/N3PP
- **Résumé** : GET firmware plat+ack (/api/firmware/outputs/state) et ack one-shot si X-Api-Key sur realtime MSP/N3PP.

---
## [6.22.0] - 2026-07-08

### Interrupteur « veille infinie sous seuil batterie » télécommandable (N3PP + MSP1)
- **Fonctionnalité** : nouvelle option dans les pages de contrôle serre/élevage (N3PP) et station météo (MSP1), section « Énergie », pour **activer/désactiver la mise en veille infinie** que le firmware déclenche quand la batterie passe sous le seuil du pont diviseur (`SeuilPontDiv`). Désactivée, l'ESP retombe sur son cycle de réveil normal (`FreqWakeUp`) malgré la batterie basse ; l'alerte batterie reste émise.
- **Contrat** : nouveau GPIO virtuel **112 → `veilleInfinie`** (persistant, défaut `1` = comportement historique), ajouté à `N3ppGpioMap` et `MspGpioMap`. Il est renvoyé au firmware par `getStateForFirmware()` (non server-only) ; le firmware (n3pp ≥ 4.55, msp ≥ 2.53) le lit sur la clé `112`.
- `src/Config/N3ppGpioMap.php`, `src/Config/MspGpioMap.php` — ajout de `112 => 'veilleInfinie'`.
- `src/Controller/N3pp/N3ppOutputController.php`, `src/Controller/Msp/MspOutputController.php` — `veilleInfinie` ajouté à `getDefaultParamKeys()` et défaut `'1'` dans `getDefaultParams()`.
- `src/Controller/AbstractOutputController.php` — validation booléenne de `veilleInfinie` (`normalizeAndValidateParameterValue`, comme `WakeUp`/`ServoModeAuto`).
- `templates/n3pp_control.twig`, `templates/msp1_control.twig` — nouveau `modern-switch` « Veille infinie batterie faible » (`saveParamSwitch('veilleInfinie', …)`, `data-parameter-gpio="112"`).
- `migrations/2026_07_veille_infinie_gpio.sql` — insertion des lignes GPIO 112 (`ON DUPLICATE KEY UPDATE`) pour `n3ppOutputs`/`n3ppOutputsTest` (board 3) et `msp1Outputs`/`msp1OutputsTest` (board 2). Seed dev mis à jour (`docker/mysql/init/10-seed.sql`).
- `docs/API_MSP1_N3PP.md` — table du contrat GPIO virtuels enrichie (clé 112).

### Correctif portabilité BDD (dette pré-existante — CI `test:unit` remise au vert)
- `src/Repository/ServerSettingsRepository.php` — `ensureSchema()` émettait une DDL MySQL (`ON UPDATE CURRENT_TIMESTAMP`, `ENGINE=InnoDB DEFAULT CHARSET…`) non parsable par SQLite, faisant échouer les 23 `ContainerWiringTest::testServiceIsResolvable` du suite unitaire (dette signalée « suivie séparément » en 6.21.4). La DDL est désormais **adaptée au driver PDO** (`PDO::ATTR_DRIVER_NAME`, idiome déjà utilisé par `OutputCacheService`) : MySQL conserve sa clause complète, les autres drivers (SQLite en test) reçoivent une DDL portable équivalente (mêmes colonnes / clé primaire). Aucun changement de comportement en production.

## [6.21.4] - 2026-07-07

### Correctif test `HeartbeatControllerTest` (dette pré-existante révélée par la CI verte sur PHPStan)
- **Contexte** : une fois PHPStan au vert (v6.21.3), la CI a enfin atteint `test:unit`, révélant des erreurs pré-existantes sans lien avec la nomenclature.
- `tests/Controller/Ffp3/HeartbeatControllerTest.php` — `makeController()` instanciait `HeartbeatController` avec l'**ancien ordre d'arguments** (3 args), alors que le constructeur a depuis inséré `?HmacAuditLogger` en position 2. Ajout de `null` à cette position (paramètre nullable, `HmacAuditLogger` est `final` donc non mockable, et l'usage dans le contrôleur est null-safe `?->record(...)`). Corrige les 7 `TypeError`.
- **Reste connu (non traité ici)** : ~23 `ContainerWiringTest` échouent encore sur `ServerSettingsRepository::ensureSchema()` (DDL MySQL `ON UPDATE CURRENT_TIMESTAMP`/`ENGINE=InnoDB` non parsable par SQLite du suite Unit) — problème de portabilité BDD pré-existant, suivi séparément.

## [6.21.3] - 2026-07-07

### Correctifs PHPStan (dette pré-existante — quota `Tests & qualité` remis au vert)
- **Contexte** : la CI `analyse` (PHPStan niveau 6) était rouge sur 4 erreurs pré-existantes issues des features supervision 6.19–6.21 (latentes tant que `cs:check` échouait avant PHPStan). Aucun changement de comportement.
- `src/Service/HmacAuditLogger.php:125` — **vrai correctif** : `Logger::log()` (Monolog 3) recevait un entier (`Logger::INFO`/`Logger::WARNING`, 200/300) au lieu d'un niveau typé → utilise l'enum `Monolog\Level::Info` / `Level::Warning`. Les niveaux passés aux **handlers** (lignes 47-48) restent `Logger::INFO` (acceptés en `int`, non signalés).
- `src/Service/HmacAuditLogger.php:194` — comparaison toujours vraie supprimée : `$ext = pathinfo(...) ?: 'log'` est toujours non vide, donc `($ext !== '' ? '.'.$ext : '')` se simplifie en `'.'.$ext` (comportement identique).
- `src/Config/OperationalSettingsCatalog.php:449` — annotation de retour corrigée : `get()` renvoie une entrée du catalogue (`array<string, mixed>|null`) et non un niveau de plus (`array<string, array<string, mixed>>|null`).
- `src/Controller/SupervisionController.php:23` — dépendance injectée mais jamais lue supprimée (`OperationalSettingsService`, propriété promue + import). Contrôleur auto-câblé (autowiring), aucun changement de définition DI ; le panneau « Réglages opérationnels » passe par ses propres endpoints (`/admin/api/operational-settings`).

## [6.21.2] - 2026-07-07

### Nomenclature `ffp3` / `ffp5cs` — clarification (doc + fixtures de test)
- **Problème** : le radical `ffp3` est surchargé (données serveur, galerie caméra `/ffp3gallery/`, sous-module firmware `ffp5cs/ffp3`, contrat HMAC générique), et le nom du firmware (`ffp5cs`) n'apparaît dans aucun identifiant de code serveur. Le champ POST `sensor` était incohérent : le firmware envoyait le type de carte (`esp32-wroom`/`esp32-s3`), les tests serveur utilisaient `ffp5cs`, le test firmware `ffp3`.
- **Convention `sensor`** : unifiée sur **`ffp3`** (identité système). Côté serveur, `sensor` reste **journalisé/stocké sans validation** (l'environnement/table vient de la route) — aucun changement de comportement runtime. Fixtures de test alignées : `PostDataControllerHmacHeaderTest`, `SignatureValidatorTest`, `Ffp3DerivedAlertServiceTest` (`sensor=ffp5cs` → `sensor=ffp3` ; signatures recalculées dynamiquement, pas de vecteur en dur).
- **Documentation** : nouveau glossaire [`docs/NOMENCLATURE_FFP3.md`](docs/NOMENCLATURE_FFP3.md) (les sens de « ffp3 », correspondance firmware↔serveur, chantiers différés dont la validation `sensor↔env` en *log-only*). `CLAUDE.md` + `.cursorrules` : note de nomenclature. `docs/ENDPOINTS_ESP32_SERVEUR.md` : convention `sensor` documentée et correction de la table S3 PROD (`ffp3Data4` → `ffp3DataS3`, cohérent avec la migration juillet 2026).
- **Périmètre** : cœur de la PR = doc + fixtures de test. Contrepartie firmware : n3_firmwires `ffp5cs` v15.09 (`ProjectConfig::SYSTEM_ID="ffp3"`).
- **Déblocage CI** : correction de 3 violations `cs:check` **pré-existantes** sur `master` (sans lien avec la nomenclature, sans changement de comportement) — imports redondants même-namespace `use App\Service\OperationalSettingsService;` dans `SystemHealthService`/`DeviceHealthService` (le type-hint résout via le namespace), et indentation dans `tests/Controller/Ffp3PostDataControllerTest.php` (`php-cs-fixer`).

## [6.21.1] - 2026-07-07

### Modifié — descriptifs des réglages supervision

- Panneau **Réglages opérationnels** : nom `.env` (`code`), libellé et descriptif sur la même ligne pour chaque variable.
- Carte **Sécurité HMAC** : descriptifs pour `HMAC_AUDIT_LOG`, `HMAC_STRICT_MODE` et `HMAC_NONCE_REQUIRED`.
- Complément des textes d’aide (`hint`) pour les seuils `CLEAN_*`.

## [6.21.0] - 2026-07-07

### Ajout — réglages opérationnels pilotables depuis la supervision (~35 variables)

- **`OperationalSettingsCatalog`** + **`OperationalSettingsService`** : override BDD (`op_<ENV_KEY>`) avec repli `.env` pour alertes, notifications, sécurité firmware, logs, qualité données et inondation FFP3.
- **Supervision** : panneau « Réglages opérationnels » (groupes repliables, enregistrement groupé, réinitialisation par groupe ou globale).
- **API** : `GET/POST /admin/api/operational-settings`, `POST /admin/api/operational-settings/reset` (CSRF, admin).
- **Intégration** : CRON, alertes dérivées MSP/FFP3, heartbeat offline, galeries, OTA, rate limits, nettoyage capteurs, politique notif globale, logs.

## [6.20.0] - 2026-07-07

### Ajout — politique HMAC pilotable depuis la supervision

- **`HmacPolicyService`** : centralise `HMAC_STRICT_MODE` et `HMAC_NONCE_REQUIRED` avec priorité BDD (`serverSettings`) puis repli `.env` — **sans modifier le fichier `.env`**.
- **Supervision** et **`/admin/hmac-audit`** : switchs « Mode strict » et « Nonce requis », bouton « Revenir au .env » (supprime l'override BDD).
- **API** : `POST /admin/api/hmac-audit/toggle-policy`, `POST /admin/api/hmac-audit/reset-policy`, `GET /admin/api/hmac-audit/policy`.
- **Contrôleurs** : `HmacAuthTrait`, `PostDataController`, `LegacyHeartbeatHandler` et PGL lisent la politique via `HmacPolicyService` (trait `HmacPolicyTrait`).

## [6.19.0] - 2026-07-07

### Ajout — journal audit HMAC (supervision)

- **`HmacAuditLogger`** : trace structurée des tentatives HMAC firmware (succès `ok` / rejet `reject`) dans un fichier dédié `hmac-audit.log` (préfixe `[hmac-audit]`), activable/désactivable sans redéploiement.
- **`ServerSettingsRepository`** + table `serverSettings` : persistance du réglage `hmac_audit_enabled` (repli `.env` `HMAC_AUDIT_LOG`).
- **Supervision** : switch « Journal audit HMAC » + aperçu des dernières lignes ; lien vers `/admin/hmac-audit`.
- **`Admin\HmacAuditController`** : page de consultation (actualisation auto 30 s), API `GET /admin/api/hmac-audit/entries` et `POST /admin/api/hmac-audit/toggle` (CSRF, admin).
- **Intégration** : enregistrement sur post-data FFP3/MSP/N3PP/PGL, heartbeats FFP3 et legacy, via `HmacAuthTrait` / `PostDataController` / `LegacyHeartbeatHandler`.

## [6.18.0] - 2026-07-07

### Arbitrage des e-mails — remplissage/arrosage/pompe continue migrés + alertes météo MSP1

Vide quasi complètement le SMTP embarqué en régime normal : il ne reste côté ESP que le
nourrissage (non dérivable), les P4 diagnostics, la batterie ffp5cs et le crash/panic.

- **Remplissage démarré / terminé (FFP3)** : transition de `etatPompeTank` entre deux lectures
  (P3/Info, Hydraulique) — reprend les confirmations du firmware ffp5cs.
- **Arrosage effectué (N3PP)** : transition `etatPompe` 0→1 (P3/Info, Hydraulique).
- **Arrosage continu (N3PP)** : `etatPompe = 1` sur ≥ 2 lignes consécutives = pompe maintenue ON
  à travers un cycle de réveil (P1/Critical, latch + ré-armement au relâchement) — reprend
  l'alerte « ATTENTION, arrosage continu » du firmware.
- **Alertes météo MSP1 (serveur-only, opt-in `.env`)** : gel (`MSP_FROST_ALERT_THRESHOLD_C`,
  P2, hystérésis +2 °C), canicule (`MSP_HEAT_ALERT_THRESHOLD_C`, P2, hystérésis -2 °C),
  pluie (`MSP_RAIN_WET_THRESHOLD`, P3, capteur analogique 4095 = sec, garde sonde déconnectée).
  Désactivées tant que la variable n'est pas définie ; le repli DHT (20 °C) est neutre pour des
  seuils raisonnables. `.env.example` + `docs/deployment/CRON.md` documentés.
- **Fix anti-spam transitions** : les mails de transition (chauffage ON/OFF, remplissage,
  arrosage) n'ont plus de clé de throttle — la dédup vient de la détection de transition ;
  le cooldown P3 de 6 h aurait avalé les bascules légitimes suivantes de la journée.
- Tests : transitions remplissage, arrosage + pompe collée, gel (latch/ré-armement), pluie
  (sentinelle déconnectée), météo désactivée sans opt-in.

## [6.17.0] - 2026-07-07

### Arbitrage des e-mails — mail « Firmware mis à jour » dérivé du POST (OTA réussie)

- **Nouveau détecteur** `src/Service/DerivedAlert/FirmwareUpdateDetector.php` : changement de la
  colonne `version` entre deux lignes du même capteur = mise à jour firmware (OTA réussie ou
  reflash). Garde `sensor` (pas de faux positif si un autre appareil poste dans la même table),
  premier passage silencieux.
- **Trois familles couvertes** : FFP3 (seul signal serveur de fin d'OTA — pas de `bootCount` au
  POST ffp5cs), N3PP et MSP1 (socle vitals). Mail P3/Info, catégorie Lifecycle, clé d'anti-spam
  par version cible (`<fam>:fw-update:<version>`).
- **Dédoublonnage reboot** : quand une mise à jour est détectée, le mail « Redémarrage détecté »
  du même cycle est supprimé (le reset de `bootCount` est la conséquence attendue de l'OTA).
- La CAM (uploadphotosserver) reste hors périmètre : sa version transite par un canal distinct
  (POST version, hors tables data) — ses mails OTA restent côté ESP (échec = P2, retenté).
- Tests : mise à jour → un seul mail (pas de doublon reboot), capteur différent → silencieux,
  FFP3 version change → mail (suites `VitalsDerivedAlertServiceTest` / `Ffp3DerivedAlertServiceTest`).

## [6.16.0] - 2026-07-07

### Arbitrage des e-mails, Phases 1+2 — serveur émetteur primaire (CRON 1 min + alertes dérivées du POST)

Implémente les Phases 1 et 2 du plan `docs/ARCHITECTURE_MAILS_ARBITRAGE.md` : le serveur devient
la base d'envoi de toutes les alertes dérivables des données reçues au POST, avec une latence ≤ 1 min.
(La bascule de l'ESP en simple relais — Phase 3 — viendra séparément, après validation.)

**Phase 1 — CRON à 1 minute**
- **Crontab applicative à 1 min** (`docs/deployment/CRON.md` mis à jour, `* * * * *`) ; le verrou
  `flock` non bloquant ignore proprement les runs qui se chevauchent.
- **Réserve basse déplacée dans le bucket fréquent** (chaque minute, comme aquarium bas / marées) ;
  l'horaire garde : online, « appareil silencieux » toutes familles, digest.
- **Correctif tick-based** : `CronOrchestrator::checkTideSystem` est sautée tant qu'un redémarrage
  de pompe est programmé — à 1 min, la pompe coupée maintient l'écart-type bas et chaque tick
  réécrivait le flag (redémarrage perpétuellement repoussé). `RestartPumpCommand` reste horodaté
  (flag = epoch de programmation) : le délai de 5 min est indépendant de la cadence.
- **Anti-spam inchangé mais documenté pour 1 min** : politique + `AlertThrottler` (cooldown par
  sévérité : P1 15 min, P2 1 h, P3 6 h, P4 24 h) + digest P3/P4 + machines d'état à latch.

**Phase 2 — alertes ESP-only migrées côté serveur** (`src/Service/DerivedAlert/`, appelées chaque minute)
- **Trop-plein FFP3** : `EauAquarium < limFlood` (GPIO 114) via `FloodStateMachine`, port fidèle de la
  machine anti-spam du firmware (debounce 5 min, cooldown 60 min, hystérésis de sortie 2 cm / 15 min
  stables — surchargeables par env `FLOOD_*`). Latch sur envoi effectif uniquement (parité Phase 0
  firmware) ; garde de fraîcheur des données (au-delà, l'alerte « appareil silencieux » couvre).
- **Chauffage ON/OFF FFP3** : transition de `etatHeat` entre lectures, message avec `TempEau` et le
  seuil GPIO 104 (P3/Info, digest).
- **Sol sec N3PP** : `HumidMoy < SeuilSec` (les deux au POST) avec latch + hystérésis de ré-armement
  +5 % (parité `seuilRetourNormal()` firmware) et mail de retour à la normale ; garde « au moins une
  sonde Humid1..4 valide » (parité firmware).
- **Batterie faible N3PP + MSP1** : `PontDiv < SeuilPontDiv` (au POST), P1/Critical, latch + ré-armement
  silencieux à +5 % (`AbstractVitalsDerivedAlertService`, socle commun).
- **Redémarrage N3PP + MSP1** : détection par **décrément** de `bootCount` (compteur RTC incrémenté à
  chaque réveil, remis à zéro sur vrai reboot — un incrément est le rythme normal des réveils).
- **État inter-runs** persisté en JSON (`var/cache/derived_alerts_*.json`, `DerivedAlertStateStore`) ;
  curseur par ligne (`lastRowId`) pour ne traiter chaque POST qu'une fois.
- **⚠️ Nourrissage (fait/manqué/plafond) : gap documenté** — non dérivable du POST actuel (contrat
  « compteur monotone » 6.0.0/firmware 15.0 : `bouffePetits/Gros` postés à 0, pas d'ack de consommation,
  seuls les horaires des créneaux sont échangés). Nécessite un nouveau champ au POST (phase firmware) ;
  d'ici là l'ESP reste l'émetteur primaire du nourrissage (règle d'ordonnancement §4 du plan).
- **Tests** : `FloodStateMachineTest` (parité firmware), `LowValueAlertEvaluatorTest`,
  `Ffp3DerivedAlertServiceTest` (debounce, latch sur échec d'envoi, fraîcheur, transitions chauffage),
  `VitalsDerivedAlertServiceTest` (batterie latch/ré-armement, reboot par reset compteur, sol sec,
  curseur de ligne), + 2 cas `CronOrchestratorTest` (réserve en fréquent, garde du flag marées).
- `.cursorrules` / `CLAUDE.md` synchronisés (cadence CRON, buckets, délai horodaté).
- **Phase 4 (documentation)** : nouveau §8 « État d'implémentation » dans
  `docs/ARCHITECTURE_MAILS_ARBITRAGE.md` — statut des phases, liste de référence des alertes
  restant légitimement côté ESP (batterie ffp5cs critique-only, crash/panic, nourrissage,
  diagnostics CAM…), et ordre de déploiement impératif (serveur 6.16.0 + crontab 1 min AVANT
  le flash des firmwares Phase 3).

## [6.15.0] - 2026-07-07

### Supervision — seuils d'alerte pilotés par la BDD de contrôle + seuil « hors ligne » dérivé du temps de veille (facteur nuit)
- **Problème** : le seuil « hors ligne » de la supervision était un **forfait fixe de 3600 s**, sans lien avec le temps de veille réel des modules (`FreqWakeUp`, piloté en BDD et **allongé la nuit** par le firmware ffp5cs, ×3). Résultat : fausses alertes « appareil silencieux » / « système hors ligne » dès que la veille approchait/dépassait l'heure. En parallèle, plusieurs seuils d'alerte FFP3 étaient dupliqués dans `.env` alors que la valeur de référence vivait déjà en BDD.
- **Seuil hors-ligne dérivé** (`src/Service/OfflineThresholdResolver.php`, nouveau) : calcule, **par famille**, `seuil = veille × cycles_tolérés + marge` (borné 60 s–24 h) à partir de `FreqWakeUp` (FFP3 GPIO 116, N3PP/MSP GPIO 107). Pour FFP3, le **facteur nuit** est reflété en BDD par des lignes **server-only** (GPIO 126 multiplicateur, 127 début, 128 fin de nuit) — **miroir des constantes firmware, sans modifier le firmware**.
- **Généralisé aux trois familles** : `DeviceHealthService` (heartbeat) accepte le résolveur et l'applique à FFP3/N3PP/MSP1 ; `SystemHealthService::checkOnlineStatus` reçoit le seuil FFP3 dérivé depuis `CronOrchestrator`.
- **Seuils d'alerte lus en BDD** (repli `.env` conservé) :
  - **Niveau aquarium bas** : lu depuis GPIO 102 (`aqThreshold`, cm) × 10 = mm — aligné firmware — au lieu de `AQUA_LOW_LEVEL_THRESHOLD`.
  - **Écart-type marées** : nouvelle ligne server-only GPIO 129 (repli `TIDE_STDDEV_THRESHOLD`).
  - **Réserve basse** : nouvelle ligne server-only GPIO 130 en mm, vide = désactivé (opt-in préservé, repli `RESERVE_LOW_LEVEL_THRESHOLD`).
- **Lecture par table explicite** (`src/Repository/OutputMonitorRepository.php`, nouveau) : lit un GPIO dans n'importe quelle table outputs (whitelist stricte toutes familles/env), pour reconstituer la veille de N3PP/MSP hors de la table FFP3 courante.
- **Migration** `migrations/2026_07_night_sleep_and_alert_gpio.sql` : seed des lignes server-only 126-130 sur toutes les tables FFP3 (prod + variantes). Réconciliation des défauts `INIT_GPIO_BASE_ROWS.sql` : GPIO 102 `7 → 18` cm et GPIO 116 `300 → 600` s (fresh installs uniquement ; `ON DUPLICATE` ne touche pas `state`, prod préservée).
- **Rétro-compatibilité** : les nouvelles dépendances (résolveur, `OutputRepository`) sont **optionnelles** ; sans elles, le comportement `.env`/forfait historique est conservé (aucune régression des suites existantes).
- **Tests** : `OfflineThresholdResolverTest` (formule jour/nuit, bornes, familles) + deux cas `DeviceHealthServiceTest` (le seuil dérivé prime sur le forfait).
- **Note** : rendre ces lignes server-only éditables depuis l'UI de contrôle (widgets) reste un follow-up ; elles sont pour l'instant seedées avec les défauts firmware et modifiables en BDD.

## [6.14.1] - 2026-07-06

### Fix — « Erreur réseau » sur les réglages de notifications et le test d'envoi mail (pages de contrôle)
- **Symptôme** : sur les pages de contrôle (aquaponie `/aquaponie-control`, aquaponie-test, ainsi que météo/serre et galeries), modifier le niveau/les catégories de notifications ou cliquer sur « Tester l'envoi » renvoyait systématiquement **« Erreur réseau »** dans l'indicateur d'état.
- **Cause** : les handlers de route `saveNotificationPolicy` / `sendTestMail` (et leurs variantes `...BySlug`) déclaraient leurs services (`NotificationPolicySaveService`, `NotificationService`) comme **paramètres de méthode**. L'application utilise la stratégie d'invocation Slim par défaut (`RequestResponse`), **sans pont PHP-DI / ControllerInvoker** : Slim n'injecte que `($request, $response, $routeArguments)`. Le service recevait donc le tableau des arguments de route → `TypeError` → **HTTP 500** au corps non-JSON → le front (`notification-policy.js`) échouait sur `res.json()` et affichait « Erreur réseau ». Les autres écritures (toggle/parameters) n'étaient pas touchées car elles ne prennent que `(Request, Response)`.
- **Correctif** : les services sont désormais fournis par **injection au constructeur** (comme partout ailleurs dans le code) et exposés au trait `HandlesNotificationPolicy` via des accesseurs. Les handlers de route ne prennent plus que `(Request, Response)` (`+ array $args` pour les variantes galerie).
  - `src/Controller/Traits/HandlesNotificationPolicy.php` : accesseurs abstraits + handlers 2-args ; note d'architecture pour éviter la régression.
  - `src/Controller/Ffp3/OutputController.php`, `src/Controller/Msp/MspOutputController.php`, `src/Controller/N3pp/N3ppOutputController.php`, `src/Controller/Gallery/GalleryControlController.php` : injection au constructeur + accesseurs.
- **Tests** : instanciations de contrôleurs mises à jour (nouvelles dépendances) ; suite unitaire verte (830 tests).

## [6.14.0] - 2026-07-06

### Accueil — les tuiles suivent l'état des switchs de supervision
- Les **tuiles projet de la page d'accueil** (Aquaponie, Potager, Élevage, Poissonglouton, Galeries) respectent désormais la visibilité définie par les switchs (table `navPages`) : désactiver un switch masque à la fois le lien du menu **et** la tuile correspondante sur la home.
- **`src/Controller/HomeController.php`** : injecte `NavPageRepository` et passe `nav_states` (map clé → actif) au template (tolérant à l'absence de BDD → tuiles visibles).
- **`templates/home.twig`** : chaque tuile est conditionnée par `{% if nav_states['<clé>'] ?? true %}` (clés `aquaponie`, `potager`, `elevage`, `pgl`, `gallery`). Défaut visible si la clé n'est pas renseignée ; l'opérateur `??` ne masque que sur un état explicitement désactivé.

## [6.13.0] - 2026-07-06

### Supervision & galeries — switch Utilisateurs, galeries pilotées sur la page /gallery
- **Switch « Utilisateurs »** : le lien `/admin/users` du menu est désormais piloté par un switch de supervision (clé `admin-users`, seedée active), tout en restant **filtré par la permission `canManageUsers`** (`src/Service/TemplateRenderer.php` + `src/Controller/NavPageController.php`). Le lien codé en dur a été retiré de `templates/partials/_nav.twig`.
- **Galeries pilotées sur la page `/gallery` (et non le menu)** : les clés `gallery-<slug>` et `gallery-control-<slug>` sont **exclues du menu** (`NavPageRepository::getActivePages` ignore le préfixe `gallery-`) et pilotent l'affichage de chaque galerie et de son lien de contrôle caméra sur la page **`/gallery`** :
  - **`src/Controller/Gallery/GalleryViewController.php`** : `showIndex` filtre les galeries selon `navPages` (masquée si `gallery-<slug>` désactivée) et expose `show_control`/`control_url` par galerie.
  - **`templates/gallery_landing.twig`** : lien « Contrôle caméra » par galerie, affiché si le switch est actif **et** l'utilisateur a l'accès contrôle (`can_access_control`).
- **Menu de navigation** : ne conserve qu'un **lien unique « Galeries »** (`/gallery`) ; plus aucun lien de galerie individuelle.
- **Page d'accueil** (`templates/home.twig`) : les 3 liens de galeries individuelles sont remplacés par un **lien unique « Voir toutes les galeries »** vers `/gallery`.
- **Page de supervision** (`templates/supervision.twig`) : nouvelle **section « Poissonglouton »** dédiée (extensible) regroupant le switch `/pgl` ; section « Galeries photo » reformulée (les switchs pilotent la page `/gallery`) ; ajout du switch `admin-users` dans « Administration ».
- **`src/Repository/NavPageRepository.php`** + **`migrations/2026_07_nav_pages_gallery_users.sql`** : seed étendu (`admin-users`, `gallery-*`) et migration idempotente pour les installations existantes.

## [6.12.1] - 2026-07-06

### Doc — secret HMAC PGL dans `.env.docker.example`
- **`.env.docker.example`** : ajout de `PGL_API_SIG_SECRET` (optionnel, repli sur `API_SIG_SECRET`) pour les tests Docker locaux des endpoints Poissonglouton, aligné sur `firmwires/poissonglouton/include/secrets.h`.

## [6.12.0] - 2026-07-06

### Supervision — switchs du menu de navigation persistés côté serveur (état global)
- **Contexte** : les switchs de la page de supervision (afficher/masquer une page dans la barre de navigation) étaient stockés en `localStorage` (par navigateur), donc invisibles pour les autres visiteurs et « off » par défaut alors que certaines pages figuraient en dur dans le menu. Désormais l'état est **serveur, global et permanent** : un changement s'applique à **tous** les visiteurs (y compris non connectés).
- **`migrations/2026_07_nav_pages.sql`** + **`src/Repository/NavPageRepository.php`** : nouvelle table **globale** `navPages` (`page_key`, `label`, `url`, `active`, `sort_order`, `updated_at`, `updated_by`). Le repository crée/sème la table à la volée si absente (pages historiques du menu activées par défaut). Pas de suffixe d'environnement (menu commun).
- **`src/Controller/NavPageController.php`** + **`public/index.php`** : endpoint `POST /api/nav-pages/toggle` (corps JSON `{key,label,url,active}`) qui active/désactive une page. **Réservé aux administrateurs** (`canAccessControl`) et protégé par **CSRF**.
- **`src/Middleware/CsrfMiddleware.php`** : `/api/nav-pages/toggle` ajouté à la liste positive protégée.
- **`src/Service/TemplateRenderer.php`** + **`config/dependencies.php`** : les pages actives sont injectées (`nav_pages`) dans **chaque** rendu (tolérant à l'absence de BDD → menu vide plutôt que 500).
- **`templates/partials/_nav.twig`** : le menu est désormais rendu **côté serveur** à partir de `nav_pages` (entièrement pilotable par les switchs). Les liens Admin / Utilisateurs restent conditionnés aux permissions (jamais désactivables) pour ne pas verrouiller l'accès à la supervision.
- **`templates/supervision.twig`** + **`src/Controller/SupervisionController.php`** : les switchs reflètent l'état serveur au chargement (`nav_states`) ; ajout des switchs Poissonglouton (`/pgl`) et Galeries (`/gallery`) ; switchs en lecture seule pour les non-admins.
- **`public/assets/js/page-nav-toggles.js`** : réécrit — plus de `localStorage`. POST CSRF vers l'endpoint, reflet optimiste + revert en cas d'échec, mise à jour live du menu (desktop + panneau mobile).
- **Note** : le lien « Aquaponie » du menu n'est plus dépendant de l'environnement courant (pointe vers `/aquaponie`).

## [6.11.0] - 2026-07-06

### Sécurité — validation HMAC-SHA256 des endpoints Poissonglouton
- **`src/Controller/Concerns/PglHmacAuthTrait.php`** (nouveau) : trait d'authentification HMAC pour PGL. Compose `HmacAuthTrait` (contrat commun FFP3/N3PP/MSP : `timestamp`+`signature` dans le body **ou** en-têtes `X-Sig-*` signant le corps complet) et l'adapte à PGL — clé dédiée `PGL_API_SIG_SECRET` avec repli sur le secret commun `API_SIG_SECRET` (miroir de `PGL_API_KEY` / `API_KEY`), extraction du contexte de body-signing (en-têtes `X-Sig-*` + corps brut capté par `RawPostBodyMiddleware`), et `requiresApiKey()`.
- **`src/Controller/Pgl/PglPostDataController.php`** et **`src/Controller/Pgl/PglHeartbeatController.php`** : valident désormais la signature HMAC (prioritaire), avec repli sur `api_key` legacy si le firmware n'envoie pas de signature. Respecte `HMAC_STRICT_MODE`. Comble la lacune structurelle où `/pgl/post-data` et `/pgl/heartbeat` n'acceptaient que `api_key` alors que le firmware pouvait déjà signer (`PGL_API_SIG_SECRET`).
- **`src/Controller/Concerns/HmacAuthTrait.php`** : point d'extension `hmacSecret()` (par défaut `API_SIG_SECRET`) pour permettre à PGL de surcharger la source du secret. Comportement N3PP/MSP inchangé.
- **`.env.example`** : documente `PGL_API_SIG_SECRET` (secret HMAC dédié optionnel, repli `API_SIG_SECRET`).
- **`docs/ENDPOINTS_ESP32_SERVEUR.md`** : PGL passe de « HMAC non validé côté serveur » à « HMAC validé (contrat FFP3/N3PP/MSP), repli api_key ».
- **Tests** : `tests/Controller/Pgl/PglPostDataControllerTest.php` (+6 cas : HMAC valide sans api_key, signature invalide → 401, secret serveur manquant → 500, clé PGL dédiée prioritaire, en-têtes `X-Sig-*`, mode strict) et `tests/Controller/Pgl/PglHeartbeatControllerTest.php` (+2 cas HMAC).
## [6.10.4] - 2026-07-06

### Correctif — restriction admin des variantes clear-cache par environnement (CI rouge)

- **`config/routes_config.php`** : les chemins `/admin/clear-cache-test`, `/admin/clear-cache3`, `/admin/clear-cache3-test` et `/admin/clear-cache-s3-test` n'étaient **pas** réellement réservés aux admins. `RoleAccessService::pathStartsWith()` exige une frontière (`/` ou fin) après le préfixe : `/admin/clear-cache` ne couvre donc pas les suffixes `-test`/`3`/… (caractère suivant `-` ou chiffre). Ces variantes retombaient sur le rôle operator par défaut. Chaque variante d'environnement est désormais listée explicitement (même schéma que les préfixes `reader` pour les dashboards). Corrige l'échec `RoleAccessServiceTest::testSupervisionMaintenanceActionsAreAdminOnly` introduit en 6.10.3 (CI rouge sur `master`). Les pages d'affichage `clear-cache-page*` restent volontairement operator (l'action POST `clear-cache` est, elle, admin + CSRF).

## [6.10.3] - 2026-07-06

### Supervision réservée aux admins + clear-cache en POST/CSRF

- **`/supervision` réservée aux administrateurs** : ajout de `/supervision` (et des actions de maintenance qu'elle expose : `/admin/clear-cache*`, `/admin/api/gallery/auto-sort-all`, `/admin/deploy-script`) à `role_requirements['admin']` dans `config/routes_config.php`. Auparavant accessibles au rôle operator (défaut). Le lien « Admin » de la barre de navigation (`partials/_nav.twig`) est désormais conditionné à `can_manage_users` (admin) au lieu de `is_admin` (operator+).
- **`/admin/clear-cache*` passe en POST + CSRF** : la route était un **GET à effet de bord** (falsifiable en cross-site). Elle est désormais **POST** (`config/routes_helpers.php`) protégée par `CsrfMiddleware` (motif `#/admin/clear-cache(?!-page)[0-9a-z-]*$#`, `clear-cache-page` reste un GET d'affichage). Les trois déclencheurs front envoient l'en-tête `X-CSRF-Token` : page supervision, page `admin/cache_admin.twig` et fallback HTML de `CacheController`. Ajout du `<meta name="csrf-token">` à `layout_base.twig` (utilisé par cache_admin). Le mode token (`?token=`) reste valable sur la requête POST (exempté de CSRF). Doc `docs/CLEAR_CACHE_OPTIONS.md` mise à jour (curl `-X POST`).
- **Grille Live — anti-spam lecteurs d'écran** : `updateCard` (supervision) n'écrit dans le DOM que si la valeur change, pour que l'`aria-live` de la grille ne ré-annonce plus les 8 cartes à chaque poll (15 s).
- **Tests** : `RoleAccessServiceTest` mis à jour (supervision + actions de maintenance = admin only).

## [6.10.2] - 2026-07-06

### Audit page de supervision — perf, fuseau horaire, CSRF

- **Perf `getSystemHealth()` MSP1/N3PP** : `AbstractSensorRealtimeDataProvider::calculateUptime()` faisait `fetchBetween()` (`SELECT *` sur 30 jours) puis `count()` en PHP — soit ~20 000 lignes rapatriées en mémoire à **chaque** appel santé, alors que la grille Live de `/supervision` (et la home) polle ces endpoints toutes les 15 s. Ajout de `AbstractSensorRepository::countReadingsBetween()` (COUNT SQL, même filtre qualité que `fetchBetween`) et bascule de `calculateUptime()` dessus. Aligne le comportement sur FFP3 (qui utilisait déjà un COUNT). Semantique inchangée (le test d'intégration `countReadingsBetween == count(fetchBetween)` reste vrai).
- **Fuseau horaire grille Live** (`templates/supervision.twig`) : `formatDatetime` interprétait `last_reading` (heure murale Europe/Paris, sans offset) dans le fuseau du **navigateur**, incohérent avec le reste du site (affichage Africa/Casablanca via `DisplayTime`). Désormais on privilégie l'epoch serveur `last_reading_ts` formaté en Africa/Casablanca via `Intl` (même pattern que `realtime-updater.js`, gère le DST, sans dépendance), avec repli legacy.
- **CSRF `/admin/api/gallery/auto-sort-all`** : cette écriture d'état (déplacement de photos en corbeille), déclenchée depuis la page supervision, n'était pas couverte par `CsrfMiddleware`. Ajout du motif à la liste positive ; le bouton envoie désormais l'en-tête `X-CSRF-Token` (lu depuis `<meta name="csrf-token">`).
- **Nettoyage / robustesse** : retrait de la variable `admin_cache_token` (passée par `SupervisionController` mais jamais lue par le template) ; gardes de nullité sur les handlers des boutons `clearAllCacheBtn` / `runGallerySortBtn`.

## [6.10.1] - 2026-07-06

### Notifications — bouton « Tester l'envoi » aussi sur les pages galerie
- **`src/Controller/Gallery/GalleryControlController.php`** : handler `sendTestMailBySlug()` (valide le slug, fixe le contexte, délègue au trait `sendTestMail`) — auth par slug identique à la politique de notification galerie.
- **`config/routes_gallery.php`** : route `POST /gallery/{slug}/api/outputs/test-mail`.
- **`templates/gallery_control.twig`** : bouton activé (`test_mail: true`). Le JS (`notification-policy.js`) et `window.CONTROL_API_BASE` (`/gallery/{slug}/api/outputs`) étaient déjà chargés via le layout `_control_base.twig` → l'URL de test se résout correctement par slug.

## [6.10.0] - 2026-07-06

### Notifications — bouton « Tester l'envoi (mail serveur) » sur les pages de supervision
- **`src/Service/NotificationService.php`** : nouvelle méthode `sendTestMail(?string $family)` qui envoie un e-mail de test au destinataire configuré (`NOTIF_EMAIL_RECIPIENT`) en **contournant** la politique, l'anti-spam et le digest — le but est de vérifier la configuration d'envoi (SMTP ou repli `mail()`) quel que soit le mode courant. Ajout d'un getter `recipient()`.
- **`src/Controller/Traits/HandlesNotificationPolicy.php`** : handler `sendTestMail()` (même auth/CSRF que la politique de notification) → JSON `{success, recipient, message}` ou `{error}` (400 si aucun destinataire, 502 si l'envoi échoue).
- **`config/routes_helpers.php`** : routes POST `.../api/outputs/test-mail` pour FFP3, MSP1 et N3PP (parité avec `notification-policy`).
- **`templates/partials/_notification_policy.twig`** + **`public/assets/js/notification-policy.js`** : bouton « ✉️ Tester l'envoi (mail serveur) » (affiché via le flag `test_mail`) avec indicateur d'état ; POST CSRF/token calqué sur la sauvegarde de politique. Activé sur `control.twig`, `msp1_control.twig`, `n3pp_control.twig` (pas les galeries).
- **`tests/Service/NotificationServiceTest.php`** : couverture de `sendTestMail` (envoi + sujet `[FAMILLE][P3]`, contournement du mode `none`, getter `recipient()`).

## [6.9.0] - 2026-07-06

### Notifications — mode gradué poussé au firmware FFP3 (harmonisation flotte)
- **`src/Repository/NotificationPolicyRepository.php`** (`mailNotifValueForFirmware`) : la famille **FFP3** reçoit désormais le **mode de notification gradué** (`none`/`important`/`partial`/`full`) sur le GPIO `mailNotif` (101), au lieu du booléen `'1'/'0'`. Elle s'aligne ainsi sur MSP1/N3PP (qui poussaient déjà le mode). Le firmware ffp5cs (≥ 15.04) parse ce mode via la lib partagée `n3_notify` et filtre chaque mail par sévérité P1-P4.
- **`src/Config/NotificationPolicyGpioMap.php`** : commentaire mis à jour (le GPIO mailNotif porte le mode gradué pour toutes les familles).
- ⚠️ **Déploiement** : mettre à jour le firmware **ffp5cs (OTA) AVANT** ce serveur. Un ffp5cs ≤ 15.03 interprète `important`/`partial`/`full` comme « faux » (booléen) et couperait ses alertes. Aucun impact MSP1/N3PP (déjà en mode gradué) ni sur les galeries.
- Aucun changement de schéma ni de contrat pour les autres familles ; les tests d'`OutputParameters` (fixtures `'1'/'0'` directes) ne passent pas par cette dérivation et restent verts.

## [6.8.7] - 2026-07-06

### Notifications — migrations versionnées des tables auto-créées
- **`migrations/2026_07_notification_log.sql`** + **`migrations/2026_07_notification_digest.sql`** : versionnent explicitement les tables `notification_log` (anti-spam / cooldown de `App\Notification\AlertThrottler`) et `notification_digest` (file du digest P3/P4 de `App\Notification\NotificationDigest`), jusqu'ici seulement créées à la volée par le code (`ensureTableExists()`). Schéma strictement identique, idempotent (`CREATE TABLE IF NOT EXISTS`).
- **`docker/mysql/init/00-schema.sql`** : ajout des deux tables au schéma d'init Docker (à côté de `error_alerts`) pour l'aligner sur la prod / les tests d'intégration.
- **`migrations/README.md`** : référencement des deux nouvelles migrations.
## [6.8.6] - 2026-07-05

### Correctif CI — tri des imports (cs:check)
- **`src/Controller/Concerns/LegacyHeartbeatHandler.php`** : `use App\Middleware\RawPostBodyMiddleware;` remonté avant les `use App\Security\*` pour respecter la règle `ordered_imports` (tri alpha) de `.php-cs-fixer.php`. Débloque le job « Tests & qualité » (`cs:check`) rouge depuis la v6.8.1, qui masquait les étapes PHPStan et PHPUnit.

### Outillage — hook SessionStart (Claude Code web)
- **`.claude/hooks/session-start.sh`** + **`.claude/settings.json`** : lance `composer install` (dépendances dev incluses) au démarrage des sessions Claude Code sur le web, pour que `php-cs-fixer` / `phpstan` / `phpunit` soient disponibles et que le qa-gate soit jouable localement. Web-only, idempotent, non-interactif et tolérant aux échecs réseau (n'empêche jamais le démarrage de la session).

## [6.8.5] - 2026-07-05

### Validation prod — script tolerant aux tables absentes
- **`99_validate_prod.sql`** : plus de `SHOW COLUMNS FROM ffp3Data` ni `SELECT` directs sur tables optionnelles ; inventaire via `INFORMATION_SCHEMA` + requêtes préparées conditionnelles (PGL, GPIO, échantillon données).

## [6.8.4] - 2026-07-05

### Correctif — script élagage N3PP prod (connexion BDD)
- **`tools/run-prod-prune-n3pp.php`** : exécution via PDO + `Env::load()` (Dotenv) au lieu du parsing bash du `.env` ; option `--test-connection`.

## [6.8.3] - 2026-07-05

### Script prod — élagage N3PP automatique
- **`tools/run-prod-prune-n3pp.sh`** : collecte LEAD par fenêtres d'id, boucle DELETE jusqu'à épuisement, niveaux 2a–2b ; options `--with-indexes`, `--with-validate`, `--dry-run`.

## [6.8.2] - 2026-07-05

### Migrations prod — élagage N3PP par lots
- **SQL** : `2026_07_PROD_03b_prune_n3pp_double_post_batched.sql` (double-POST N3PP en fenêtres LEAD + DELETE par lots de 3000) ; `2026_07_PROD_03c_prune_level2.sql` (niveaux 2a–2b).
- **03** : requête monolithique 1a commentée (évite #2006 « MySQL server has gone away » sur ~1,8 M lignes via phpMyAdmin).

## [6.8.1] - 2026-07-05

### Compléments plan BDD — exécution locale et doc
- **SQL** : split S3 (`2026_07_PROD_01a_s3_migrate.sql`) / GPIO (`2026_07_PROD_01`) ; scripts exécutés sur Docker local (GPIO OK).
- **Filtrage affichage** : `N3ppSensorRepository::qualityFilterSql()` (exclut `sensor=msp1`, DHT 0/0) ; `STATS_EXCLUDE_DHT_FALLBACK` pour graphiques FFP3.
- **Doc** : `ENDPOINTS_ESP32_SERVEUR.md` (N3PP/MSP, S3 `*S3`, matrice GPIO 106/107), `INVENTAIRE_APPAREILS_IOT.md`, `ADR_DOUBLE_STOCKAGE_CONFIG.md`, tableau README.

## [6.8.0] - 2026-07-05

### Plan d'action BDD — exécution vagues 0–3 (serveur)
- **Scripts SQL prod** : `2026_07_PROD_01` (migration S3 Option A + GPIO N3PP/MSP + align notifs 101←108), `02` (DROP orphelines), `03` (élagage qualitatif niv. 1–2), `04` (indexes).
- **Contrat firmware** : `N3ppPostDataController` sync `etatPompe` → GPIO 12 ; `mailNotifValueForFirmware()` écrit le mode réel sur GPIO 101 (MSP/N3PP).
- **Heartbeat legacy** : `LegacyHeartbeatHandler` supporte les en-têtes `X-Sig-*` (parité post-data).
- **GPIO maps** : GPIO 110 `resetMode` (MSP/N3PP), GPIO 117 `forcePompeAqua` server-only (FFP3) ; `allowedGpios()` dérivé des `*GpioMap`.
- **Docker** : seed MSP sans GPIO 2 ; init `gallerySyncSessions` ; `sensors_present` sur `pglHeartbeat`.
- **Rapport** : `migrations/reports/diagnostic_2026_07.md`.

### Firmwares alignés (submodule firmwires)
- **n3pp 4.50** : URLs Slim, heartbeat, HTTPS par défaut.
- **msp 2.49** : idem.

## [6.7.4] - 2026-07-05

### Documentation — Élagage qualitatif BDD (rejet rétention temporelle)
- **`docs/PLAN_ACTION_BDD_2026_07.md`** : stratégie de rétention 12/24 mois **annulée** ; remplacée par **Annexe B — Élagage qualitatif** (chronologie intacte, suppression du bruit uniquement).
- **Nouvelles actions** : P0-U07 (DROP `ffp3Data4` post-migration), P0-U08 (élagage niv. 0–1), P0-U09 (comptage double-POST), P2-11 (élagage niv. 2) ; P5-05 → **P5-05bis** (gouvernance élagage).
- **Niveau 3 hors périmètre** : fallback FFP3 `TempAir=20` / `Humidite=50` **conservés** en BDD (filtrage affichage/stats, pas de DELETE). Phase D rétention temporelle marquée **ANNULÉE**.

## [6.7.3] - 2026-07-05

### Documentation — Plan d'action BDD juillet 2026
- **`docs/PLAN_ACTION_BDD_2026_07.md`** : formalisation du plan consolidé (37 actions / 6 phases) issu des audits schéma serveur, firmware et dump prod du 05/07/2026.
- **Arbitrages verrouillés** : migration S3 Option A (`ffp3Data4` → `ffp3DataS3`), GPIO N3PP pompe 12 / MSP sans pompe (GPIO 111 = ServoModeAuto), notifications Option B (GPIO 101 mode réel, 108/109 server-only) ; action P1-09 ajoutée.
- **Annexe volumétrie** : analyse du dump `oliviera_iot` (719 Mo, ~3,74 M lignes) — pertinence pédagogique, ratio signal/bruit, politique de rétention 12/24 mois, tables à exclure de l'import local.

## [6.7.2] - 2026-07-05

### Correctif — Pages meteo-control / serre-control
- **N3PP GPIO actionneurs** : alignement BDD/UI sur GPIO 12 (pompe) et 13 (arrosage manuel) ; whitelist `allowedGpios` étendue ; acquittement one-shot GPIO 13 ; migration `FIX_N3PP_GPIO_ACTUATORS_2026_07.sql` + seed Docker.
- **WakeUp (GPIO 106)** : inversion UI « Mode économie » (coché → `0` = veille) sur MSP et N3PP.
- **Validation paramètres** : bornes `SeuilSec` 0–4095, `HeureArrosage` 0–23, `tempsArrosage` 1–20 s, `FreqWakeUp` 1–86400.
- **UX** : callouts contextualisés MSP/N3PP, hints sync firmware, sorties MSP non pilotées, toasts polling limités aux GPIO actionneurs ; robustesse chargement MSP (`getAllForBoard` dans try/catch).
- **Doc** : section GPIO actionneurs N3PP dans `docs/API_MSP1_N3PP.md`.
- **Tests** : toggle GPIO 12 N3PP, ack GPIO 13, validations paramètres MSP/N3PP.

## [6.7.1] - 2026-07-05

### Documentation & config — Alignement secrets / exemples / doc
Suite à l'audit des fichiers non versionnés (`secrets.h`, `secrets_config.h`, `credentials.h`, `.env`) :
- **`.env.example`** : chemins HMAC corrigés (FFP5CS → `secrets_config.h`, n3pp/msp/CAM → `credentials.h`) ; note auth PGL (`api_key` seule) ; variables optionnelles documentées (`LOG_*`, rate-limit firmware, sync galerie).
- **`.env.docker.example`** : aligné sur les clés critiques (`PGL_API_KEY`, `NOTIF_MODE`, HMAC, CRON, OTA, sécurité HTTP).
- **`env.test.example`** : réécrit en gabarit minimal pointant vers `.env.example` ; retrait de `CACHE_ENABLED` (non lu par le runtime).
- **`docs/SECURITE_ROTATION_API_KEY.md`**, **`docs/GUIDE_ACTIVATION_CONFIG.md`**, **`docs/ETAT_CONFIG_NON_EFFECTIVE.md`**, **`docs/API_MSP1_N3PP.md`**, **`docs/ENDPOINTS_ESP32_SERVEUR.md`** : chemins secrets corrigés ; recensement HMAC n3pp/msp, HMAC PGL non implémenté serveur, variables legacy `REALTIME_*`/`PWA_*`/`PGL_STATS_TOKEN`.
- **Submodule firmwires** (doc alignée) : `poissonglouton/README.md`, `poissonglouton/include/secrets.h.example`, `credentials.h.example`, `firmwires/CLAUDE.md`, `firmwires/docs/ETAT_CONFIG_NON_EFFECTIVE.md`.

## [6.7.0] - 2026-07-05

### Ajout - Alerte réserve basse opt-in (CRON horaire)
- **`SystemHealthService::checkTankLevel()`** : implémentation réelle (remplace le placeholder). Lecture de `EauReserve` via `SensorReadRepository::getLastReadings()` ; alerte si distance > seuil (`RESERVE_LOW_LEVEL_THRESHOLD`, mm). **Dormant par défaut** (variable absente/vide → log informatif uniquement). Sévérité P2/Hydraulic via `sendAlert`, clé `ffp3:reserve-low` ; aucune action pompe.
- **`.env.example`**, **`docs/deployment/CRON.md`**, **`docs/ETAT_CONFIG_NON_EFFECTIVE.md`** : documentation de la variable et statut ⚠️ (implémenté, conditionné). `notifyFloodRisk()` documenté comme code mort volontaire (doublon firmware `limFlood`).
- **Tests** : `tests/Service/SystemHealthServiceTest.php` (seuil absent, alerte, pas d'alerte).

## [6.6.2] - 2026-07-05

### Documentation - Guide d'activation pas-à-pas
- **Nouveau `docs/GUIDE_ACTIVATION_CONFIG.md`** : checklist opérationnelle pour vérifier que les fonctionnalités « workflow / mails / OTA » sont réellement effectives en prod (quoi vérifier → comment → attendu → sinon). Couvre mails/SMTP/`NOTIF_MODE`, crontab + `cronlog`, hook `post-merge`, OTA serveur + pipeline firmware (secrets GitHub, env `prod`), activation dédiée de l'OTA poissonglouton (`pgl`), et la CI des deux dépôts. Complément « comment vérifier » de `docs/ETAT_CONFIG_NON_EFFECTIVE.md`.

## [6.6.1] - 2026-07-05

### Documentation & config - Recensement des configs « non effectives »
Suite de l'audit transverse (workflow / mails) côté serveur et firmware. Aucun changement de comportement runtime.
- **Nouveau `docs/ETAT_CONFIG_NON_EFFECTIVE.md`** : recense les fonctionnalités présentes dans le code mais inactives par défaut (SMTP commenté → repli `mail()`, `NOTIF_MODE=important` qui coupe le digest P3/P4, `checkTankLevel()` placeholder, `notifyFloodRisk()` jamais appelé, CRON/hook à installer à la main, auth OTA off) avec, pour chacune, l'action d'activation.
- **`.env.docker.example`** : suppression de la variable morte `ALERT_EMAIL` (jamais lue par le code, qui utilise `NOTIF_EMAIL_RECIPIENT`) + note explicative.

## [6.6.0] - 2026-07-05

### Sécurité & contrat - Audit `uploadphotosserver` (galeries msp1/n3pp/ffp3), côté serveur
Volet serveur de l'audit firmware `uploadphotosserver` 2026-07-05 (findings A2, A4). Additif et **rétro-compatible** : un firmware qui n'envoie pas de signature reste authentifié par la seule clé API.
- **A4 — Signature HMAC additive des endpoints galerie** (`DeviceSignatureValidator`) : si le firmware envoie `X-Sig-Timestamp` / `X-Sig-Nonce` / `X-Sig-Hmac`, la signature est validée (`SignatureValidator::isValidForBody`) sur l'upload multipart (corps signé = clé API, le JPEG n'étant pas signable en streaming), sur les POST sync `start`/`finish` et sur le POST version (corps signé = corps brut form-urlencoded). Présente et invalide → 401 ; absente ou `API_SIG_SECRET` non configuré → repli sur la clé API (inchangé). Appliqué à `GalleryUploadController`, `GallerySyncController`, `GalleryControlController`.
- **A2 — Récap de transfert galerie déclenché uniquement à la clôture finale** : le firmware annonce désormais le VRAI backlog comme `total` et pose `final=1` quand le backlog est réellement vidé. `GallerySyncController::finishInternal` n'envoie le mail récapitulatif que si `final` (ou `received >= total`) — supprime le spam d'un récap par réveil pour un gros backlog drainé en plusieurs passes. La clôture de session en base reste inchangée.

## [6.5.0] - 2026-07-04

### Sécurité - Durcissement contrat d'ingestion N3PP/MSP1 (additif, rétro-compatible)
Tous les ajouts ci-dessous sont **détectés par présence** ou **désactivés par défaut** : le contrat existant (api_key, timestamp+signature dans le body) continue de fonctionner tel quel tant que la flotte n'est pas flashée / les flags activés.
- **Signature HMAC couvrant le corps** : si le firmware envoie les en-têtes `X-Sig-Timestamp` / `X-Sig-Nonce` / `X-Sig-Hmac`, l'auth (`HmacAuthTrait`) valide via `SignatureValidator::isValidForBody` (`HMAC(ts . "\n" . nonce . "\n" . body)`) → intégrité de **tout le corps** (plus seulement le timestamp) + fenêtre temporelle. En l'absence des en-têtes, comportement inchangé. `AbstractHmacPostDataController::prepareParamsForAuth` expose le corps brut + en-têtes.
- **Auth optionnelle du GET d'état firmware** : flag `FIRMWARE_STATE_REQUIRE_KEY` (défaut `false`). Activé, `AbstractOutputController::getState` exige un `X-Api-Key` (ou `?api_key=`) valide — ce GET écrit en base (ack one-shot GPIO 110, `updateLastRequest`), un tiers pouvait donc consommer une commande de reset. Le firmware envoie déjà l'en-tête.
- **Rate-limiting optionnel** des endpoints firmware (`/post-data`, `/heartbeat`) : flag `FIRMWARE_RATE_LIMIT_MAX` (défaut `0` = désactivé), fenêtre `FIRMWARE_RATE_LIMIT_WINDOW` (défaut 60 s), par IP (`RateLimiter`, fail-open).

## [6.4.0] - 2026-07-04

### Sécurité & robustesse - Audit ingestion N3PP / MSP1
- **CSRF (toggle GET → POST)** : la route `/{n3pp|msp1}/api/outputs/toggle` acceptait `GET` ; `CsrfMiddleware` traite `GET` comme méthode sûre, donc un `GET` inter-site (ex. `<img src=".../api/outputs/toggle?gpio=16&state=1">`) pouvait basculer un GPIO sur une session admin. Route restreinte à **POST** (aligné FFP3 ; l'UI `control-actions.js` émet déjà un POST + jeton CSRF).
- **Fuite d'information** : les endpoints temps réel publics (`AbstractRealtimeApiController`) renvoyaient `detail => $e->getMessage()` en 500 (texte d'exception SQL exposé). Message générique désormais ; détail journalisé côté serveur uniquement.
- **Perte de mesure** : `mail`/`mailNotif` reçus du firmware n'étaient pas tronqués (N3PP/MSP1), contrairement à FFP3 (255). Une valeur trop longue faisait échouer l'INSERT → 500 → **toute la ligne de mesure perdue**. Troncature à 255 sur les deux champs (`sanitizeFirmwareEmail` + nouveau `sanitizeFirmwareMailNotif`).
- **Parité auth heartbeat** : `LegacyHeartbeatHandler` ignorait `HMAC_STRICT_MODE` (heartbeat restait laxiste même quand `/post-data` était en mode strict). Le mode strict rejette désormais l'absence de signature HMAC, comme `HmacAuthTrait`.

## [6.3.2] - 2026-06-29

### Correctif - Erreur 500 sur /meteo et /serre (filtre Twig `localdt`)
- **Symptôme** : `GET /meteo` et `GET /serre` renvoyaient une erreur 500 après le déploiement de l'affichage Casablanca (6.3.0). `/aquaponie` restait fonctionnelle.
- **Cause** : le filtre Twig `localdt` (`DisplayTime::toDisplay`) n'acceptait que des chaînes, alors que `AbstractDataController` (MSP1/N3PP) passe `start_date`/`end_date` en `DateTimeImmutable`. PHP levait une `TypeError` au rendu du template. Aquaponie passait des chaînes → pas d'erreur.
- **Correctif** : `DisplayTime::toDisplay()` accepte désormais `string|DateTimeInterface|null` ; le filtre Twig tolère les deux types.
- **Tests** : `DisplayTimeTest` couvre le cas `DateTimeImmutable`.

## [6.3.1] - 2026-06-29

### Durcissement - Verrouillage du fuseau de session MySQL (heure serveur garantie)
- **Problème** : la connexion PDO (`App\Config\Database`) ne fixait pas `time_zone` ; la session MySQL valait donc souvent `SYSTEM` (dépendant de l'OS du serveur DB). Les horodatages écrits par MySQL (`reading_time`, `last_request` via `CURRENT_TIMESTAMP`/`NOW()`) reposaient sur une hypothèse non garantie (« le serveur DB est à l'heure de Paris »), fragile en cas de migration d'hébergement.
- **Correctif** : la connexion force désormais `SET time_zone = '<offset>'` (via `MYSQL_ATTR_INIT_COMMAND`), où `<offset>` est l'offset UTC courant d'`APP_TIMEZONE` (ex. `+02:00` en été, `+01:00` en hiver). Recalculé à chaque connexion → correct été comme hiver (DST), sans dépendre des tables de fuseaux MySQL. Repli prudent `+00:00` si le fuseau est invalide.
- **Impact** : aucun changement sur un hébergement déjà à l'heure de Paris (cas actuel) ; rend l'hypothèse explicite et corrige les hébergements dont l'OS serait en UTC ou autre. Complète l'affichage Casablanca (6.3.0).

## [6.3.0] - 2026-06-29

### Amélioration - Affichage de l'heure unifié en heure de Casablanca (cohérence des décalages)
- **Contexte** : le projet est physiquement à **Casablanca** mais les horodatages sont stockés en heure serveur (`APP_TIMEZONE=Europe/Paris`, `NOW()`/`CURRENT_TIMESTAMP`). L'UI mélangeait deux conventions : les graphiques Highcharts et les stats temps réel affichaient correctement l'heure de **Casablanca**, tandis que les en-têtes de période, les champs `datetime-local`, la « dernière réception » du live et le `last_request` des boards affichaient l'heure de **Paris** (décalage **+1 h en été**, nul en hiver — d'où un bug invisible la moitié de l'année).
- **Correctif (centralisé)** :
  - Nouveau `App\Util\DisplayTime` : `toDisplay()` (serveur→Casablanca) et `toServer()` (Casablanca→serveur), source unique du fuseau d'affichage (`Africa/Casablanca`).
  - Nouveau filtre Twig `localdt` (enregistré dans `TemplateRenderer`) : tous les `start_date|date(...)`/`end_date|date(...)` (en-têtes de synthèse, périodes, champs `datetime-local`) des pages aquaponie, MSP1, N3PP, données génériques, marées et PGL passent à `|localdt(...)` → affichage en heure de Casablanca.
  - `DateRangeExtractor` : les plages saisies (en heure de Casablanca, via `setPeriod`/`datetime-local`) sont reconverties en heure serveur avant le requêtage SQL → la fenêtre interrogée n'est plus décalée d'1 h.
  - `BoardRepository::formatTimestamp` : `last_request` affiché en heure de Casablanca.
  - API temps réel `system/health` : nouveau champ `last_reading_ts` (epoch Unix) ; `realtime-updater.js` formate la « dernière réception » en heure de Casablanca via `Intl` (robuste, sans dépendance moment, gère le DST) sur toutes les pages (y compris `control`/`dashboard` qui ne chargent pas moment-timezone).
- **Tests** : nouveau `DisplayTimeTest` (conversions été/hiver, round-trip, formats, valeurs nulles) ; `BoardRepositoryTest` mis à jour pour l'affichage Casablanca.
- **Note** : `reading_time` reste écrit par MySQL (`CURRENT_TIMESTAMP`) en heure de session (souvent `SYSTEM`) ; la connexion PDO ne verrouille pas `time_zone`. La justesse repose donc sur l'OS du serveur DB (= Paris aujourd'hui, confirmé via `SELECT @@session.time_zone, NOW();`). À vérifier après toute migration d'hébergement (cf. `docs/TIMEZONE_MANAGEMENT.md`).
## [6.2.6] - 2026-06-29

### Ajout - Capteurs heartbeat PGL (post-data)
- **API PGL** : extension `PglPostDataController` et `PglHeartbeatController` pour champs capteurs additionnels ; migration `2026_06_pgl_heartbeat_sensors.sql` ; tests PHPUnit associés.

## [6.2.5] - 2026-06-29

### Correctif - GET `outputs_state` caméra FFP3 (301 Apache sur `/ffp3/*`)
- **Symptôme** : firmware `uploadphotosserver` env `ffp3` recevait HTTP 301 sur `GET /ffp3/ffp3gallery/uploadphotoserver-outputs-action.php` (page HTML « Moved Permanently ») alors que le `POST` version sur le même préfixe passait (rewrite interne POST).
- **Cause** : `.htaccess` racine — GET `/ffp3/*` → 301 vers `/*` ; POST `/ffp3/*` → rewrite interne sans redirection.
- **Correctif** : exception GET pour `uploadphotoserver-outputs-action.php` (rewrite interne, comme POST) ; rétrocompatibilité firmwares encore sur l’ancien chemin.
- **Firmware** : chemins canoniques `/ffp3gallery/...` sans préfixe `/ffp3/` (`uploadphotosserver` v2.43).

## [6.2.4] - 2026-06-27

### Correctif - CSP bloquant la feuille de style Google Fonts + avertissement Highcharts #15 (potager)
- **CSP / Google Fonts** : la `Content-Security-Policy` par défaut (`SecurityHeadersMiddleware`) n'autorisait que `style-src 'self' 'unsafe-inline'` et `font-src 'self' data:`, ce qui bloquait la feuille de style Google Fonts (`https://fonts.googleapis.com/css2?...`) chargée par `layout.twig` (erreur navigateur « Loading the stylesheet ... violates the following Content Security Policy directive »). Ajout de `https://fonts.googleapis.com` à `style-src` et de `https://fonts.gstatic.com` (fichiers de police) à `font-src`. La directive `SECURITY_CSP` (`.env`) reste prioritaire ; le `.env.example` rappelle les origines à conserver en cas d'override.
- **Highcharts #15 (pages données N3PP / MSP1)** : `AbstractDataController` appliquait `array_reverse()` aux lectures avant `ChartDataService::prepareGenericSeries()`, alors que `AbstractSensorRepository::fetchBetween()` les renvoie déjà en ordre chronologique (ASC) et que `prepareGenericSeries()` préserve l'ordre. Résultat : timestamps décroissants transmis à Highstock → avertissement #15 (« data not sorted in ascending X order ») sur la page de données du potager (et de la station météo). Suppression du `array_reverse()` superflu : l'axe X redevient strictement croissant.
- **Tests** : `SecurityHeadersMiddlewareTest` couvre désormais les origines Google Fonts (`style-src`/`font-src`) ; nouveau `N3ppDataControllerTest` garde-fou sur l'ordre croissant des timestamps transmis au template (anti-régression Highcharts #15).

## [6.2.3] - 2026-06-27

### Correctif - Token CSRF manquant sur les interrupteurs de contrôle (mise en veille, etc.) + durcissement du système de mailing
- **Symptôme** : sur `/serre-control` (et `/meteo-control`), basculer un interrupteur — notamment la **mise en veille** (WakeUp), le mode servo ou l'éco d'énergie — échouait avec « Token CSRF invalide ou manquant » (403). Les commandes à distance étaient refusées de manière générale dès qu'on agissait via un interrupteur.
- **Cause racine** : la fonction JS `saveParamSwitch()` (partagée par les pages de contrôle) faisait un `POST .../parameters` **sans** l'en-tête `X-CSRF-Token`, alors que cet endpoint est protégé par `CsrfMiddleware` pour les sessions cookie. Les autres écritures (toggles via `control-actions.js`, champs texte via `control-auto-save.js`) envoyaient déjà le token ; seuls les interrupteurs ne le faisaient pas. Même bug dans la version galerie de `saveParamSwitch()`.
- **Correctif (front)** :
  - `templates/partials/_control_init_js.twig` (MSP1/N3PP) et `templates/gallery_control.twig` : `saveParamSwitch()` envoie désormais l'en-tête `X-CSRF-Token` (lu depuis `<meta name="csrf-token">`).
  - `public/assets/js/notification-policy.js` (nouveau système de mailing) : envoie l'en-tête `X-CSRF-Token` **et** propage le `?token=` de l'URL (parité avec les autres écritures), corrigeant aussi l'échec d'authentification (401) en accès par token.
- **Durcissement (back)** : l'endpoint `.../notification-policy` (sauvegarde de la politique de notifications) était authentifié par session mais **absent** de la liste CSRF → faille CSRF. Ajout du motif `#/api/outputs[0-9]*(-test)?/notification-policy$#` à `CsrfMiddleware`. Le mailing reste fonctionnel (la politique enregistrée est bien relue et respectée par `NotificationService` / `NotificationPolicyResolver`).
- **Audit** : les pages FFP3 (`/aquaponie-control`) étaient déjà correctes (toggles + auto-save envoient le token). Aucune autre page (PGL) concernée.
- **Tests** : `tests/Middleware/CsrfMiddlewareTest.php` étendu (protection des endpoints `notification-policy` + passage avec token valide).

## [6.2.2] - 2026-06-27

### Correctif - Erreur 500 sur /meteo-control (et /serre-control)
- **Symptôme** : `GET /meteo-control` (station météo MSP1) renvoyait une **erreur 500**. La page `/serre-control` (N3PP) était touchée de la même façon.
- **Cause racine** : la whitelist `App\Util\TableValidator::OUTPUT_TABLES` ne contenait que les tables FFP3. Au chargement de la page de contrôle, `MspOutputController::buildControlPageData()` appelle `notificationPolicyTwigData()` → `NotificationPolicyRepository::ensurePolicyRows()` → `validateTable()` → `validateOutputsTable('msp1Outputs')`, qui levait une `InvalidArgumentException` (`msp1Outputs` absent de la whitelist). Cet appel n'étant pas protégé par le `try/catch` de `buildControlPageData()`, l'exception remontait jusqu'à `AbstractOutputController::showControlPage()` → 500. Même chemin pour N3PP (`n3ppOutputs`).
- **Correctif** : ajout des tables d'outputs MSP1 et N3PP (`msp1Outputs`, `msp1OutputsTest`, `n3ppOutputs`, `n3ppOutputsTest`) à la whitelist `OUTPUT_TABLES`. La sauvegarde de la politique de notifications de ces familles fonctionne désormais également (même validation).
- **Tests** : nouveau `tests/Util/TableValidatorTest.php` (tables autorisées FFP3/MSP1/N3PP + rejet des noms inconnus/injection).

## [6.2.1] - 2026-06-27

### Correctif - Fichier VERSION malformé après merge
- Le merge de la PR #52 a résolu un conflit sur `VERSION` en **conservant les deux lignes** (`6.2.0` issu de #52 et `6.0.1` issu de #51), produisant un fichier `VERSION` à deux lignes. `App\Config\Version::get()` applique `trim()` mais pas sur le saut de ligne interne → la version exposée devenait `6.2.0\n6.0.1` (affichée `v6.2.0\n6.0.1` sur les pages).
- `VERSION` ramené à une seule valeur propre. Aucune modification de code applicatif.

## [6.2.0] - 2026-06-27

### Fonctionnalité - Horodatage de capture des photos de galerie (mode offline) + classement N-first
- **Problème** : le serveur horodatait chaque photo avec l'**heure de réception** (`date('Y-m-d_H-i-s')`), et ce nom de fichier sert de clé de tri et d'heure affichée. Conséquence du mode offline (v6.1.0) : une photo capturée hors-ligne et drainée plus tard était classée/datée à l'heure d'upload, pas de capture.
- **Nouveau nom de fichier** : `<seq10>_<Y-m-d_H-i-s>_<hex>.jpg` quand le firmware fournit les en-têtes, sinon legacy `<Y-m-d_H-i-s>_<hex>.jpg`.
  - `X-Capture-Seq` : compteur monotone du firmware, placé **en tête** (zéro-paddé sur 10) → **classement robuste même si l'heure est fausse/inconnue**.
  - `X-Captured-At` : heure de **capture** (format `Y-m-d_H-i-s`, heure locale appareil), validée + bornée (2020–2100) ; utilisée pour le segment date à la place de l'heure de réception. Fallback réception si absente/invalide.
- **`GalleryUploadController`** : lecture/validation des en-têtes (`buildFilename` / `resolveCaptureDate` / `resolveCaptureSeq`).
- **`GalleryViewController`** : `extractTimestampFromFilename` tolère le préfixe `<N>_` ; nouveau tri `sortNewestFirst` (par compteur décroissant, N-first avant legacy) en remplacement du `rsort` brut → ordre de capture respecté, transition douce ancien/nouveau format sans renommage.
- **Compat** : rétro-compatible (sans en-têtes = comportement historique) ; aucune migration des photos existantes requise. Contrat couplé au firmware uploadphotosserver ≥ 2.41.

## [6.1.0] - 2026-06-26

### Fonctionnalité - Synchronisation hors-ligne des galeries photo (uploadphotosserver)
- **Contexte** : renforcement du mode hors-ligne des firmwares ESP32-CAM (msp1/n3pp/ffp3). La carte SD de la caméra sert de file d'attente locale ; au retour du WiFi, le firmware pousse au serveur les photos qui n'y sont pas encore. Côté serveur : indicateur de connexion, jauge de progression (X/Y) et mail récapitulatif de fin de transfert.
- **Nouveau contrat firmware ↔ serveur (sessions de sync)** :
  - `POST .../sync/start` (auth `api_key` device) : ouvre une session en annonçant `total` photos en attente ; renvoie l'identifiant `session`.
  - `POST upload.php` avec en-tête `X-Sync-Session: <id>` : chaque photo reçue incrémente le compteur de la session (y compris les mises en corbeille auto, code 202).
  - `POST .../sync/finish` (auth `api_key` device) : clôture la session (`sent`/`failed`/`bytes`), déclenche le mail récap.
  - `GET .../sync/status` (auth utilisateur) : état JSON pour l'indicateur + la jauge (poll navigateur).
  - Routes unifiées `/gallery/{slug}/api/sync/*` + alias legacy `.php` par cible (compat firmware).
- **Stockage** : nouvelle table `gallerySyncSessions` (migration `migrations/CREATE_GALLERY_SYNC_SESSIONS_TABLE.sql`), une ligne par session, idempotente sur `(slug, device_session)`. Accès via `GallerySyncRepository`.
- **Mail récap** : `NotificationService::sendGalleryTransferReport()` — envoi immédiat (jamais en digest), catégorie **Camera**, sévérité P3/Info si complet, P2/Alerte en cas d'échecs/transfert incomplet ; anti-spam par session. Reste soumis à la politique de notification de la famille `GALLERY_*`.
- **UI** : page de contrôle de galerie (`/gallery/{slug}/control`) enrichie d'un panneau « Transfert hors-ligne » (point de connexion + jauge X/Y + compteur d'échecs), rafraîchi par poll (`gallery_control.twig`).
- **Config** : `GALLERY_SYNC_ONLINE_WINDOW_SECONDS` (défaut 1500 s) pour la fenêtre « en ligne ».
## [6.0.1] - 2026-06-25

### Correctif - Tests obsolètes et défaut `sleepTime` galerie (suites de la politique de notifications v5.9.1)
- **Régression `GalleryControlRepository`** : la refonte v5.9.1 avait collapsé les défauts par paramètre en un `'0'` générique, perdant `sleepTime → '600'` (défaut firmware FreqWakeSec). Rétabli via une table `PARAM_DEFAULTS` explicite — la page contrôle galerie réaffiche 600 s quand le paramètre est absent en base.
- **Tests de caractérisation one-shot** mis à jour pour le contrat « GPIO 108/109 server-only MSP/N3PP » introduit en v5.9.1 (`notifMode` / `notifCategories`, exclus des réponses firmware) :
  - `MspOutputRepositoryTest::testGetStateForFirmwareAcksOneShotGpio` : utilise le GPIO **110** (reset, one-shot non server-only) au lieu de 108.
  - `OutputFirmwareStateTest` : le double générique surcharge `getServerOnlyGpios()` → `[]` pour tester le mécanisme one-shot lui-même (GPIO 108) sans la politique de notifications.
- Ces 4 tests échouaient déjà sur `master` (sans rapport avec le nourrissage) ; la CI Unit repasse au vert.

## [6.0.0] - 2026-06-25

### Changement de contrat (BREAKING) - Nourrissage manuel : compteur monotone simple et robuste
- **Problème** : le nourrissage manuel (v5.10.x) reposait sur un front montant 0→1 détecté par le firmware sur un *niveau* sondé toutes les 6 s. Pour fabriquer ce front, le navigateur enchaînait `reset(0)` → pause 800 ms → `trigger(1)`, puis attendait l'acquittement (retour à 0) avec timeout 45 s ; le firmware renvoyait un POST de reset, protégé par une fenêtre de priorité de 20 s. Beaucoup de pièces mobiles → flags bloqués à `1`, commandes perdues, faux « Timeout ».
- **Nouveau contrat « compteur monotone »** (aligné firmware ffp5cs **15.0**) :
  - Le `state` des GPIO **108** (`bouffePetits`) / **109** (`bouffeGros`) est désormais un **entier croissant** = nombre total de repas demandés sur le canal. Le serveur ne le remet **jamais** à zéro.
  - `POST /api/outputs*/trigger-feed` prend `{ id, gpio }` (plus de `step`) et fait simplement `state = state + 1` ; réponse `{ success, gpio, counter, feed_cmd_id }`. Cliquer N fois = nourrir N fois.
  - Le firmware mémorise son propre compteur exécuté en NVS et rattrape l'écart (un repas par poll, plafonné à 5 côté firmware pour la sécurité des poissons). Web n'écrit que le compteur, le firmware ne l'écrit jamais → **aucune course bidirectionnelle**, robuste aux reboots et aux polls manqués.
- **Sécurité allégée (assumé)** : suppression de l'acquittement firmware (`ack_command` nourrissage → no-op défensif), de la séquence reset/trigger, du front 0→1 et de la fenêtre de priorité 20 s sur 108/109. Le bouton web reste protégé (session + CSRF) ; le GET d'état firmware reste public.
- **`StateNormalizer`** : 108/109 retirés des GPIO booléens (préservés en entier, plus de réduction 0/1) ; 110 (reset) reste booléen.
- **`PostDataController` / `OutputRepository`** : le POST firmware n'écrit plus 108/109 (ni via `configSynced`, ni via ack) — sinon les repas en attente seraient effacés.
- **UI contrôle** (`control.twig`, `control-actions.js`, `control-sync.js`) : bouton **« Nourrir »** à impulsion unique (un seul POST), toast `Repas demandé (#N)`, affichage du compteur ; suppression de la timeline live, du chronomètre, des phases d'acquittement, du timeout 45 s et du polling accéléré.
- **Docs** : `docs/SYNCHRONISATION_BIDIRECTIONNELLE.md` et `docs/ENDPOINTS_ESP32_SERVEUR.md` mis à jour (section nourrissage = compteur monotone).

## [5.10.1] - 2026-06-24

### Amélioration - Suivi en direct du nourrissage manuel (page contrôle FFP3)
- **Panneau live** par sortie (GPIO 108/109) : statut, chronomètre, timeline horodatée (reset → impulsion → lecture ESP32 → trace capteur → acquittement).
- **`control-sync.js`** : polling accéléré (~2 s) pendant un cycle en cours ; notification unifiée `onFeedStatesPolled` (GPIO + `dataStates`).
- **`control-actions.js`** : détection fine des phases (lecture commande, distribution enregistrée, ACK GPIO→0) ; correction faux acquittement prématuré.

## [5.10.0] - 2026-06-24

### Ajout - Nourrissage manuel FFP3 : bouton impulsion, suivi UI et traçabilité
- **Page contrôle aquaponie** : les interrupteurs GPIO 108/109 sont remplacés par un bouton **« Nourrir »** (impulsion, plus un état ON/OFF trompeur).
- **`POST /api/outputs*/trigger-feed`** : étapes `reset` (GPIO→0) puis `trigger` (GPIO→1) ; génération d'un **`feed_cmd_id`** journalisé dans `[control-audit]`.
- **`control-actions.js` / `control-sync.js`** : statuts `En attente ESP32…`, `Exécuté` (GPIO repasse à 0 au poll), `Timeout — réessayer` (~45 s).
- **`docs/SYNCHRONISATION_BIDIRECTIONNELLE.md`** : section **Nourrissage manuel** — différences FFP3 (edge firmware) vs MSP/N3PP (ack au GET, GPIO homonymes).

## [5.9.1] - 2026-06-24

### Correctif - Migration GPIO politique notifications (prod)
- **`migrations/2026_06_notification_policy_gpio.sql`** : retrait de la colonne `description` (absente du schéma prod `ffp3Outputs`) ; INSERT explicites sans `SELECT *` pour les tables test.

## [5.9.0] - 2026-06-24

### Ajout - Politique de notifications configurable par page de contrôle
- **Pages contrôle** (FFP3, MSP1, N3PP, galeries) : remplacement de l'interrupteur booléen par un **menu à choix multiples** (Aucun / Important / Partiel / Complet) et des **cases à cocher par catégorie** d'alerte.
- **Couplage firmware + serveur** : le mode « Aucun » coupe `mailNotif` côté ESP32 ; les autres modes l'activent et appliquent `NOTIF_MODE` équivalent côté serveur.
- **`NotificationPolicyResolver`** : politique par famille (BDD, GPIO server-only 124-125 FFP3 / 108-109 MSP-N3PP / 107-108 galeries) avec repli sur `.env` global.
- **API** : `POST …/api/outputs/notification-policy` (auth requise).
- **Migration** : `migrations/2026_06_notification_policy_gpio.sql` ; seed Docker aligné.

## [5.8.0] - 2026-06-24

### Ajout - GPIO 117 : sélecteur 3 modes de pilotage de la pompe aquarium
- **Auto / Forcer ON / Forcer OFF** (encodage `0` / `1` / `2`, rétro-compatible : 0 et 1 inchangés).
  - **Forcer OFF** (mode maintenance) : le serveur épingle GPIO 16 à 0 à chaque POST, exactement
    comme Forcer ON épingle 16 à 1. **Aucune modification firmware** : la pompe aquarium suit
    strictement le GPIO 16 du serveur (vérifié — pas de logique autonome côté ESP32).
- **`StateNormalizer`** : GPIO 117 traité en tri-état (0/1/2) au lieu de booléen.
- **`OutputRepository::getAquariumPumpForceMode()`** + `syncStatesFromSensorData` : épinglage 16=1
  (ON) / 16=0 (OFF) / écho `etatPompeAqua` (Auto).
- **`OutputService::updatePumpForceMode()`** ; **`OutputController`** : toggle 117 accepte 0/1/2,
  blocage symétrique transparent (Forcer ON bloque l'arrêt, Forcer OFF bloque le démarrage).
- **`control.twig`** : sélecteur déroulant ; **`control-actions.js` / `control-sync.js`** : envoi du
  mode + reflet du mode serveur au polling.

> ⚠️ À valider sur l'environnement **TEST** (firmware réel) avant bascule prod.

### Correctif - Arrêt pompe aquarium « rejeté » : transparence du forçage GPIO 117
- **`OutputController::toggleOutput`** : quand le forçage « pompe aquarium ON » (GPIO 117) est
  actif, une demande d'arrêt (GPIO 16 → 0) ne renvoie plus un faux « Commande envoyée ». La
  réponse JSON porte désormais `blocked: true` + `message` explicite ; l'audit trace la raison.
- **`public/assets/js/control-actions.js`** : affiche un avertissement clair (toast) au lieu d'un
  succès trompeur lorsque le serveur signale `blocked`.

### Correctif - Nourrissage manuel non pris : handshake d'acquittement fermé côté serveur
- **`PostDataController`** : les POST d'acquittement firmware (`ack_command=bouffePetits`/`bouffeGros`,
  `sendCommandAck`) remettent immédiatement le flag GPIO 108/109 à 0 (priorité 0, hors fenêtre de
  protection web), sans attendre le POST périodique `configSynced`. Le firmware déclenche sur front
  montant 0→1 et dépend du serveur pour revoir un 0 : sans ce reset, le flag pouvait rester à 1
  (cooldown long voire blocage) et les commandes de nourrissage manuel n'étaient plus prises.
- Aucun changement firmware requis : le serveur exploite un signal déjà émis par FFP5CS.

> ⚠️ À valider sur l'environnement **TEST** (firmware réel) avant bascule prod.

### Correctif - Purge des lignes fantômes/doublons GPIO + contrainte anti-récidive
- **`migrations/FIX_GPIO16_NULL_DUPLICATES_2026_06.sql`** : migration idempotente qui
  (1) sauvegarde la table, (2) supprime les lignes `ffp3Outputs*` sans nom (fantômes),
  (3) déduplique en conservant une ligne par `gpio`, (4) ajoute `UNIQUE(gpio)`.
- **Contexte** : la prod présentait ~403 lignes fantômes `gpio=16` (`name`/`board` NULL,
  `state='1'`, toutes datées 2025-10-16) issues de l'ancien `PumpService`
  (`INSERT ... ON DUPLICATE KEY UPDATE` sans contrainte UNIQUE → un INSERT par écriture).
  La fuite est déjà stoppée depuis v11.38 (PumpService en UPDATE seul) ; ce script purge
  le résidu et empêche toute récidive via la contrainte `UNIQUE(gpio)`.
- **`migrations/README.md`** : entrée ajoutée dans la checklist prod.

## [5.7.0] - 2026-06-24

### Ajout - Supervision « appareil silencieux » (heartbeat) généralisée à toutes les familles
- **Avant** : seul FFP3 alertait quand un appareil cessait d'émettre (via `SystemHealthService`, sur la table de données). N3PP et MSP1 n'étaient pas couverts.
- **`src/Repository/HeartbeatMonitorRepository`** : lecture transverse de la dernière date de heartbeat (`MAX(reading_time)`) d'une table donnée, avec **whitelist stricte** de toutes les tables heartbeat (FFP3 + N3PP + MSP1, variantes de test incluses) — garde-fou anti-injection (le nom vient de `TableConfig`).
- **`src/Service/DeviceHealthService`** : logique **paramétrique par famille** (factorisée, non dupliquée). Interroge les tables `ffp3Heartbeat` / `n3ppHeartbeat` / `msp1Heartbeat` (résolues via `TableConfig::getHeartbeatTable()` / `getN3ppHeartbeatTable()` / `getMspHeartbeatTable()`). Si le dernier battement dépasse le seuil d'inactivité, route une alerte **P1 / Disponibilité** via `NotificationService::sendAlert()`.
  - **Anti-spam** : une clé de throttle par famille (`heartbeat:offline:<family>`) ⇒ l'`AlertThrottler` dé-duplique, jamais de spam à chaque cycle CRON.
  - **Anti-bruit** : une table sans aucun heartbeat (famille non déployée) est ignorée ; on n'alerte que sur un historique devenu obsolète. Lecture en échec = fail-safe (log, pas d'alerte).
  - Seuil configurable via `HEARTBEAT_OFFLINE_THRESHOLD_SECONDS` (défaut 3600 s).
- **`CronOrchestrator`** : `DeviceHealthService::checkAllFamilies()` câblé dans les tâches horaires (exécuté à chaque cycle dû), routant via le `NotificationService` (transport SMTP/digest de la 5.6.0). Câblage explicite dans `config/dependencies.php`.
- **Tests** : `DeviceHealthServiceTest` (silencieux/en ligne/jamais vu, 3 familles, fail-safe, seuil env) + `HeartbeatMonitorRepositoryTest` (lecture SQLite, whitelist) ; `CronOrchestratorTest` aligné sur la nouvelle dépendance.

## [5.6.0] - 2026-06-24

### Ajout - Transport e-mail fiable (SMTP via symfony/mailer) + e-mails HTML Twig + digest P3/P4
- **`src/Notification/MailTransport`** : abstraction de transport e-mail (découple `NotificationService` du mécanisme d'envoi).
  - `SymfonyMailTransport` : envoi SMTP via **symfony/mailer** (DSN issu de l'environnement), corps multipart HTML + texte ; échec capturé et journalisé.
  - `NativeMailTransport` : **repli gracieux** sur la fonction PHP `mail()` (multipart) quand aucun SMTP n'est configuré — dev / CI / hôtes mutualisés continuent de fonctionner.
  - `MailTransportFactory::fromEnv()` : choisit le transport (SMTP si `SMTP_DSN` ou `SMTP_HOST…`, sinon `mail()`) et reconstruit un DSN depuis `SMTP_HOST/PORT/USER/PASS/ENCRYPTION` (identifiants percent-encodés, jamais loggés).
- **E-mails HTML via Twig** : `EmailRenderer` rend `templates/emails/alert.html.twig` (alerte) et `templates/emails/digest.html.twig` (synthèse) avec **repli texte brut**, en remplacement de la concaténation de chaînes.
- **Digest des alertes de faible sévérité (P3/P4)** : `NotificationDigest` (interface `DigestQueue`) accumule les alertes mineures issues de `sendAlert()` dans la table auto-créée `notification_digest`, puis `NotificationService::flushDigest()` envoie **un unique e-mail groupé** (déclenché sur le tick horaire CRON). Les **P1/P2 restent immédiates**. Repli en envoi direct si la file est indisponible.
- **`NotificationService`** : refactor du transport (plus de `mail()` direct), API publique conservée (`sendAlert`, `sendCustomAlert`, `notify*`) ; nouvelle méthode `flushDigest()`. Dépendances injectables (transport, renderer, digest) pour la testabilité.
- **`CronOrchestrator`** : appel de `flushDigest()` dans les tâches horaires.
- **`.env.example`** : documentation des variables `SMTP_DSN` / `SMTP_HOST` / `SMTP_PORT` / `SMTP_USER` / `SMTP_PASS` / `SMTP_ENCRYPTION` (repli `mail()` si absentes).
- **`config/dependencies.php`** : câblage explicite du transport (via factory), du renderer et de la file de synthèse.
- **Dépendance** : ajout de `symfony/mailer:^6.4` (LTS, PHP 8.1+) — `composer audit` reste propre.
- **Tests** : `tests/Notification/` (`MailTransportFactoryTest`, `NativeMailTransportTest`, `EmailRendererTest`, doubles `FakeMailTransport` / `FakeDigestQueue`) ; `NotificationServiceTest` réécrit sur transport factice (rendu HTML/texte, routage digest, flush groupé).

## [5.5.0] - 2026-06-24

### Ajout - Système de notifications par sévérité + mode de verbosité configurable (Phase 0)
- **`src/Notification/`** : nouveau socle de notification.
  - `Severity` (P1 Critique / P2 Alerte / P3 Info / P4 Diagnostic) avec code, priorité et cooldown anti-spam par défaut (P1 = 15 min, P2 = 1 h, P3 = 6 h, P4 = 24 h).
  - `NotificationCategory` (domaines : hydraulic, energy, environment, feeding, availability, lifecycle, camera, system).
  - `NotificationMode` (`none` / `important` / `partial` / `full`) : seuil de verbosité par sévérité.
  - `NotificationPolicy` : combine le mode et les catégories coupées ; construite depuis `NOTIF_MODE` + `NOTIF_DISABLED_CATEGORIES`.
  - `AlertThrottler` : anti-spam transversal + **historique unifié** (table auto-créée `notification_log`), généralise le cooldown de `ErrorAlertService` à toutes les alertes (fail-open si base indisponible).
- **`NotificationService`** : chaque envoi passe désormais par la politique (mode + catégorie) puis l'anti-spam ; sujets préfixés `[FAMILLE][Pn]` (tri/filtre côté boîte mail). Nouvelle méthode `sendAlert(severity, category, family, subject, message, throttleKey)`. API existante conservée.
- **Correctif anti-spam CRON** : les alertes « niveau d'eau bas » (`ffp3:water-low`) et « problème de marées » (`ffp3:tide-problem`) étaient envoyées **à chaque passe CRON (toutes les 5 min)** tant que la cause persistait → désormais throttlées (cooldown P1 = 15 min). Idem pour « hors ligne » et « aucune donnée capteur ».
- **`.env.example`** : ajout de `NOTIF_MODE` (défaut recommandé `important`) et `NOTIF_DISABLED_CATEGORIES` ; suppression de la variable morte `ALERT_EMAIL`.
- **`config/dependencies.php`** : câblage explicite de `NotificationService` (politique depuis l'env + throttler).
- **Tests** : `tests/Notification/` (Severity, NotificationMode, NotificationPolicy, AlertThrottler) + `NotificationServiceTest` étendu (modes, catégories coupées, anti-spam). `CronOrchestratorTest` aligné sur `sendAlert`.

## [5.4.2] - 2026-06-24

### Correctif - Auto-création outputs FFP3 résistante aux requêtes concurrentes
- **`OutputRepository`** : les violations de doublon attendues pendant l'INSERT concurrent des lignes GPIO 117 et 118-123 sont ignorées, ce qui évite un `500` et un rollback du POST capteur lors d'un premier déploiement multi-workers.
- **Tests** : garde-fou unitaire sur le doublon SQLSTATE `23000`, vérification de l'appel `ensureServoAngleRowsExist()` dans le flux POST FFP3 et budget JSON complet `outputs/state` sous 2048 o.

## [5.4.1] - 2026-06-24

### Vérifié - Contrat GPIO firmware↔serveur (angles servo 118-123)
- Cross-check de `GPIOMap::ALL_MAPPINGS` (`n3_firmwires`, `ffp5cs/include/gpio_mapping.h`) contre le contrat gelé `OutputSyncServiceTest::EXPECTED` : **27/27 entrées concordantes** (GPIO → `serverPostName` firmware == GPIO → propriété serveur), `MAPPING_COUNT` firmware = 27.
- Les six angles servo **118-123** sont bien présents dans `ALL_MAPPINGS` (`angleReposGros`, `angleDistribGros`, `angleInterGros`, `angleReposPetits`, `angleDistribPetits`, `angleInterPetits`) ; défauts firmware 88/140/45 (`GPIODefaults::SERVO_REST/FEED/INTER_ANGLE`) dans la plage `FeedingServoAngleValidator` 0–180.
- **GPIO 117** confirmé absent de `ALL_MAPPINGS` côté firmware (extension serveur uniquement) — cohérent avec `OutputSyncServiceTest::testGpio117IsNotInContract`.
- Lève le ⚠️ ouvert en 5.4.0 : le contrat firmware↔serveur sur les angles servo est désormais vérifié des deux côtés.

## [5.4.0] - 2026-06-24

### Modifié - Gestionnaire d'utilisateurs toujours actif + compte admin initial visible
- **`templates/partials/_nav.twig`** : lien permanent « Utilisateurs » dans la barre de navigation pour les administrateurs (`can_manage_users`). Le gestionnaire est désormais accessible en permanence, sans interrupteur.
- **`templates/supervision.twig`** : suppression de l'interrupteur d'affichage (`page-nav-toggle` `admin-users`) qui se remettait à 0 (état stocké en localStorage, par appareil) — la carte « Gestion des utilisateurs » reste présente.
- **`public/assets/js/page-nav-toggles.js`** : purge de la clé localStorage obsolète `admin-users` pour éviter un doublon dans le menu chez les utilisateurs ayant activé l'ancien toggle.
- **`UserService::ensureLegacyAdminMaterialized()`** : matérialise (de façon idempotente) le compte admin historique du `.env` (`ADMIN_USERNAME` / `ADMIN_PASSWORD_HASH`) dans la table `n3_users` s'il n'y figure pas — il apparaît et devient gérable dans le gestionnaire. Appelé depuis `UserAdminController::index()`.
- **`UserAdminController`** : `nav_active = 'users'` sur les pages de gestion (liste, création, édition) pour surligner l'entrée de navigation.
- Étape transitoire vers le retrait du système d'authentification mono-compte (`.env`) une fois le gestionnaire pleinement opérationnel.

### Correctif - Tests préexistants désynchronisés (feature angles servo v5.3.8-5.3.10)
- **`tests/Service/OutputSyncServiceTest`** : contrat GPIO canonique mis à jour avec les angles servo 118-123 (déjà présents dans `Ffp3GpioMap` et exposés au firmware via `getOutputsState()`) — comptage 21 → 27.
- **`tests/Controller/Ffp3PostDataControllerTest`** : le mock `OutputRepository` stubbe désormais `ensureServoAngleRowsExist()` (appelée dans `insertData()` depuis v5.3.10) — sans ce stub, la vraie méthode s'exécutait sans connexion PDO (constructeur désactivé) → 500.
- ✅ Côté contrat firmware↔serveur : **vérifié en 5.4.1** — `GPIOMap::ALL_MAPPINGS` (`n3_firmwires`) porte bien les GPIO 118-123 (27/27 entrées concordantes).

## [5.3.10] - 2026-06-23

### Correctif - Erreur 500 sur GET outputs/state et page contrôle (prod sans colonne `description`)
- **`ensureServoAngleRowsExist()`** : INSERT/UPDATE alignés sur GPIO 117 (`board`, `gpio`, `name`, `state` uniquement) — la prod n'a pas toujours la colonne `description` sur `ffp3Outputs*`.

## [5.3.9] - 2026-06-23

### Correctif - Auto-création des lignes GPIO 118-123 (angles servo) en BDD
- **`OutputRepository::ensureServoAngleRowsExist()`** : crée à la volée les six lignes `ffp3Outputs*` manquantes (comme GPIO 117), sans migration SQL manuelle.
- Appels au chargement page contrôle, GET état outputs, POST données et enregistrement des paramètres.
- **`tools/sql/migrate-gpio118-123-servo-angles-ffp3.sql`** : reste utilisable pour seed initial ou phpMyAdmin.

## [5.3.8] - 2026-06-23

### Ajout - Angles servo nourrissage FFP3 (GPIO 118-123)
- **`src/Config/Ffp3GpioMap.php`** : six paramètres `angleReposGros`, `angleDistribGros`, `angleInterGros`, `angleReposPetits`, `angleDistribPetits`, `angleInterPetits` (défauts 88/140/45).
- **`templates/control.twig`** : section « Angles servos » dans le bloc Nourrissage (auto-save existant).
- **`src/Util/FeedingServoAngleValidator.php`** : validation 0–180° à l'enregistrement des paramètres.
- **`tools/sql/migrate-gpio118-123-servo-angles-ffp3.sql`** : seed idempotent pour toutes les tables `ffp3Outputs*`.
- **`OutputController::getOutputsState()`** : exposition des GPIO 118–123 au firmware.

## [5.3.7] - 2026-06-23

### Sécurité - Protection des pages de contrôle (collision préfixes public/protected)
- **`src/Middleware/AuthGuardMiddleware.php`** : le middleware global ne s'appuie plus sur `public_paths` pour court-circuiter `protected_paths` — seuls les préfixes `protected_paths` exigent l'authentification (corrige l'accès anonyme à `/aquaponie-control`, `/meteo-control`, `/serre-control`, etc. lorsque le chemin commençait par un préfixe public `/aquaponie`, `/meteo` ou `/serre`). En mode `session`, `$applyAuth` redirige désormais vers `/login` si l'utilisateur n'est pas connecté (au lieu de ne vérifier que le rôle).
- **`config/routes_config.php`** : ajout de `/msp1-test/msp1control` et `/n3pp-test/n3ppcontrol` aux chemins protégés.
- **`src/Controller/AbstractOutputController.php`** : vérification d'authentification inline dans `showControlPage()` (alignement sur les galeries).
- **Tests** : `tests/Middleware/AuthGuardMiddlewareTest.php`, extension de `RoutesConfigSecurityTest` ; smoke `-RunNegativeAuthChecks` couvre les pages `*-control` MSP/N3PP test.

## [5.3.6] - 2026-06-22

### Correction - `LogService` compatible Monolog 2 et 3 (fatal `Class "Monolog\Level" not found`)
- **`src/Service/LogService.php`** : suppression de la dépendance directe à l'enum `Monolog\Level` (introduit seulement par Monolog 3). `parseLevel()` renvoie désormais un `int` basé sur les constantes `Monolog\Logger::DEBUG|INFO|WARNING|ERROR|CRITICAL`, présentes **à la fois dans Monolog 2 et 3** ; les méthodes `info()/warning()/error()/critical()` et la signature `log(int|string $level, …)` suivent. Comportement de log inchangé (mêmes niveaux, même format).
- **Contexte** : en production le `vendor/` déployé contenait encore Monolog 2, où la classe `Monolog\Level` n'existe pas, ce qui provoquait un `Fatal error: Uncaught Error: Class "Monolog\Level" not found` à l'instanciation de `LogService` (front-controller cassé). Le service est maintenant tolérant à la version de Monolog effectivement installée. ⚠️ Penser tout de même à `composer install` sur le serveur pour aligner `vendor/` sur `composer.lock` (Monolog 3.10).

## [5.3.5] - 2026-06-21

### Maintenabilité - Extraction d'un domaine de calcul de marée testable
- **`src/Domain/TideStatistics.php`** : nouvelle classe pure (aucune I/O, PDO ni `$_ENV`) regroupant les calculs statistiques sur les cycles de marée : `frequencyStats()` (fréquence + écart-type des fréquences), `marnageStats()` (marnage moyen + écart-type) et `aggregateSwings()` (agrégation positive/négative des deltas entre extrema).
- **`src/Service/TideCycleDetector.php`** : `computeFrequencyStats()`, `computeMarnageStats()` et la partie agrégation de `computeVariations()` **délèguent** désormais à `TideStatistics`. Aucun changement de comportement : mêmes clés de tableau, mêmes arrondis, signatures publiques inchangées ; l'algorithme zigzag/extrema reste la responsabilité du service.
- **Tests** : nouveau `tests/Domain/TideStatisticsTest.php` (12 cas, nominaux + limites : tableau vide, durée nulle, point unique, clés non séquentielles). Les tests existants du détecteur restent verts.

### Build - Migration Monolog 2 -> 3
- **`composer.json` / `composer.lock`** : `monolog/monolog` passe de `^2.9` à `^3` (2.11.0 → 3.10.0).
- **`src/Service/LogService.php`** (seul consommateur de Monolog) : adaptation à l'API Monolog 3 — `parseLevel()` renvoie l'enum `Monolog\Level` (`Level::Debug/Info/Warning/Error/Critical`) au lieu des constantes int `Logger::*` ; `log()` accepte `int|string|Level`. Comportement strictement conservé (mêmes niveaux mappés, même `LineFormatter`, même fichier et rotation `RotatingFileHandler`/`StreamHandler`). Tests de logging inchangés.

## [5.3.4] - 2026-06-21

### Maintenabilité - Activation de l'autowiring PHP-DI et purge des closures DI redondantes
- **`config/dependencies.php`** : suppression de **78** closures de fabrique manuelles purement redondantes (de 83 à 5 définitions). Toutes les classes dont le constructeur n'attend que des dépendances typées par des classes/interfaces résolvables (contrôleurs, services, repositories, middlewares) sont désormais instanciées par **autowiring** — ajouter une nouvelle classe « pure » ne nécessite plus aucune entrée dans ce fichier.
- **Entrées conservées (5)** : `PDO` (fabrique `Database::getConnection()`), `RoleAccessService` (lit `routes_config.php`), `RateLimiter` et `RateLimitMiddleware` (lisent des scalaires d'environnement), `TemplateRenderer` (chemin templates + flag cache), ainsi que `RestartPumpCommand` et `CronOrchestrator` dont les constructeurs à paramètres **tous optionnels** déclencheraient sinon un fallback `Database::getConnection()` (connexion MySQL réelle) au build.
- **`config/container.php`** : `useAutowiring(true)` rendu explicite (déjà le défaut PHP-DI 7) ; la compilation en production reste active et fonctionnelle avec l'autowiring.
- **Tests** : nouveau `tests/Config/ContainerWiringTest.php` (filet de sécurité) qui construit le vrai container (sans compilation, PDO remplacé par SQLite en mémoire) et résout tous les contrôleurs de `public/index.php` plus les services/repositories/middlewares/commandes clés ; échoue si une dépendance n'est plus autowirable. Comportement applicatif inchangé.

## [5.3.3] - 2026-06-21

### Correctif - apply-recent-migrations.php en production
- **Résumé** : ignore les requêtes SELECT de vérification des fichiers SQL et active PDO buffered query ; corrige l'erreur « Cannot execute queries while other unbuffered queries are active » après contrainte PGL déjà existante.

## [5.3.2] - 2026-06-21

### Ajout - Script migrations SQL récentes
- **`tools/apply-recent-migrations.php`** (wrappers `.sh` / `.ps1`) : enchaîne PGL `device_event_id`, table `n3_users`, GPIO 117 FFP3 et bootstrap admin ; options `--dry-run`, `--skip-bootstrap`.
- **`tools/sql/migrate-gpio117-ffp3.sql`** : insertion idempotente GPIO 117 prod/test.

## [5.3.1] - 2026-06-21

### Performance - Chargement des assets front
- **Compression HTTP** : ajout de `mod_deflate` (fallback) et `mod_brotli` (si disponible) dans les `.htaccess` racine et `public/` pour HTML/CSS/JS/JSON/SVG (CSS/JS maison réduits de ~70–80 % sur le réseau). Fonts `woff2` et images exclues.
- **Highcharts opt-in** : `layout_base.twig` ne charge plus systématiquement ~600 Ko de scripts Highcharts CDN en `<head>` bloquant (les pages admin n'affichant aucun graphe). Remplacé par un bloc `chart_libs` vide par défaut + partial `partials/_highcharts_libs.twig` (scripts en `defer`). FontAwesome basculé du CDN vers la copie locale.

### Modifié - Déduplication contrôleurs Msp/N3pp
- Nouvelles bases abstraites `AbstractDescriptionController` et `AbstractHeartbeatController` : la logique commune des contrôleurs MSP1/N3PP (Description, Heartbeat) n'est plus dupliquée ; les concrètes ne portent que leurs spécificités. Routes, DI et contrats firmware inchangés.
- Nouvelle base `AbstractHmacPostDataController` : factorise `validateAuth()` (HMAC + fallback clé API) et la normalisation de l'email firmware, jusqu'ici dupliquées dans `MspPostDataController`/`N3ppPostDataController`. Les contrôleurs `Data` restent par module (configuration spécifique : capteurs, graphes, libellés) et les repositories `Sensor` restent distincts (schémas de mesures différents) — déjà factorisés via `AbstractDataController`/`AbstractSensorRepository`.

### Tests
- Couverture unitaire des repositories `BoardRepository`, `HeartbeatRepository`, `MspOutputRepository` (dont acquittement one-shot GPIO 108/109/110), puis `SensorRepository`, `GalleryControlRepository`, `PglRepository`, `UserRepository` (whitelists colonnes/modules, transactions, vérification de mot de passe). +118 tests.

## [5.3.0] - 2026-06-19

### Ajout - Gestionnaire d'utilisateurs multi-comptes
- **Résumé** : table `n3_users`, authentification session via BDD (fallback `.env` temporaire), trois rôles (admin, opérateur, lecteur), page `/admin/users` accessible depuis `/supervision`, script `tools/bootstrap-admin-user.php` et migration SQL `tools/sql/migrate-n3-users.sql`.

## [5.2.9] - 2026-06-19

### Correctif - switch forçage pompe aquarium (GPIO 117) bloqué à ON
- **Résumé** : le toggle « Forcer pompe aquarium ON » persistait par `id` HTML ; un id obsolète renvoyait un faux succès (0 ligne mise à jour) puis le polling remettait le switch à 1. Désormais persistance par GPIO 117, `updateStateById`/`updateState` échouent si aucune ligne affectée, GET state ignore les lignes sans nom et fusionne les doublons booléens ; `control-sync.js` traite le GPIO 117 comme switch binaire.

## [5.2.8] - 2026-06-18

### Modifié
- **OTA** : publication `ffp5-wroom-prod` v14.15.

## [5.2.7] - 2026-06-18

### Modifié
- **OTA** : publication `ffp5-wroom-prod` v14.14 (déploiement canal prod après validation flash USB).

## [5.2.6] - 2026-06-18

### Modifié
- **OTA** : publication `ffp5-wroom-prod` v14.13 (correctif boot OTA prod reporté silencieusement).

## [5.2.5] - 2026-06-16

### Modifié
- **Doc API PGL** : `docs/ENDPOINTS_ESP32_SERVEUR.md` — format `events` avec `eventId`, réponse `last_acked_event_id`, note migration `device_event_id`.
- **Smoke test Docker** : `POST /pgl/post-data` avec payload firmware 0.2.x (`eventId`) et vérification JSON `last_acked_event_id`.

## [5.2.4] - 2026-06-16

### Ajout
- **Poissonglouton offline-sync** : endpoint `POST /pgl/post-data` supporte le nouveau champ `event_id` (7e champ dans le payload `events`). Insertion idempotente via `INSERT IGNORE` sur contrainte `UNIQUE(board, device_event_id)`. La réponse JSON inclut désormais `last_acked_event_id` pour permettre au firmware de faire avancer son curseur de rattrapage.
- **Migration SQL** : `migrations/2026_06_pgl_device_event_id.sql` — ajout colonne `device_event_id INT UNSIGNED` + contrainte unique sur `pglEvents` (à appliquer en production).

### Correctif
- **Galeries timelapse** : la plage par défaut et les raccourcis (6 h, 24 h, etc.) se terminent sur la dernière photo stockée, pas sur l’heure courante.
- **Galeries timelapse** : si la fenêtre par défaut est vide alors que des photos existent, affichage automatique de toute la plage disponible.
- **API** `/api/gallery/{slug}/latest` : expose aussi la photo la plus ancienne et le nombre total d’images.

## [5.2.3] - 2026-06-16

### Évolution
- **Poissonglouton** : page `/pgl` unifiée avec le pattern live (badge, panneau état, stat-cards, graphiques Highcharts).
- **Poissonglouton** : ajout d’un API temps réel standard `/pgl/api/realtime/*` pour l’UI polling.

## [5.2.2] - 2026-06-16

### Correctif
- **Poissonglouton** : retrait script maintenance temporaire (table `pglHeartbeat` appliquee en prod).

## [5.2.1] - 2026-06-16

### Correctif
- **Poissonglouton** : table `pglHeartbeat` créée en prod (maintenance 2026-06-16) — `/pgl/heartbeat` répond 200.
- **`.env.example`** : documentation `PGL_API_KEY` (alignement `secrets.h` firmware).

## [5.2.0] - 2026-06-12

### Évolution — consommation de l'aquarium d'après la courbe de tendance (cm/jour)

- **`MathUtils::linearRegression`** : ajustement d'une droite par moindres carrés (pente + ordonnée à l'origine), réutilisable.
- **`WaterBalanceService`** : nouvelle consommation de l'aquarium calculée sur la **courbe de tendance** du niveau `EauAquarium`. La pente de la régression (distance capteur → surface) est ramenée en **cm/jour** : une distance qui augmente correspond à une baisse du niveau, donc à une consommation. Champs ajoutés au bilan : `aquarium_consumption_per_day` (baisse en cm/jour, ≥ 0) et `aquarium_trend_slope_per_day` (pente signée). La « Consommation moyenne » par événement existante est conservée.
- **Templates aquaponie (`aquaponie.twig`, `aquaponie_alt.twig`)** : nouvelle ligne « Consommation (tendance) » exprimée en cm/jour dans la carte Cycles de marée.
- **Tests** : `MathUtilsTest` (régression linéaire) et cas de dérive nette dans `WaterBalanceServiceTest`.

## [5.1.16] - 2026-06-11

### Correctif — détection des marées assouplie (hystérésis cumulée) et stats du cycle

- **`TideCycleDetector`** : le seuil de 2 cm n'est plus appliqué aux deltas entre lectures consécutives mais en écart cumulé depuis le dernier extrême (zigzag). Les marées lentes (faible variation par lecture, grande amplitude totale) sont désormais détectées — auparavant seules les marées rapides « extrêmes » franchissaient le seuil. Concerne `detectCycles`, `detectExtremaSeries`, `detectCurrentTrend` et `computeVariations` (dérives lentes de la réserve comptabilisées).
- **`aquaponie-tide-markers.js`** : détection client des extrema (marqueurs LIVE) alignée sur le même algorithme cumulé.
- **`TideAnalysisService::compute`** : le retour « période sans données » inclut désormais `reserve_pos` / `reserve_neg` / `reserve_var` / `diff_maree`, ce qui supprime les clés manquantes dans `/tide-stats` et les séries hebdomadaires (stats qui n'affichaient plus rien).
- **Tests** : cas de régression marées lentes (`TideCycleDetectorTest`).

## [5.1.15] - 2026-06-08

### Correctif — niveaux d'eau NULL (aquaponie temps réel et stats)

- **`ChartDataService::extractLastReadings`** : `EauAquarium` / `EauReserve` / `EauPotager` renvoient `null` si absent ou vide (plus de `0` trompeur).
- **`stats-updater.js`** : affichage « — » et barre à 0 % quand une mesure est absente (LIVE).
- **Templates aquaponie** : cartes stats alignées sur la sémantique null.
- **Tests** : `ChartDataServiceTest`, `Ffp3RealtimeDataProviderTest`, renforts HMAC `PostDataHmacAuthTest` / `Ffp3HmacPostBodyTest`.

## [5.1.14] - 2026-06-05

### Correctif — marées aquaponie (recalcul EauAquarium, graphiques et stats)

- **`ReadingTimeParser`** : conversion unifiée `reading_time` Europe/Paris → epoch (alignement marqueurs Highcharts et courbes).
- **`TideCycleDetector`** : flush de l'extrême final, min/max conservés sur petits deltas, seuil harmonisé, `detectCurrentTrend()` + libellés FR.
- **`WaterBalanceService`** : tendance actuelle (`tide_trend` / `tide_trend_label`), stats n/a si données insuffisantes.
- **UI aquaponie** : marqueurs « Basse mer » / « Pleine mer », carte tendance, note sémantique distance.
- **`chart-updater.js`** : résolution des séries par nom (plus d'indices fixes), détection client des marqueurs en LIVE.
- **`TideAnalysisService`** : seuil réserve aligné (1 cm), définition `diffMaree` corrigée (mm, variation distance).
- **Tests** : `TideCycleDetectorTest`, `WaterBalanceServiceTest`, `ReadingTimeParserTest`.

## [5.1.13] - 2026-06-03

### Correctif — clés POST numériques (108, 109) dans reconstruction HMAC

- **`Ffp3HmacPostBody`** : `parse_str` / `parsedBody` peuvent fournir des clés entières (`108`, `109`) — cast en string avant tri et `formatPair` (évite TypeError et 401 HMAC sur nourrissage).
- **Tests** : extras triés, override `etatPompeTank` sans doublon ; aligné firmware FFP5CS v13.90 (`ffp3_post_body`).

## [5.1.12] - 2026-06-03

### Correctif — POST FFP3 401 avec en-têtes X-Sig (HMAC corps vide)

- **Cause** : sous `application/x-www-form-urlencoded`, `php://input` est souvent vide côté mod_php alors que le firmware signe le corps complet → `Signature incorrecte` malgré NTP et secret OK.
- **Correctif** : capture du corps via `RawPostBodyMiddleware` + reconstitution canonique `Ffp3HmacPostBody` (ordre aligné FFP5CS) dans `PostDataController`.
- **Tests** : `Ffp3HmacPostBodyTest`, `PostDataHmacAuthTest` (parsedBody + stream vide).

## [5.1.11] - 2026-06-02

### Ajout — Poissonglouton statut en ligne

- **`POST /pgl/heartbeat`** : ingestion heartbeat (table `pglHeartbeat`), auth `PGL_API_KEY`.
- **`GET /pgl/api/system/health`** : JSON online/offline (seuil 5 min, heartbeat + dernier événement).
- Page **`/pgl`** : bandeau LIVE/HORS LIGNE + poll 15 s ; carte accueil + module live.
- **`PglConfig`** : flags `ONLINE_CHECK_ENABLED`, `SHOW_ONLINE_STATUS_ON_PAGE`, `ONLINE_THRESHOLD_SECONDS`.
- Migration SQL `2026_06_pgl_heartbeat.sql` ; tests `PglHeartbeatControllerTest`, `PglRepositoryHealthTest`.

## [5.1.10] - 2026-06-02

### Modifié — Poissonglouton (stats publiques)

- **`GET /pgl`** : page statistiques accessible sans jeton (remplace `GET /pgl/{secret}`).
- Navigation : entrée « Poissonglouton » dans le menu principal.
- Smoke test local : assertion sur `/pgl` (200).

## [5.1.9] - 2026-06-01

### Modifié — Docker local (auth session smoke)

- **`.env.docker.example`** : `AUTH_METHOD=both`, hash pour mot de passe dev **`localadmin`** (smoke `-AuthMode both -AdminPassword localadmin`).

### Modifié — cohérence page contrôle aquaponie (audit juin 2026)

- **Documentation** : rapport [`docs/AUDIT_COHERENCE_AQUAPONIE_CONTROL_2026-06.md`](docs/AUDIT_COHERENCE_AQUAPONIE_CONTROL_2026-06.md) ; mises à jour `AUTHENTICATION.md`, `SYNCHRONISATION_BIDIRECTIONNELLE.md`, `AUDIT_PAGE_CONTROL_DISTANT.md`, `ENDPOINTS_ESP32_SERVEUR.md`.
- **UI** : texte de synchronisation ESP32 aligné sur le polling réel (6–10 s) dans `templates/control.twig`.
- **Code** : commentaires GPIO 18 (`PumpService` legacy vs page contrôle) dans `OutputSyncService` et `PumpService`.
- **Tests** : `tests/Repository/OutputRepositoryTest.php` (mapping paramètres / GPIO page contrôle).

## [5.1.8] - 2026-05-31

### Correctif — affichage aquaponie (graphiques, icônes, assets locaux)

- **Graphiques** : initialisation fiabilisée (`scheduleInit`, `prepareContainers`, fallback CSS min-height vue alt, retry layout, `window.load` + `ResizeObserver`).
- **Font Awesome 6.5.1** : auto-hébergé (`/assets/css/fontawesome.min.css`, `/assets/webfonts/`) ; override `.fas` dans `realtime-styles.css`.
- **Moment.js** : auto-hébergé (`moment.min.js`, `moment-timezone-with-data.min.js`) pour aquaponie, MSP1 et N3PP.
- **Service Worker** : chemins `/assets/` à jour, cache `n3-iot-v5.1.8`, suppression des références legacy `/ffp3/` et CDN.

## [5.1.7] - 2026-05-31

### Correctif — seuils aquarium mm (nettoyage CRON + alerte eau basse)

- **SensorDataService** : defaults `CLEAN_MIN_EAU_AQUARIUM=40`, `CLEAN_MAX_EAU_AQUARIUM=700` (mm en BDD, équivalent 4-70 cm).
- **CronOrchestrator** : alerte eau basse quand `EauAquarium > seuil` (distance élevée = eau basse, aligné firmware) ; défaut `AQUA_LOW_LEVEL_THRESHOLD=180` mm (18 cm, `aqThreshold`).
- **`.env.example`**, **`.env.docker.example`** : seuils aquarium et réserve corrigés en mm.
- **Tests** : `CronOrchestratorTest` (cas normal vs bas), `SensorDataServiceTest` (aquarium mm).
- **Doc** : `docs/deployment/CRON.md`, `firmwires/ffp5cs/docs/technical/SEUILS_SERVEUR_ESP32.md`.

## [5.1.6] - 2026-05-31

### Modifié — consolidation crons FFP3 (orchestrateur unique)

- **CronOrchestrator** : fusion de `CleanDataCommand` et `ProcessTasksCommand` en un seul orchestrateur (`run-cron.php`).
- **RestartPumpCommand** : branchée en première phase (redémarrage pompe aqua après marée figée).
- **Alerte niveau eau** : message unifié (niveau bas, arrêt pompe réserve) via `sendCustomAlert`.
- **UI** : retrait lien `cronpompe.php` ; note cron automatique dans `control.twig`.
- **Tests** : `CronOrchestratorTest`, `RestartPumpCommandTest`.
- **Doc** : `docs/deployment/CRON.md`.

## [5.1.5] - 2026-05-30

### Correctif — seuils nettoyage EauReserve (mm)

- **SensorDataService** : defaults `CLEAN_MIN_EAU_RESERVE=15`, `CLEAN_MAX_EAU_RESERVE=1000` (alignés firmware v13.84, valeurs en mm en BDD).
- **`.env.example`** : commentaire unité mm pour les niveaux d'eau.

## [5.1.4] - 2026-05-30

### Migrations BDD — audit production oliviera_iot3

- **Bundle prod** : `migrations/APPLY_PROD_AUDIT_2026.sql` (post_id, config FFP3, heartbeats msp/n3pp, Poissonglouton, ffp3OtaTrigger).
- **Scripts** : `001b_add_post_id_s3.sql`, `ADD_MISSING_COLUMNS_v11.36.sql` consolidé, `00_diagnostic_prod.sql`, `99_validate_prod.sql`.
- **Docker local** : init `85-legacy-heartbeats.sql`, `95-ffp3-ota-trigger.sql` ; colonnes `tide*` dans `00-schema.sql`.
- **Doc** : `migrations/README.md` — checklist audit prod et procédure phpMyAdmin.

## [5.1.3] - 2026-05-30

### Correctifs critiques FFP3 (PR #12 / #15)

- **HMAC FFP5CS v13.80+** : en-têtes `X-Sig-Timestamp`, `X-Sig-Nonce`, `X-Sig-Hmac` sur le corps brut (`timestamp + "\n" + nonce + "\n" + body`). Mode strict compatible sans `api_key` obligatoire.
- **Trigger OTA distant** : `ffp3OtaTrigger` auto-créée au premier usage si la table manque ; le bouton « Vérifier OTA » ne répond plus OK sans persistance.
- **`/post-data` FFP3** : insertion capteur, sync GPIO et `Boards.last_request` dans une transaction unique (rollback `post_id` si sync outputs echoue).
- **Tests** : HMAC en-têtes, corps brut, auto-création OTA, insertion atomique FFP3.

## [5.1.2] - 2026-05-25

### Migration BDD — persistance colonnes marée `tide*`

- Nouveau script `migrations/002_add_tide_event_columns.sql` : ajoute `tideEvent`, `tideTrend`, `tideNoiseMm`, `tideWindowMs`, `tideExtremeMm` sur les tables `ffp3Data`, `ffp3Data2`, `ffp3Data3`, `ffp3Data4`, `ffp3DataS3`, `ffp3DataS3Test`.
- Documentation procédure dans `migrations/README.md`.
- Test unitaire `TideCycleDetectorTest` pour valider la détection d'extrema horodatés (`peaks`/`troughs`).

## [5.1.1] - 2026-05-25

### Marées min/max (distance) - contrat firmware, extrema horodatés, rendu courbe

#### Ingestion FFP3 (retrocompatible)
- `PostDataController` accepte les nouveaux champs optionnels envoyes par FFP5CS : `tideEvent`, `tideTrend`, `tideNoiseMm`, `tideWindowMs`, `tideExtremeMm`.
- `SensorData` et `SensorRepository` etendus pour persister ces champs **uniquement si la colonne existe** (meme strategie que `Pression`/`configSynced`) afin de ne pas casser les environnements non migres.

#### Detection extrema
- `TideCycleDetector` expose `detectExtremaSeries()` qui retourne des points horodates `peaks`/`troughs` a partir de `EauAquarium` (distance, en cm cote serveur apres conversion).
- `AquaponieController` injecte ces series dans le view-model (`tide_peaks`, `tide_troughs`) pour les pages `/aquaponie` et `/aquaponie-alt`.

#### UI
- Ajout de deux series scatter sur la courbe `EauAquarium` :
  - `Pics marée (distance)`
  - `Creux marée (distance)`
- Factorisation dans `public/assets/js/aquaponie-tide-markers.js` pour eviter la divergence entre templates.
- La courbe brute est conservee (pas de sur-lissage). Les lignes de tendance restent secondaires.

## [5.1.0] - 2026-05-19

### Audit serveur exhaustif — Sécurité, qualité, tests, docs

#### Sécurité critique
- **Purge clé API** : valeur `fdGTMoptd5CD2ert3` (production legacy) supprimée des fichiers versionnés (`tools/test_simple.php`, `tools/check_env.php`, `env.test.example`, docs actives). Lecture depuis `$_ENV['API_KEY']` désormais obligatoire. Nouvelle doc `docs/SECURITE_ROTATION_API_KEY.md` (procédure de rotation, purge historique git).
- **`addErrorMiddleware`** : conditionnel à `ENV` (false en prod) — stack PHP plus exposée en cas d'exception non gérée.
- **OTA** : nouveau flag `OTA_REQUIRE_AUTH` (`.env`) qui active `X-Api-Key` / `X-OTA-Key` / `?api_key=` sur `/ota/*` et `/ffp3/ota/*`. Désactivé par défaut pour compat firmwares (l'intégrité reste vérifiée par MD5 côté firmware).
- **Scripts PHP exposés** : `public/assets/icons/generate-icons.php` et `generate_icons.py` déplacés vers `tools/icons/`. `.htaccess` durci (`*.php/.py/.sh/.ps1` interdits sous `/assets/` et `/uploads/`, fichiers `.env/.git*/composer.*` bloqués globalement).

#### Sécurité importante
- **Sessions** : `session.cookie_samesite=Lax` forcé dans `AuthService` ; détection HTTPS via `HTTPS`, `X-Forwarded-Proto` ou `SERVER_PORT 443`.
- **Headers** : `SecurityHeadersMiddleware` ajoute `Content-Security-Policy` (default-src 'self' + Highcharts/jsDelivr) et `Permissions-Policy` (geolocation/microphone/camera bloqués). HSTS envoyé aussi sur `X-Forwarded-Proto: https` ou via `SECURITY_FORCE_HSTS=true` (reverse proxy mutualisé). `X-XSS-Protection` retiré (déprécié).
- **JSON anti-XSS** : `ChartDataService`, `TideStatsController` et templates `n3pp_data.twig` / `msp1_data.twig` utilisent `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS` pour les valeurs injectées en `|raw` dans les blocs `<script>`.
- **`robots.txt`** : patterns généralisés (`/admin`, `/api`, `/dashboard`, `/supervision`, `/export-data`) au lieu de routes précises.
- **Rate limit upload galerie** : `GALLERY_UPLOAD_RATE_LIMIT_SECONDS` (défaut 10 s/IP), code `HTTP 429` si dépassé, stockage `var/cache/ratelimit/`.
- **LogService** : `RotatingFileHandler` Monolog (14 jours configurable), masquage IP automatique (`LOG_MASK_IP=true` par défaut — IPv4 `.0`, IPv6 `::/80`) pour limiter l'impact RGPD du cronlog public.

#### HMAC firmware ↔ serveur (renforcement opt-in)
- **`SignatureValidator`** : ajout de `createSignatureWithNonce()` et `isValidWithNonce()` — message canonique `<timestamp>|<nonce>`.
- **`HMAC_STRICT_MODE=true`** (`.env`) : refuse l'absence de HMAC (au lieu de fallback `api_key`). À activer après migration des firmwares.
- **`HMAC_NONCE_REQUIRED=true`** (`.env`) : exige `post_id` et utilise la variante avec nonce — anti-replay strict combiné à la dédup `post_id` BDD.
- **`PostDataController`** (FFP3) et **`HmacAuthTrait`** (MSP/N3PP) gèrent les deux modes.

#### Qualité & architecture
- **`CacheController`** : ~250 lignes de HTML inline extraites vers `templates/admin/cache_admin.twig` et `templates/admin/deploy_script.twig`. Fallback HTML minimal conservé si `TemplateRenderer` indisponible.
- **`HeartbeatController`** : nouvelle classe `HeartbeatRepository` (whitelist tables par environnement). Le contrôleur n'injecte plus directement `PDO`.
- **`RealtimeDataService`** déprécié (alias vers `Ffp3RealtimeDataProvider`) **supprimé** ; références mises à jour dans `dependencies.php`, `tools/diagnostic_500_errors.php`, `bin/diagnose-controllers.php`.
- **`SensorStatisticsService::aggregateMany()`** : 28 requêtes SQL (4 agrégats × 7 colonnes) → 1 requête unique. `StatisticsAggregatorService::aggregateAllStats()` simplifié.
- **`declare(strict_types=1)`** ajouté dans 12 fichiers (`Command/*`, `Config/{Database,Env}`, `Domain/SensorData`, `Service/{LogService,ErrorAlert,Notification,Pump,SensorData,SensorStatistics,SystemHealth,TemplateRenderer}`).
- **Outillage** : `composer require-dev` phpstan/phpstan ^1.10 + friendsofphp/php-cs-fixer ^3.50 + roave/security-advisories. Nouveaux scripts : `composer analyse`, `cs:check`, `cs:fix`, `audit`. Configs `phpstan.neon` (niveau 5) et `.php-cs-fixer.php` (PSR-12+).

#### Tests
- `SignatureValidatorTest` étendu (nonce, tampering, fenêtre future, non-numérique).
- `AuthServiceTest` nouveau (hash, validate token, query param, env manquant).
- `SecurityHeadersMiddlewareTest` nouveau (CSP, HSTS HTTPS/X-Forwarded-Proto/force-flag, override).
- `LogServiceMaskIpTest` nouveau (masquage IPv4, IPv6, invalide, désactivation env).
- `SensorStatisticsServiceAggregateManyTest` nouveau (SQLite in-memory + UDF STDDEV).

#### Documentation
- `docs/ENDPOINTS_ESP32_SERVEUR.md` : versions FFP5CS 13.51 / Serveur 5.1.0, codes HTTP upload galerie (200/202/400/401/413/415/429/500), section HMAC enrichie (modes strict/nonce).
- `docs/SECURITE_ROTATION_API_KEY.md` (nouveau) : procédure de rotation, transition douce HMAC, purge historique git.
- `docs/changelog/README.md` (nouveau) : stratégie rolling window, commandes `composer changelog:check/rotate`, hook pre-commit.
- `.gitignore` (serveur) : ajout `analyse-ffp3/`, `ameliorations-visuelles-iot-serveur/`, `.php-cs-fixer.cache`, `.phpstan.cache/`.

#### Rétro-compatibilité
- L'API actuelle reste **compatible** : firmwares FFP5CS, N3PP, MSP1 et ESP32-CAM continuent à fonctionner sans modification.
- Les nouveaux modes (HMAC_STRICT_MODE, HMAC_NONCE_REQUIRED, OTA_REQUIRE_AUTH) sont **opt-in** via `.env`.

#### Rotation CHANGELOG
- 67 entrées (5.0.201 → 5.0.267) déplacées vers `docs/changelog/archive/CHANGELOG_5.0.201-5.0.267.md`.
- `CHANGELOG.md` court (~40 entrées, taille cible < 300 KB) conforme à la politique « rolling window » documentée dans `docs/changelog/README.md`.

---

## [5.0.307] - 2026-05-19

### Ajout - module Poissonglouton (recyclage plastique)
- **Nouvelles routes** : `POST /pgl/post-data` (ingestion batch firmware) et `GET /pgl/{secret}` (page stats cachée, accès URL secrète).
- **Nouveau repository** : `PglRepository` (insert événements + agrégations horaires/journalières + validation token).
- **Schéma SQL** : nouvelles tables `pglEvents` et `pglBoards` (Docker local + migration prod).
- **Tests** : `PglPostDataControllerTest` (auth/lot) et `PglStatsControllerTest` (404/200).

---

## [5.0.306] - 2026-05-17

### Audit serveur API + UI — sécurité, cohérence, robustesse
- **ENV par requête** : `TableConfig` n’écrit plus `$_ENV['ENV']` ; surcharge scoped + `RequestEnvironmentMiddleware` (fin des fuites inter-requêtes PHP-FPM).
- **Auth device** : `DeviceApiKeyValidator` unifié (header `X-Api-Key` ou `api_key`) pour galeries upload, état outputs et version firmware.
- **FFP3 post-data** : HMAC valide = plus d’`api_key` obligatoire ; extraction JSON/form via `RequestHelper`.
- **Admin** : cookie `admin_token` HttpOnly/Secure/SameSite ; token URL non persisté en cookie.
- **UI** : manifest/PWA racine `/`, jQuery unique (local), pages d’erreur HTML, OTA en streaming.
- **Tests** : `TableConfigEnvironmentTest`, `DeviceApiKeyValidatorTest`, `AbstractPostDataAuthTest`.

---

## [5.0.305] - 2026-05-17

### FFP3 post-data (ffp5cs) — cohérence contrat & persistance
- **INSERT** : écriture des champs optionnels (durées, `WakeUp`, `Pression`, `configSynced`, etc.) si la colonne existe en base.
- **ACK** : requêtes `ack_command` sans INSERT ligne capteur (mise à jour `Boards` uniquement).
- **Déduplication** `post_id` : exécutée après authentification.
- **Heartbeat** : réponse succès via `textClose` (comme post-data).
- **Schéma Docker** : colonnes alignées sur le contrat firmware (voir `docker/mysql/init/00-schema.sql`).

---

## [5.0.304] - 2026-05-09

### Correctif - FFP3 : declencheur OTA non consommé par le polling web
- **Résumé** : les polls `GET /ffp3/api/outputs*/state?fresh=1` de la page de contrôle restent désormais en lecture seule pour `triggerOtaCheck`. Le flag OTA persistant n'est consommé que par le GET firmware sans `fresh=1`, évitant qu'une page ouverte intercepte la commande avant l'ESP32.

---

## [5.0.303] - 2026-04-14

### Correctif - N3PP (serre) : tendance humidité sol en entiers
- **Résumé** : la série « Tendance humid. moy. » (régression linéaire sur l’humidité du sol) arrondit désormais les valeurs à l’entier le plus proche (UA), avec tooltip sans décimales, aligné sur les cartes statistiques.

---

## [5.0.302] - 2026-04-14

### Modifié - accueil IoT : texte intro aéré et liens olution
- **Résumé** : sur `home.twig`, le texte d'introduction reprend le contenu pédagogique (salle n³, projets FFP3/MSP1/N3PP, plateforme olution, contacts) avec des paragraphes plus courts ; liens explicites vers `https://olution.info` pour la marque olution ; correction « Pour toute question ».

---

## [5.0.301] - 2026-04-07

### Correctif - UI : bascule thème visible sur mobile
- **Résumé** : en vue ≤980px la barre `#nav` est masquée et le bouton thème ne se voyait qu’en bas du menu latéral (souvent hors champ ou peu évident). Ajout d’un bouton thème dans la barre fixe à côté du hamburger ; le doublon dans le tiroir est masqué. `theme-toggle.js` reconnaît tout `.theme-toggle-btn` (y compris les clics sur les icônes).

---

## [5.0.300] - 2026-04-06

### Correctif - FFP3 : déclenchement OTA distant fiable (PHP-FPM multi-workers)
- **Résumé** : le flag `triggerOtaCheck` n’était plus stocké dans le cache outputs (v5.x) mais dans un **tableau statique PHP** : le POST « Vérifier OTA » et le GET `/api/outputs(-*)/state` pouvaient être traités par **des workers FPM différents**, donc l’ESP32 ne recevait jamais `triggerOtaCheck`. Désormais persistance dans la table **`ffp3OtaTrigger`** (une ligne par environnement) : consommation atomique au premier GET qui matche. Migration : `migrations/CREATE_FFP3_OTA_TRIGGER_TABLE.sql`.

---

## [5.0.299] - 2026-04-06

### Documentation - FFP3 : outputs vs mesures capteurs (GPIO 16 / etatPompeAqua)
- **Résumé** : dans `docs/ENDPOINTS_ESP32_SERVEUR.md`, précision sur la distinction entre la table **outputs** (état lu par le GET du firmware) et la colonne **etatPompeAqua** des insertions capteurs (dernier POST), pour le diagnostic pompe aquarium / poll.

---

## [5.0.298] - 2026-04-06

### Correctif - smoke local : HttpWebRequest pour GET et POST form
- **Résumé** : `local-smoke-test.ps1` — `Invoke-RequestStatus` utilise `HttpWebRequest` pour les GET simples et les POST `application/x-www-form-urlencoded` sans fichier (cookies de session, pas de redirection automatique), avec lecture du corps sur 200/302 ; helper `Read-HttpWebResponseBody` ; repli sur le code de statut via `InnerException` pour Invoke-WebRequest.

---

## [5.0.297] - 2026-04-06

### Correctif - forçage pompe aquarium : persistance GPIO 16 en BDD
- **Résumé** : après activation du switch « Forcer pompe aquarium ON » (GPIO 117), la mise à jour miroir de la pompe (GPIO 16) passait par `updateState` sans `requestTime` / `lastModifiedBy = web`, donc le POST firmware pouvait immédiatement réécrire l’état physique avec `etatPompeAqua = 0`. Désormais la même sémantique que `updateStateById` (horodatage + source web). Détection du forçage : toute ligne GPIO 117 valide à `state = 1` compte (évite un faux « désactivé » si plusieurs lignes sans ordre déterministe).

---

## [5.0.296] - 2026-04-04

### Correctif - smoke local : login session (cookie jar)
- **Resume** : le POST login nominal dans `Assert-SessionAuth` repasse par `Invoke-WebRequest` avec redirections suivies (`-MaximumRedirection 10`) pour que le `WebRequestSession` recoive les cookies ; le POST form via `HttpWebRequest` seul laissait le GET page protegee en 302.

---

## [5.0.295] - 2026-04-04

### Correctif - smoke local : HttpWebRequest (GET / POST form sans redirection)
- **Resume** : `Invoke-WebRequest` avec `-MaximumRedirection 0` provoquait des erreurs sur les reponses 302 (pages protegees, checks negatifs, POST login). Les GET simples et les POST `application/x-www-form-urlencoded` sans fichier utilisent `HttpWebRequest` (`AllowAutoRedirect = false`), avec lecture du corps pour les cookies de session ; upload multipart reste sur `Invoke-WebRequest`.

---

## [5.0.294] - 2026-04-04

### Correctif - aquaponie : mise en �uvre Highcharts #15 (timestamps + s�ries)
- **R�sum�** : alignement `Ffp3RealtimeDataProvider` sur le parsing `Europe/Paris` (comme `ChartDataService`) ; `chart-updater.js` : normalisation des X avant redraw, repli `addPoint` ; `local-smoke-test.ps1` : interpolation explicite des URLs token.

---

## [5.0.293] - 2026-04-04

### Correctif - mode sombre : libelles des liens-boutons lisibles
- **Resume** : la surcharge `#wrapper a { color: accent }` en dark mode ecrasait le texte blanc des liens a fond plein (`button primary`, `home-link-btn`, `project-link`). Exceptions explicites pour un contraste correct.

---

## [5.0.292] - 2026-04-04

### Correctif - aquaponie : Highcharts warning #15 (donn�es X non tri�es)
- **R�sum�** : alignement des timestamps de l'API temps r�el FFP3 sur le m�me parsing `Europe/Paris` que `ChartDataService` (�vite des abscisses incoh�rentes avec les s�ries initiales). C�t� client, normalisation des s�ries touch�es avant `redraw` et repli `addPoint` si `xData` est absent.

---

## [5.0.291] - 2026-04-04

### Correctif - contr�le FFP3 : mapping param�tres, logs et doc d'audit
- **R�sum�** : `parameter_gpio_map` pour la page `/control` provient de `OutputRepository::getParameterGpioMap()` (source unique avec la persistance BDD). Journalisation des exceptions dans `OutputController::updateParameters` (r�f�rence `[n3 500]`). Mise � jour de `docs/AUDIT_PAGE_CONTROL_DISTANT.md` (constats 500 / variable Twig obsol�tes).

---

## [5.0.290] - 2026-04-04

### Correctif - aquaponie : min / moy / max coh�rents avec la p�riode affich�e
- **R�sum�** : le polling temps r�el appelait `StatsUpdater.updateAllStats()`, qui recalculait min, moyenne, max et �cart-type uniquement sur les lectures re�ues en live (souvent une seule au premier poll), �crasant les agr�gats SQL corrects du serveur pour la fen�tre choisie. Option `updateDetailStats: false` sur les pages aquaponie : le live met � jour la valeur courante et les graphiques, les lignes Min/Moy/Max restent celles du rendu serveur jusqu?au prochain rechargement ou changement de p�riode.

---

## [5.0.289] - 2026-04-04

### Correctif - GPIO 117 for�age pompe : cr�ation fiable et exposition API
- **R�sum�** : appel `ensureAquariumPumpForceRowExists` aussi au POST donn�es et avant le GET �tat outputs ; ajout du GPIO `117` dans la liste renvoy�e par `getOutputsState` (sinon la page contr�le / le polling ne voyaient pas l'�tat) ; d�faut `OutputCacheService` pour `117` ; r�paration des lignes `gpio=117` avec `name` vide (invisibles dans `findAll`) ; journalisation `error_log` si INSERT/UPDATE �choue (PDO ne l�ve souvent pas d'exception).

---

## [5.0.288] - 2026-04-04

### Ajout - smoke local : auth par token, session ou les deux
- **R�sum�** : `tools/local-smoke-test.ps1` accepte `AuthMode` (token / session / both), identifiants admin et cl� API param�trables, session HTTP pour les pages prot�g�es, et option `-RunNegativeAuthChecks` pour valider les refus d?acc�s. Align� avec les tests d?int�gration firmware `wroom-beta-local`.

---

## [5.0.287] - 2026-04-04

### Correctif - pages de contr�le : conteneurs en mode sombre
- **R�sum�** : `control-styles.css` red�finissait dans `:root` les variables `--panel-bg`, `--control-bg`, `--border-color` et `--text-muted` apr�s `theme-variables.css`, ce qui �crasait le th�me sombre (panneaux restant blancs). Suppression de ces doublons ; les couleurs suivent � nouveau les jetons du th�me. Remplacement de `var(--accent)` par `var(--accent-primary)`.

---

## [5.0.286] - 2026-04-04

### Ajout - for�age pompe aquarium ON persistant c�t� contr�le aquaponie
- **R�sum�** : for�age pompe aquarium ON persistant c�t� contr�le aquaponie.

---
## [5.0.285] - 2026-04-04

### Ajout - contr�le aquaponie : for�age persistant pompe aquarium ON
- **R�sum�** : ajout d'un switch de contr�le serveur `Forcer pompe aquarium ON` (GPIO virtuel `117`) sur la page de contr�le aquaponie. Quand l'option est active, la synchronisation POST firmware ignore l'�tat `etatPompeAqua` renvoy� par l'ESP32 et maintient la BDD � `1` pour `GPIO 16` (pompe aquarium). Le mode est persistant en BDD (seed Docker + scripts d'initialisation GPIO mis � jour).

---

## [5.0.284] - 2026-04-04

### Correctif - contr�le aquaponie : anti-�crasement des commandes web sur actionneurs physiques
- **R�sum�** : ajout d'une fen�tre de priorit� web de 12 secondes sur la synchronisation des GPIO physiques (`2`, `15`, `16`, `18`) lors des POST firmware, pour �viter qu'un �tat ancien renvoy� juste apr�s un clic UI ne r��crase la commande en base (`ON` affich� mais BDD revenue � `0`). Le comportement reste inchang� pour les autres r�gles d�j� en place (`reset` 20 s, nourrissage one-shot).

---

## [5.0.283] - 2026-04-04

### Correctif - aquaponie : niveaux d�??eau mm �?? cm et format d�cimal fran�ais
- **R�sum�** : les colonnes `EauAquarium`, `EauReserve`, `EauPotager` sont stock�es en **millim�tres** ; la page aquaponie (et le bilan hydrique) les affichaient comme des cm sans conversion. Conversion �10 c�t� serveur (`Ffp3WaterLevelUnit`), m�me logique pour dashboard FFP3, API temps r�el capteurs, `WaterBalanceService`, `TideAnalysisService`. Affichage avec **virgule** d�cimale (Twig `number_format`, JS `toLocaleString('fr-FR')`, `stats-updater.js`). Documentation `docs/ENDPOINTS_ESP32_SERVEUR.md`, tests `tests/Util/Ffp3WaterLevelUnitTest.php`.

---

## [5.0.282] - 2026-03-31

### Ajout� - tests d'int�gration repositories + suites PHPUnit Unit / Integration
- **R�sum�** : `IntegrationDbTestCase` (`#[BackupGlobals(false)]`, PDO, seuil snapshot, `TableConfig` prod) ; `SensorRepositoriesSnapshotIntegrationTest` (SensorReadRepository, MspSensorRepository, N3ppSensorRepository, BoardRepository, fen�tres 10 min ; comparaisons dates en `strcmp` format SQL). `phpunit.xml` : suites **Unit** et **Integration** ; scripts Composer `test:unit`, `test:integration`. Documentation `README.md` et skill PHPUnit.

### Correctif - `SensorReadRepository::getLastReadings` (ORDER BY + LIMIT sous MySQL)
- **R�sum�** : le `LIMIT` li� (`:limit`) pouvait retourner des lignes dans un ordre incorrect selon le driver PDO MySQL ; passage � une limite enti�re dans la requ�te apr�s validation de la table (`TableValidator`) et plafond 10 000.
- Fichiers : `src/Repository/SensorReadRepository.php`, `tests/Integration/`, `phpunit.xml`, `composer.json`, `README.md`, `.cursor/skills/tests-phpunit-serveur/SKILL.md`, `VERSION`

---

## [5.0.281] - 2026-03-31

### Modifi� - footer galeries : version firmware uploadphotosserver
- **R�sum�** : les pages timelapse et grille admin (`/gallery/{slug}`, `/admin/gallery/{slug}`) passent la m�me version que la page contr�le cam�ra (GPIO 100, POST `post-uploadphotoserver-version.php`) au pied de page unifi� (`_footer.twig`). Page d�??index des galeries : pas de badge firmware unique (trois appareils). `GalleryControlController` normalise `firmware_version` en cha�ne vide si absente pour le `footer_config` Twig.
- Fichiers : `src/Controller/Gallery/GalleryViewController.php`, `GalleryControlController.php`, `config/dependencies.php`, `VERSION`

---

## [5.0.280] - 2026-03-31

### Ajout� - import dump production vers BDD Docker locale (tests etendus)
- **R�sum�** : script `tools/import-mysql-dump-to-local-docker.ps1` (import dans `iot_n3_import_staging` puis synchro vers `iot_n3_local`) ; SQL `docker/mysql/sync-import-staging-to-local.sql` avec mappage des colonnes (Boards, ffp3Data/post_id, Heartbeat timestamp �?? reading_time, sorties board en varchar, etc.). Tests `tests/Integration/RealDatasetDockerDbTest.php` ; documentation `README.md`, regle Cursor `serveur-validation-locale-docker.mdc`, skill PHPUnit. Correctif whitelist JS : `n3-stock-chart-bootstrap.js` dans `config/routes_config.php`.
- Fichiers : outils et SQL ci-dessus, `tests/Integration/`, `config/routes_config.php`, `README.md`, `VERSION`

---

## [5.0.279] - 2026-03-30

### Modifi� - remplissage sous courbe (areaspline) MSP1/N3PP align� aquaponie
- **R�sum�** : ajout de `n3AreaGradientFill` dans `chart-helpers.js` ; s�ries continues en `areaspline` avec d�grad� vertical sur m�t�o et serre (temp�ratures, humidit�s, luminosit�, humidit� sol, cycles avec opacit� plus l�g�re) ; `plotOptions.areaspline` par d�faut dans `n3-stock-chart-bootstrap.js` (`connectNulls: false`, marqueurs d�sactiv�s). Les s�ries en colonnes et la tendance lin�aire N3PP restent inchang�es.
- Fichiers modifi�s : `public/assets/js/chart-helpers.js`, `public/assets/js/n3-stock-chart-bootstrap.js`, `templates/msp1_data.twig`, `templates/n3pp_data.twig`, `docs/AUDIT_GRAPHIQUES_HIGHCHARTS.md`, `VERSION`

---

## [5.0.278] - 2026-03-30

### Modifi� - unification affichage Highcharts MSP1/N3PP sur mod�le aquaponie
- **R�sum�** : ajout d�??un bootstrap partag� (`n3-stock-chart-bootstrap.js`) pour cr�er les graphiques uniquement quand les conteneurs sont r�ellement dimensionn�s (retry born� + reflow AOS), factorisation de l�??initialisation des charts MSP1/N3PP, alignement du layout Stock (`navigator.xAxis.ordinal = false`, l�gende dense), et fiabilisation du live update via `ChartUpdaterGeneric` (d�doublonnage timestamp, insertion tri�e hors ordre, `redraw(false)`).
- Fichiers modifi�s : `public/assets/js/chart-updater-generic.js`, `public/assets/js/n3-stock-chart-layout.js`, `public/assets/js/n3-stock-chart-bootstrap.js`, `templates/msp1_data.twig`, `templates/n3pp_data.twig`, `templates/data_page.twig`, `docs/AUDIT_GRAPHIQUES_HIGHCHARTS.md`, `VERSION`

---

## [5.0.277] - 2026-03-30

### Modifi� - seuil de rupture Highcharts (gap) port� � 6 h
- **R�sum�** : `gapSize` global (`gapUnit: 'value'`) pass� de 1 h � **6 h** (21600000 ms) pour ne couper les courbes qu�??apr�s une absence de relev�s plus longue.
- Fichiers modifi�s : `public/assets/js/highcharts-defaults.js`, `VERSION`

---
## [5.0.276] - 2026-03-30

### Correctif - courbes Highcharts invisibles (aquaponie, s�ries temps r�el)
- **R�sum�** : le `gapSize` global avec `gapUnit: 'relative'` fragmentait les s�ries d�s qu�??existait une paire de timestamps tr�s rapproch�s ; les segments disparaissaient (marqueurs d�sactiv�s) tout en restant actifs au survol. Passage � `gapUnit: 'value'` avec un seuil de 1 h (3600000 ms) sur l�??axe datetime pour ne couper la courbe qu�??apr�s une vraie coupure de relev�s.
- Fichiers modifi�s : `public/assets/js/highcharts-defaults.js`, `VERSION`

---
## [5.0.275] - 2026-03-30

### Correctif - smoke test local et diagnostic environnements sous Docker
- **R�sum�** : d�lai HTTP du smoke test param�trable (`-TimeoutSec`, d�faut 60 s) pour limiter les timeouts sur pages lourdes ; `verify_environments.php` utilise `Database::getConnection()` et le `.env` (`DB_HOST=db` en stack Docker) au lieu d�??identifiants MySQL cod�s en dur.
- Fichiers modifi�s : `tools/local-smoke-test.ps1`, `tools/verify_environments.php`, `README.md`, `VERSION`

---
## [5.0.274] - 2026-03-30

### Modifi� - unification du layout Highcharts et robustesse th�me syst�me
- **R�sum�** : reconstruction de `theme-toggle.js` et `aquaponie-chart-layout.js` apr�s corruption locale, ajout d'un module partag� `n3-stock-chart-layout.js` (hauteurs/options/load/resize) r�utilis� par MSP1/N3PP et compos� c�t� aquaponie, avec mise � jour du th�me Highcharts lors d'un changement de pr�f�rence syst�me sans th�me stock�.
- Fichiers modifi�s : `public/assets/js/theme-toggle.js`, `public/assets/js/aquaponie-chart-layout.js`, `public/assets/js/n3-stock-chart-layout.js`, `templates/msp1_data.twig`, `templates/n3pp_data.twig`, `templates/aquaponie.twig`, `templates/aquaponie_alt.twig`, `config/routes_config.php`, `public/assets/css/common-data.css`, `VERSION`

## [5.0.273] - 2026-03-30

### Correctif - coh�rence VERSION et CHANGELOG apr�s r�gression
- **R�sum�** : r�int�gration de l�??entr�e **[5.0.272]** (ordre `highcharts-theme.js` / `head_scripts` dans `layout.twig`) supprim�e par erreur lors d�??un commit ult�rieur ; incr�ment **5.0.273** pour reprendre la suite s�mantique sans r��crire l�??historique Git.
- Fichiers modifi�s : `CHANGELOG.md`, `VERSION`

---
## [5.0.272] - 2026-03-30

### Correctif - ordre de chargement Highcharts theme/defaults (MSP1/N3PP)
- **R�sum�** : dans `layout.twig`, `highcharts-theme.js` est charg� avant `{% block head_scripts %}` afin que `n3HighchartsBuildThemeOptions()` soit disponible lorsque `highcharts-defaults.js` appelle `Highcharts.setOptions()`. Cela aligne l�??initialisation du th�me au premier rendu et corrige les incoh�rences visuelles observ�es sur le graphique � Param�tres physiques � du potager.
- Fichiers modifi�s : `templates/layout.twig`, `VERSION`

---
## [5.0.271] - 2026-03-30

### Modifi� - alignement chargement Highcharts MSP1/N3PP sur Aquaponie
- **R�sum�** : d�placement de `highcharts-defaults.js` et `chart-helpers.js` de `{% block scripts %}` vers `{% block head_scripts %}` dans les vues MSP1 et N3PP, pour harmoniser l�??ordre de chargement avec Aquaponie et r�duire le risque de r�gression li� � l�??ordre des scripts inline.
- Fichiers modifi�s : `templates/msp1_data.twig`, `templates/n3pp_data.twig`, `VERSION`

---
## [5.0.270] - 2026-03-30

### Correctif - favicon n3 orange versionn� et cache PHPUnit ignor�
- **R�sum�** : ajout du fichier `public/assets/icons/favicon-n3-orange.png` r�f�renc� par les layouts et `routes_config.php` ; ajout de `.phpunit.cache/` au `.gitignore` (PHPUnit 10).
- Fichiers modifi�s : `.gitignore`, `public/assets/icons/favicon-n3-orange.png`, `VERSION`

---
## [5.0.269] - 2026-03-30

### Correctif - graphique aquaponie : corde droite sur les niveaux d'eau
- **R�sum�** : `afterSetExtremes` �tait invoqu� au premier redraw Highcharts avec `e.trigger` non d�fini ; le `setData` des tendances utilisait des indices de s�ries fixes (vue alt sans contr�le du nom), ce qui pouvait �craser les s�ries `areaspline` avec les points de r�gression lin�aire �?? ligne droite du premier au dernier point. Ignorer ces appels sans `trigger`, ne mettre � jour que les s�ries `type: 'line'` identifi�es par le libell�, `setData` sans animation, et `connectNulls: false` sur les aires.
- Fichiers modifi�s : `templates/aquaponie.twig`, `templates/aquaponie_alt.twig`, `VERSION`

---

> Les entrées antérieures à `[5.0.268]` (5.0.201 → 5.0.267) sont archivées :
> [`docs/changelog/archive/CHANGELOG_5.0.201-5.0.267.md`](docs/changelog/archive/CHANGELOG_5.0.201-5.0.267.md).
