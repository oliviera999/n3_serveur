# /rpi-control — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** page `/rpi-control`, masquage des mesures jamais reçues, Pi « réservés aux admins », menu à une entrée Raspberry, textes et glossaire.

**Architecture:** filtrage des colonnes sans données à la résolution du layout (`LayoutResolver`), annuaire des Pi enrichi d'un drapeau `admin_only` (colonne `iotDevices.admin_only`), contrôle d'accès dans la page et l'API temps réel, page de contrôle dans `DisplayPresetController`.

**Tech Stack:** PHP 8.1+, Slim 4, Twig, PHPUnit (SQLite en mémoire).

**Spec:** `docs/superpowers/specs/2026-12-14-rpi-control-design.md`

## Global Constraints

- Jamais l'identifiant de RaspHome dans le dépôt.
- Migrations strictement additives (ADD COLUMN) ; code tolérant à la colonne absente (= public).
- Fenêtre « mesure reçue » : 7 jours, sur l'appareil affiché.
- Non-admin + Pi réservé : page → Pi par défaut visible ; API → 404 `{"error":"device inconnu"}`.
- `VERSION` 6.69.0 + entrée `CHANGELOG.md` ; textes en français.

## Review Focus

- Pi sans aucune mesure sur 7 jours : ne rien masquer (sinon page vide) → test `columnsWithData` sur Pi muet.
- Colonne `admin_only` absente (migration non appliquée) : tout reste public, la bascule répond 409 → tests annuaire + contrôleur.
- Seul Pi existant réservé, visiteur non admin : page « aucun Raspberry » sans erreur → test `defaultKeyFor` liste vide = `_principal`.
- Série de tendance (`trend_of`) d'une colonne masquée : masquée aussi → test LayoutResolver.
- Entrées de menu par Pi déjà en base : plus affichées → test `TemplateRenderer` filtre.

---

### Task 1: Colonnes sans données dans le layout
**Files:** `src/Display/LayoutResolver.php`, `src/Service/DisplayPresetService.php`, `src/Controller/AbstractDataController.php`, `tests/Display/LayoutResolverTest.php`
**Produces:** `LayoutResolver::resolve(PageCatalog $c, array $layout, array $unavailableColumns = []): array` ; `DisplayPresetService::pageContext(PageCatalog $c, ?string $slug, array $unavailableColumns = []): array` ; hook `AbstractDataController::unavailableColumns(PageCatalog $catalog): array` (défaut `[]`).
- [ ] Tests : carte `key` ∈ indisponibles absente ; série `column` ou `trend_of` ∈ indisponibles absente ; `sensor_map` sans la colonne ; bloc chart_section sans carte ni graphique retiré.
- [ ] Implémenter, tests verts, commit.

### Task 2: Mesures reçues par Raspberry sur la page /rpi
**Files:** `src/Repository/RpiSensorRepository.php`, `src/Controller/Rpi/RpiDataController.php`, `templates/rpi_data.twig`, `tests/Repository/RpiMultiDeviceTest.php`
**Produces:** `RpiSensorRepository::columnsWithData(array $columns, int $days = 7): array` (sous-ensemble des colonnes ayant ≥ 1 valeur non nulle sur la période pour l'appareil courant ; appareil sans mesure → toutes les colonnes).
- [ ] Tests : Pi sans humidité → `Humidite` absente ; Pi muet → toutes ; portée `forDevice`.
- [ ] `RpiDataController::unavailableColumns()` = colonnes des cartes/séries du catalogue − `columnsWithData` ; contexte `rpi_unmeasured` (libellés) ; bandeau dans `rpi_data.twig`. Commit.

### Task 3: Drapeau admin_only (schéma + annuaire)
**Files:** `migrations/2026_12_iot_devices_admin_only.sql`, `docker/mysql/init/*` (iotDevices), `src/Repository/IotDeviceRepository.php`, `src/Service/Rpi/RpiDeviceDirectory.php`, tests annuaire/dépôt.
**Produces:** `IotDeviceRepository::setAdminOnly(string $id, bool $adminOnly, ?string $user): bool` (RuntimeException si colonne absente) ; entrées d'annuaire avec `admin_only: bool` ; `RpiDeviceDirectory::visibleEntries(bool $isAdmin): array`, `defaultKeyFor(bool $isAdmin): string`, `isAccessible(string $key, bool $isAdmin): bool`.
- [ ] Tests : migration additive (MigrationFile) ; merge lit `admin_only` (absent → false) ; non-admin ne voit pas / ne reçoit pas par défaut un Pi réservé ; admin voit tout.
- [ ] Implémenter, commit.

### Task 4: Contrôle d'accès page + API
**Files:** `RpiDataController`, `RpiRealtimeApiController`, `config/dependencies.php` si besoin, tests contrôleurs.
**Consumes:** Task 3. AuthService::isAdmin().
- [ ] Tests : API `?device=` réservé non-admin → 404 ; `/devices` filtré et `default_device` visible ; admin → 200.
- [ ] Page : clé non accessible → `defaultKeyFor` ; sélecteur = `visibleEntries`. Commit.

### Task 5: Bascule de visibilité (admin)
**Files:** `DeviceAdminController::setVisibility`, `config/routes_admin.php`, `tests/Controller/Admin/DeviceAdminEditTest.php`
- [ ] Route `POST /admin/api/devices/{id}/visibility` (`admin_only`) ; 403 non-admin, 404 inconnu, 409 migration absente. Tests, commit.

### Task 6: Menu à une entrée Raspberry
**Files:** `src/Service/TemplateRenderer.php`, `DeviceAdminController::create`, tests.
- [ ] `TemplateRenderer::isPerDeviceRpiNavKey(string $key): bool` (`rpi-…` sauf `rpi-test`) filtré du menu ; création d'un Pi n'ajoute plus d'entrée propre. Tests, commit.

### Task 7: Page /rpi-control
**Files:** `config/routes_rpi.php`, `config/routes_config.php` (chemins protégés), `DisplayPresetController::showRpiControl`, `templates/rpi_control.twig`, `tests/Config/RpiRoutesTest.php`
- [ ] `/rpi-control` (prod) et `/rpi-control-test` (rpi_test), opérateur+ ; tableau des Pi visibles (état, réception, mesures reçues 7 j, lien), bascule admin, éditeur presets `rpi`. Test : non connecté → 302 `/login`. Commit.

### Task 8: Textes, glossaire, docs, version
**Files:** `RpiCatalog.php`, `_rpi_caption.twig`, `rpi_data.twig`, `GlossaireController.php`, `supervision.twig`, `docs/API_RPI.md`, `CHANGELOG.md`, `VERSION`.
- [ ] Textes génériques (capteur réel), glossaire (Raspberry Pi, BME280/BMP280, I²C, hPa / pression absolue, charge CPU), lien supervision → /rpi-control, badge « réservé aux admins ». Suite complète verte, commit.
