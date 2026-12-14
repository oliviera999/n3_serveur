# Page /rpi-control, affichage selon les mesures reçues, Raspberry réservés aux admins

Date : 2026-12-14 — validé par Oliv (conversation Claude Code).

## Intention

Plusieurs Raspberry Pi envoient des mesures (vidéoprojecteur, établi, RaspHome). Les Pi du
lycée n'ont pas de capteur d'humidité (type BMP280), RaspHome n'a pas de WiFi : la page `/rpi`
montre des cartes vides. Le menu grossit d'une entrée par Pi. RaspHome (mesures prises au
domicile) ne doit être visible que des administrateurs.

## Objectifs

1. Page `/rpi-control` (et `/rpi-control-test`), opérateur+, sur le modèle d'`/energie-control` :
   tableau des Pi (état, dernière réception, mesures reçues sur 7 jours, lien vers la page),
   bascule « réservé aux admins » (administrateurs uniquement), éditeur des presets `rpi`.
2. Page `/rpi` : une carte ou une courbe dont la colonne n'a reçu AUCUNE valeur non nulle sur
   les 7 derniers jours pour le Pi affiché est masquée ; bandeau « non mesuré par ce Raspberry ».
3. Une seule page `/rpi` avec sélecteur ; plus d'entrée de menu par Pi (une seule « Raspberry »).
4. Pi « réservé aux admins » : absent du sélecteur, du choix par défaut, de `…/api/realtime/devices`
   et du tableau de /rpi-control pour les non-admins ; accès direct (`?device=`) refusé :
   page → Pi par défaut (sans rien révéler), API → 404 « device inconnu ».
5. Textes : page `/rpi` générique (le capteur réel du Pi), glossaire (Raspberry Pi, BME280 /
   BMP280, I²C, hPa / pression absolue, charge CPU), supervision (lien vers /rpi-control).

## Non-objectifs / anti-objectifs

- Ne jamais écrire l'identifiant de RaspHome dans le dépôt (public) : l'admin coche la case une
  fois après déploiement.
- Pas de nouvelle famille, pas de changement de contrat POST.
- Le MCP (déjà réservé aux comptes autorisés) n'est pas filtré.

## Approches considérées

- Une page par Pi (entrée de menu chacune) : simple mais menu ingérable avec 10+ objets. Écartée.
- **Une page avec sélecteur** (retenue) : un seul lien de menu, la supervision liste tous les Pi.
- Visibilité : colonne `admin_only` sur `iotDevices` (retenue, attribut naturel d'un appareil,
  réutilisable pour d'autres familles) plutôt qu'une table à part. Migration ADD COLUMN
  (appliquée par le CRON) ; le code tolère la colonne absente (= public).
- Masquage : paramètre « colonnes sans données » passé à `LayoutResolver::resolve()` (filtrage à
  la source, `sensor_map` cohérent) plutôt qu'un post-traitement du layout résolu.

## Laissé au constructeur

Libellés exacts, mise en forme du tableau, découpage des tests.
