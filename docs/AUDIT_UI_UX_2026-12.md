# Audit UI / UX — décembre 2026

Date : 26/12/2026 — version auditée : 6.72.1.

**Suivi** : lot 1 (constats 1 à 7, 13, 14, 15, 20) corrigé en 6.73.0 ; lot 2 (9, 16, 17, 18, repas en double) et constat 8 (axe inversé) en 6.74.0 ;
lot 3 (10, 11, filtre de période) en 6.75.0 ; lot 4 (12, 19, dialogues) en 6.76.0.
Les lignes et numéros de code cités ci-dessous sont ceux de la 6.72.1.

## 1. Méthode et limites

- **Pages publiques** : ouvertes dans Chromium sur la production (16 adresses).
- **Pages protégées** : ouvertes dans une copie locale (base Docker de démonstration, compte `admin`),
  jamais en production. Les CSS et JS en cause ont été comparés à ceux servis en production : identiques.
- Chaque page : téléphone (390 × 844) et ordinateur (1366 × 768), thèmes clair et sombre ; axe-core
  (WCAG 2.2 A/AA) ; mesures de position, de débordement et de focus ; clics réels sur les commandes locales.
- **Non couvert** : Safari / Firefox, lecteur d'écran réel, essai avec des élèves, pages OAuth,
  administration avec les données réelles.

Légende : **P1** bloque une tâche ou trompe l'utilisateur · **P2** gêne nette · **P3** finition.
Effort : S < 1 h · M une demi-journée · L plus.

## 2. Constats P1

| # | Constat | Cause | Correction proposée | Effort |
|---|---|---|---|---|
| 1 | **Cases à cocher invisibles** : 8 catégories d'alertes des pages de contrôle, cases « Visible » / « Graphique » / « Preset par défaut » de l'éditeur d'affichage, « Compte actif » des utilisateurs. On ne voit ni la case ni son état. | `main.css:2389` met toutes les cases en `opacity: 0` et dessine la case sur le `label` **suivant** ; ici la case est **dans** le `label`. | Rétablir l'apparence native (`appearance: auto; opacity: 1; accent-color`) pour `label > input[type=checkbox]`, hors interrupteurs. | S |
| 2 | **Nourrissage sans message de confirmation ni d'erreur**. Le bouton envoie bien la commande, mais aucun message ne s'affiche ; en cas d'échec non plus. Le compteur étant cumulatif, recliquer dans le doute donne un second repas. Même défaut pour « Changement détecté » et « Synchronisation interrompue ». | `const toastManager` (fin de `toast-notifications.js`) ne crée pas `window.toastManager`, que testent `control-actions.js:176,191` et `control-sync.js:255,405`. | `window.toastManager = toastManager;` | S |
| 3 | **Contrôle aquaponie sous 1200 px : les commandes sont en bas de page.** L'éditeur d'affichage passe en premier ; l'interrupteur de la pompe aquarium est à ~5 400 px sur téléphone. Sur ordinateur, l'éditeur est coincé dans la colonne de 300 px. | `control-styles.css:1815-1816` donne `order` 1 et 2 aux deux panneaux ; l'éditeur et « Actions rapides » (`control.twig:443`) restent à 0. | Leur donner `order` 3 et 4, et `grid-column: 2` à l'éditeur ; ou déplacer l'éditeur dans `control-main`, comme `_control_base.twig`. | S |
| 4 | **Menu mobile masqué sur les pages de contrôle** : le badge SYNC couvre le bouton du menu et reçoit l'appui (aquaponie, météo, serre, caméra). | `control-styles.css:700` : `top: 10px; right: 10px`, place du bouton. | Décaler le badge à gauche des deux boutons, comme le badge LIVE. | S |
| 5 | **Pages de contrôle coupées à droite sur téléphone** : panneaux de 386 px (443 px pour les caméras) placés à 39 px du bord ; `overflow: hidden` empêche de faire défiler. | Colonne `1fr` de `.control-layout` élargie par son contenu ; marges internes cumulées. | `grid-template-columns: minmax(0, 1fr)`, `min-width: 0` sur les panneaux, marges réduites sous 736 px. | S |
| 6 | **Thème sombre, textes illisibles** : libellés des formulaires utilisateurs (contraste 1,09) ; bouton de choix actif (« Étendu », Raspberry sélectionné) en turquoise sur turquoise. | `admin-users.css` utilise `--card-bg, #fff`, variable définie nulle part (fond toujours blanc) ; `[data-theme="dark"] a` (`main.css:4802`) l'emporte sur `.preset-pill.is-active`. | Utiliser `--bg-card` ; ajouter une règle sombre pour `.preset-pill.is-active` (texte foncé). | S |
| 7 | **`/admin/hmac-audit` renvoie une erreur 500** (reproduit en local ; non testé en production). | `layout_base.twig:37` appelle `block('nav_active')`, bloc qu'aucun gabarit ne définit. `cache_admin.twig` et `deploy_script.twig` utilisent le même gabarit. | `nav_active: nav_active|default('supervision')`, et un test de rendu des 3 pages. | S |

**Trouvé en corrigeant le lot 1** (absent de l'audit initial, corrigé en 6.73.0) : sur la page Supervision, neuf
interrupteurs (3 HMAC, 6 réglages) étaient empilés au même point et restaient gris même activés, car ils reprenaient la
position absolue des interrupteurs du menu sans la classe `page-nav-cb`.

## 3. Constats P2

| # | Constat | Correction proposée | Effort |
|---|---|---|---|
| 8 | **Niveaux d'eau lus à l'envers** : la courbe « Niveaux eau (cm) » et les cartes affichent une *distance* capteur → surface. La courbe monte quand l'eau descend ; l'explication n'est donnée que plus bas, dans « Cycles de marée ». La description et le glossaire parlent de « hauteur ». | Au choix : inverser l'axe et le titrer « Distance capteur → eau (cm) », ou afficher une hauteur réelle (demande la hauteur des capteurs). Corriger les deux textes. | S à M |
| 9 | **Pompes sans confirmation** : l'interrupteur agit au premier appui, alors que « Reset ESP » demande confirmation. | Confirmer au moins l'arrêt de la pompe aquarium (GPIO 16) et « Forcer OFF » (117) avec `confirmModal`. | S |
| 10 | **Première mesure hors écran** : à ~1 250 px sur ordinateur (écran de 768), ~950 px sur téléphone, après le bandeau, le titre et l'introduction. | Bandeau réduit sur les pages de données, marges resserrées, dernières valeurs en tête. | M |
| 11 | **Choix de la période tout en bas** : ~4 100 px sur 8 466 sur téléphone, après les graphiques qu'il commande. `/pgl` le place déjà en haut. | Barre « 1 h · 6 h · 1 j · 1 sem. » au-dessus des graphiques ; réglages détaillés en bas. | M |
| 12 | **Supervision très longue** : 17 400 px sur ordinateur, 27 100 px sur téléphone, 135 éléments interactifs, sans sommaire. L'état des appareils y côtoie des réglages techniques. | Onglets ou sections repliables (État · Appareils · Pages · Réglages · Maintenance) et sommaire. | L |
| 13 | **Connexion : bouton vide pendant l'envoi**. Le script met `display = ''`, mais la classe `is-hidden` garde le texte caché. | Retirer la classe `is-hidden` dans le script de `login.twig`. | S |
| 14 | **Timelapse, thème clair : barre de lecture invisible** et date peu lisible sur l'image. `--surface`, `--accent`, `--accent-light` et `--text-dim` ne sont définies nulle part. | Définir ces 4 variables sur `.timelapse-page`. | S |
| 15 | **Page 404 brute** : « Not found. » sans menu ni retour. La page soignée existe (`error_page.twig`), mais le gestionnaire Slim de `public/index.php:468` répond avant. | Rendre `error_page.twig` dans ce gestionnaire pour les navigateurs ; garder le texte brut pour les appareils. | S |
| 16 | **Contrastes insuffisants, thème clair** : titres orange `#ff6300` 2,98 ; pied de page 3,35 ; texte foncé sur bouton vert 3,46 ; vert `#008B74` sur blanc 4,24. **Sombre** : textes secondaires 3,07. Seuils : 4,5, ou 3 pour les grands titres. | Assombrir légèrement les variables (`#007561`, déjà utilisé par le service worker, convient pour le vert) ; texte blanc sur les boutons verts. | S |
| 17 | **Focus clavier invisible** sur les interrupteurs (pompes, chauffage…) et les listes « Mode pompe » / « Notifications ». | `.modern-switch input:focus-visible + .modern-switch-slider { outline }`, idem pour les listes. | S |
| 18 | **Champs sans nom accessible** : 97 en supervision ; « Mode Live », « Auto-scroll », « Intervalle » sur chaque page de données ; curseur du timelapse. | `aria-label` ou `label for`. | M |
| 19 | **Menu tronqué sur ordinateur** au-delà d'environ 7 entrées : avec les pages actives par défaut, « Admin » et le bouton de thème sortent du cadre à toutes les largeurs testées (1024 à 1920). En production, 4 entrées publiques : pas visible aujourd'hui pour un visiteur. | Retour à la ligne, ou bouton de menu quand la place manque. | M |
| 20 | **CSS et JS gardés un mois par le navigateur**, sans version dans leur adresse : un correctif d'affichage peut rester invisible jusqu'à 30 jours. | Ajouter `?v={{ version }}` aux liens des gabarits. **À faire avec le premier lot.** | S |

## 4. Constats P3

- Filtre de période : « Afficher les mesures » et « Télécharger CSV » coupés à 1366 px ; date et heure tronquées sur
  téléphone (deux champs côte à côte) ; « Intervalle » coupé en deux mots. Corrigé en 6.75.0.
- Texte trop petit : 9 à 11,7 px pour unités, min / max, axes et pied de page. Viser 12 px au moins.
- `/dashboard` : noms de colonnes bruts (« TEMPAIR », « EAUPOTAGER »).
- Page de contrôle des caméras : accents manquants (« Controle distant de la camera »), double icône d'avertissement.
- *(corrigé en 6.76.0)* Deux systèmes de dialogue : une trentaine de `confirm()` / `alert()` du navigateur à côté de `confirmModal` et des messages.
- « Uptime », « Preset », « Board », « Force wakeup » : anglais à remplacer pour des élèves.
- Accueil : textes justifiés à grands espaces sur téléphone ; exposant de « n³ » minuscule et décollé du titre.
- Galerie : 6 à 12 Mo chargés dans les premières secondes, téléphone compris ; des vignettes suffiraient.
- `/tide-stats` : Chart.js chargé sans version fixée ; erreur `t.startsWith is not a function` (graphiques affichés malgré tout).
- Paliers d'affichage dispersés (360 à 1680 px), ~160 `!important`, 113 styles en ligne dans `supervision.twig`.

- Boutons à texte trop bas (« Vérifier OTA », « Enregistrer » de l'éditeur, « Vider le cache ») : la hauteur de ligne du
  thème s'ajoute aux marges propres du bouton.
- Nourrissage : `fetchWithRetry` renvoie la commande jusqu'à 3 fois en cas d'erreur. Si le serveur l'a enregistrée mais
  que la réponse se perd, plusieurs repas peuvent partir pour un seul appui. Corrigé en 6.74.0.

## 5. Points solides

- Aucune barre de défilement horizontale sur les pages publiques ; grilles bien adaptées au téléphone.
- Menu mobile : focus envoyé dans le menu, fermeture par Échap, retour du focus sur le bouton.
- Lien d'évitement, langue déclarée, un seul titre `h1` par page, animations coupées si l'utilisateur le demande.
- Alerte « capteur figé ? », âge de la dernière réception, vue Simple / Étendu, page « Serveur injoignable ».

## 6. Ordre de correction proposé

1. **Lot 1 — réparer** (fait, 6.73.0) : 1 à 7, 13, 14, 15, 20. Corrections courtes, sans choix de conception.
2. **Lot 2 — accessibilité et sécurité des commandes** (fait, 6.74.0) : 9, 16, 17, 18, et les repas en double.
3. **Lot 3 — lecture des données** (fait, 6.75.0) : 8 (axe inversé, 6.74.0), 10, 11, et le filtre de période.
4. **Lot 4 — administration** (fait, 6.76.0) : 12, 19, dialogues unifiés.

Garde-fou conseillé : un test de rendu de chaque page protégée (statut 200) aurait détecté le constat 7.
