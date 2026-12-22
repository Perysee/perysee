# Refonte du front d'après les mockups — plan (étape 1, rien n'est codé)

Statut : **en attente d'accord**. Rédigé le 22/12/2026 après lecture de `DEVELOPMENT.md`, `CONTRIBUTING.md`,
`resources/js|css`, `routes/`, des contrôleurs et classes `app/Analytics/Reporting`, des 19 PNG et des HTML,
et capture de l'état actuel (site de démo `perysee.com`, id 3, 1440 px, dans le dossier de travail de la session).

## 0. Constats qui changent le cadrage

1. **Le site de démo est vide.** Les visites de `perysee.com` (id 3) datent de plus de 15 minutes et la fenêtre de 90 jours
   est vide à l'écran (Pageviews 0). Il faut `php artisan perysee:demo-reset --only=perysee.com` avant toute capture.
   La commande remplace les événements, synthèses et historiques des sites de démo (données synthétiques, jamais de site réel).
   **J'ai besoin de ton accord pour la lancer** (suppression de données, même fictives).
2. **Les chiffres des mockups (6 494 pages vues, 3 055 sessions…) ne sont pas reproductibles à coup sûr.** `DemoTraffic`
   tire un seed aléatoire à chaque reset. Soit tu me donnes le seed utilisé pour les mockups, soit je cherche un seed qui
   redonne ces totaux, soit on accepte des chiffres différents (les rapports, eux, restent des vrais calculs).
3. **L'instance de dev est en marque blanche** (« Acme Analytics », accent vert, via `branding.mjs` / `BrandCss`).
   Les tokens du mockup sont fixes (bleu `#0066CC`). Voir contradiction C1.
4. **Une refonte « d'après maquette » existe déjà** (PR #56 : barre haute à deux rangées, accueil en « bento »). On la
   remplace par la sidebar ; les tests Node qui figent l'ancienne structure (`workspace-shell`, `top-nav`, `home-page`,
   `site-home-page`, `home-legibility`…) seront réécrits, pas contournés.
5. **Le dossier de travail est l'instance de dev vivante** (`/srv/www/perysee`, branche actuelle `docs/readme-english`,
   avec deux modifications locales non commitées : `resources/license-keys.json` et `module-keys.json`, jamais à committer).
   Je crée la branche `feat/ui-sidebar-redesign` à partir de `develop`, je laisse ces deux fichiers hors des commits, et
   chaque `npm run build` change la version des assets de l'instance (rechargement complet au prochain clic : normal).
6. **`scripts/sync-brand.mjs` lit un autre dépôt** (`perysee-web/layers/brand/theme.json`, via `PERYSEE_WEB_DIR`) et
   **écrase** `brand-theme.json`, `brand.css` et `brand-version.json`. Modifier ces fichiers à la main serait annulé au
   prochain `brand:sync`, et modifier la source change aussi le site vitrine (landing, docs). Voir décision D1.

## 1. Correspondance mockup → route → composants Vue

Coque cible : `WorkspaceLayout.vue` (sidebar 208 px + feuille unique). Un seul composant de page `Pages/Workspace.vue`
aiguille les écrans par la prop `screen` ; je garde ce mécanisme (pas de Nuxt, pas de nouveau routeur).

| Mockup | Route (nom) | Écran `Ui::render` | Composants cibles |
|---|---|---|---|
| 01 Accueil, 01b sombre, 07 sans données, 08 chargement, 09 survol, 10 filtre | `/sites/{id}` (`sites.show`), `/sites/{id}/overview` | `sites.home` | `SiteHomePage` réécrit : `StatStrip`, `StepChart`, `WorthKnowing`, `RankList`, `ChannelBars`, `DotMap`, `FunnelPreview`, `FilterBar`, `GettingStarted` |
| 02 Trafic | `/sites/{id}/overview` (rapport principal) ou section dédiée (voir C3) | `sites.show` | `StatStrip`, `StepChart`, `GapBars` (nouveau), `WeekdayChart`, `HourChart`, `RankList` |
| 03 Sources | `/sites/{id}/sources` | `sites.show` (section) | `ChannelSparklines`, `SourcesTable`, `StackedSteps`, `RankList` |
| 13 Campagnes | `/sites/{id}/campaigns` | `sites.show` (section) | `DataTable`, `Sparkline`, `RankList` (medium) |
| 04 Pays | `/sites/{id}/countries` | `sites.show` (section) | `DotMap` avec étiquettes, `SparkGrid`, `RankList` |
| 12 Événements | `/sites/{id}/events`, `/events/properties` | `sites.show` / `event.properties` | `StackedSteps`, `DataTable`, panneau « Properties » |
| 11 Objectifs | `/sites/{id}/goals`, `/goals/{goal}` | `goals`, `goal.report` | `GoalRow` (série + taux), `WorthKnowing`, `GoalEditor` existant |
| 05 Tunnel | `/sites/{id}/funnels`, `/funnels/{funnel}` | `funnels`, `funnel.report` | `FunnelSteps` (marches + hachures), `DotPlot` (par source/appareil), `StepChart` |
| 06 Parcours | `/sites/{id}/journeys` | `journeys` | `FlowChart` (Sankey ECharts habillé), `RankList` des chemins |
| 14 Palette | ⌘K / Ctrl K partout | — | `CommandPalette.vue` + `palette.mjs` habillés, pas réécrits |
| 15 Réglages | `/settings`, `/sites/{id}/edit`, `/sites/{id}/tracking`, `/sharing`… | `settings`, `sites.form`… | `SettingsLayout.vue` (menu à 3 groupes), `FormSection` (titre à gauche / champs à droite), `ToggleRow` |
| 16 Compte | `/account/password`, `/account/security` | `auth.password`, `account.security` | `SettingsLayout`, `FormSection` |
| 17 Onboarding | `/sites/{id}/onboarding` | `sites.onboarding` | `OnboardingShell` (carte centrée, 3 étapes), `SnippetBlock` |
| 00 Identité | — | — | référence de style uniquement (en français ; l'app reste en anglais) |

## 2. Ce qui existe déjà et se réutilise

- **Polices et icônes embarquées** : Inter et JetBrains Mono en woff2 (`public/fonts`), Tabler en JSON (`@iconify-json/tabler`),
  logos IA locaux (`public/brands`). Aucun appel externe à l'exécution ; les mockups chargent Google Fonts, je ne le reprends pas.
- **Carte en carrés** : `resources/js/home/world-dots.generated.mjs` (généré par `scripts/build-world-dots.mjs` depuis
  `public/maps/world.json`) et `world-dots.mjs`. Il manque la rampe de 6 teintes par pays et les étiquettes à lignes de rappel.
- **ECharts 6** différé par chunk (`vue-charts.js`, `chart-options.mjs`, `home/chart.mjs`, `map-options.mjs`, `sankey-*.js`).
- **Bascule clair/sombre** : `color-mode.mjs` + logique de `ColorModeButton.vue` (je réutilise la logique, pas le bouton à libellé).
- **Palette** : `CommandPalette.vue`, `palette.mjs` (sites, rapports, période, filtres, actions).
- **Modules** : `ModuleSlot` (`site.report.after`, `dashboard.after`, emplacements du layout), `module-host.mjs`, entrées de menu de modules.
- **Données et logique** : `Reports`, `SeriesReport`, `DimensionReports`, `SegmentReports`, `ComparisonReliability`
  (décide si un % est affichable), `GoalReports`, `FunnelEngine`, `JourneyReports`, `EventPropertyReports`, `WhatChanged`, `SiteHome`.
- **Partage public** (`Pages/Share/Show.vue`), filtres croisés, comparaison de périodes, exports CSV, modes de mesure et leurs
  messages (`availability.sessions`, `reliability.reason`), états vides (`EmptyState.vue`), erreurs (`PageLoadError.vue`).
- **Accessibilité déjà testée** : `contrast.test.mjs`, `home-legibility.test.mjs`, tableaux exacts « View chart data ».

## 3. Données manquantes côté Laravel

Inventaire fait sur les tables agrégées. **Seuls Tunnel et Parcours exigent de lire `events`** (déjà le cas, via la file de
rapports asynchrones). Tout le reste se calcule sur `stats_daily`, `stats_hourly`, `stats_dimension_daily`,
`stats_segment_daily`, `stats_goal_daily`, sans nouvelle table.

| Besoin du mockup | Aujourd'hui | À ajouter |
|---|---|---|
| **Pages / session** | non calculé | `session_pageviews / sessions` (déjà dans `stats_daily`), `null` quand les sessions sont indisponibles |
| **Variation % par ligne** (pages, sources, pays, campagnes, événements) | seule `WhatChanged` en calcule une | second appel sur `previousPeriod`, jointure côté serveur, `percent_allowed` respecté |
| **Canaux** (Search, AI assistants, Direct, Social, Referral, Email) | inexistants ; `Sources.php` ne connaît que 6 IA, Direct, Unknown, other | **table de classification hôte → canal** côté serveur (liste fermée, testée), agrégée sur `stats_segment_daily` (source × jour) |
| Part %, variation, mini-série **par canal / par source** | absents | requête groupée source × jour |
| **« What grew »** (gain absolu par source) | une seule source (`WhatChanged`) | classement courant − précédent |
| Ventilation quotidienne **par fournisseur IA** | un appel par fournisseur | une requête `provider × jour` |
| Séries **par pays**, classement + variation | un pays à la fois | requête `country × jour` ; pages lues / sources d'un pays = deux appels filtrés pays |
| **Part Europe** et ventilation Europe / États-Unis / reste | aucun regroupement par continent | table pays → continent (liste fermée, testée) |
| **Jour de semaine** | absent | regroupement de `stats_daily` (fuseau du site) |
| **Heure du jour sur une période** | seulement un jour à la fois ; `stats_hourly` purgée plus tôt, en UTC | requête sur `stats_hourly` convertie dans le fuseau du site ; message si l'historique horaire est plus court que la période |
| **Écart quotidien vs même jour avant** | séries alignées (`rank`), delta non préparé | calcul serveur ou front (simple) |
| **Série d'événements empilée par nom**, sessions/série/variation par événement | série globale seulement | requête `event × jour` ; « sessions par événement » **non attribuable** (voir C6) |
| **Campagnes** : série, sessions, variation, sources liées, medium | valeur JSON + total seulement | regroupement `stats_dimension_daily` + `stats_segment_daily` ; **colonne « Downloads »** : voir C5 |
| **Goals** : variation vs période précédente | absente de `GoalReports::report` | second appel sur `previousPeriod` |
| **Tunnel : taux de conversion quotidien** | absent (résultat = un total sur la période) | non faisable sur une table agrégée ; voir C7 |
| **Tunnel : conversion par source / appareil** | absent | un job par valeur, ou extension de `FunnelEngine` ; voir C7 |
| **Parcours : chemins les plus courants** | `state['paths']` non exposé | exposer les chemins complets du job (déjà calculés) |
| **Carte** : rampe de 6 teintes par pays | carte à bulles / un seul ton | calcul de 5 seuils par quantiles sur les valeurs réelles |
| **« Worth knowing »** | `WhatChanged` (structure, pas phrase) ; la phrase est faite côté front | classe serveur `WorthKnowing` : règles simples, une par écran, phrases traduisibles, testées ; renvoie `null` si trop peu de données (seuils nommés) |
| **« Getting started »** (1 sur 4) | `SiteOnboardingController::status` | exposer les 4 états : site créé, script installé, première vue reçue, premier objectif |
| **Mode de mesure « pageviews »** | `totals.sessions = null` | états « sessions indisponibles » dans chaque bande de chiffres (« — », message conservé) |

Règles de « Worth knowing » prévues (toutes sur données réelles, seuil minimum, sinon pas de carte) :
Home = source qui a le plus gagné (existant `WhatChanged`) ; Traffic = nombre de jours en avance sur la période précédente ;
Sources = part des assistants IA si ≥ 10 % ; Pays = part de la région dominante ; Campagnes = campagne qui convertit le mieux ;
Objectifs = objectif principal et son taux ; Tunnel = étape qui perd le plus ; Parcours = part des sessions qui atteignent la cible.

## 4. Écrans du produit sans mockup (coque et composants des mockups, aucun style nouveau)

Tu as demandé d'ajouter fidèlement ce qui manque. Chaque écran suit la grille « titre de section à glyphe + filet »,
la bande de chiffres si pertinent, la colonne latérale de 380 px et la carte « Worth knowing » **uniquement si une règle
serveur existe** ; sinon la colonne latérale porte une liste ou une aide.

- **Rapports sans mockup** (entrées de sidebar conservées) : **Pages** (`RankList` + tableau), **Devices** (3 vues catégorie /
  marque / navigateur en segments, comme le sélecteur 24H/7D/30D), **Sessions**, **Recent activity** (liste datée, point bleu
  « ici, maintenant »), **E-mail campaigns**, **Campaign links** (formulaire en `FormSection`).
- **Gestion du site** : Tracking setup et vérification, Sharing, API tokens, Team, Site settings, formulaire de site, Pixels.
- **Instance** : Health, Configuration audit, Data & storage, Mail, Access policy, Modules (+ page de module), License, Updates.
- **Compte** : Sign-in security (2FA, codes de secours, sessions), défi 2FA.
- **Hors coque** (carte centrée comme le mockup 17) : Installation (`InstallerPage`), Connexion, Invitation, Share/Unlock, 404 / erreur.
- **Sites** (`SiteDirectory`) : liste de sites en tableau, même `DataTable`.
- **Éléments d'interface sans mockup** : sélecteur de plage de dates personnalisée et bascule « Compare » (voir C4), tiroir mobile,
  bascule clair/sombre, états de survol/focus, modales de confirmation, toasts, bandeaux de continuité/avertissements de mesure.

## 5. Écarts et contradictions à trancher

- **C1. Marque blanche contre tokens fixes.** L'instance de dev a un accent vert personnalisé ; les mockups sont bleus.
  Proposition : les tokens du mockup sont les valeurs par défaut ; `branding.mjs` ne remplace que l'accent (bleu → accent choisi)
  et recalcule ses variantes ; neutres, rayons, typo restent fixes. Tests `branding`/`brand-dark` adaptés.
- **C2. Source de vérité des tokens.** `brand-theme.json` est généré depuis `perysee-web`. Proposition (D1) : ajouter les nouveaux
  tokens du mockup dans une couche Core (`resources/css/tokens.css`, importée après `brand.css`) et ne pas toucher `perysee-web`.
  Alternative : modifier `layers/brand/theme.json` dans `perysee-web` puis `brand:sync` (le site vitrine changerait aussi).
- **C3. « Traffic » et « Home » sont presque le même écran** (mêmes chiffres, même graphique « Pageviews per day »). Le rapport
  existant `/overview` n'a plus de raison d'exister à part. Proposition : Home = `/sites/{id}`, Traffic = `/overview` (renommé).
- **C4. Les mockups n'ont ni calendrier ni bascule de comparaison**, alors que le produit les garde (DateRange, `compare=previous`,
  plafond 1 095 jours). Ajout prévu : une icône calendrier à côté de 24H/7D/30D/12M (ouvre le `UCalendar` existant) et une case
  « Compare » dans ce popover. `12M` n'existe pas aujourd'hui (presets : today / 7 / 30) : à ajouter dans `PeriodResolver`
  (365 jours, un palier par jour, dense mais fidèle à « un palier par jour »).
- **C5. « Downloads » (mockup Campagnes) suppose un objectif principal** (`download_core`). Rien dans le produit ne désigne un
  objectif « principal ». Proposition : la colonne affiche les conversions du **premier objectif actif** du site et porte son nom
  en en-tête ; sans objectif, la colonne est masquée. Même règle pour « Discover to download » sur Home (premier tunnel actif).
- **C6. Sessions par événement.** Le mockup Événements affiche « Sessions » par événement ; les agrégats rattachent les sessions
  à la première page vue, pas aux événements. Valeur non calculable sans balayer `events` : colonne masquée (signalé), sauf accord.
- **C7. Tunnel : taux quotidien et ventilation par source/appareil.** Impossibles sur tables agrégées ; ils exigent un balayage
  de `events` par job, borné par la rétention brute (90 j par défaut) et par la file de rapports (`journey-reports`, 1 job/minute).
  Proposition : la ventilation par source/appareil et le taux quotidien sont calculés **dans le même job** du tunnel (une passe,
  résultats stockés avec le rapport), jamais à l'affichage. Alternative : masquer ces deux blocs. À toi de choisir (D3).
- **C8. Tunnel et Parcours sont asynchrones** (calcul en file, sondage de statut) alors que les mockups les montrent instantanés.
  Je garde le sondage ; l'état de chargement du mockup 08 sert d'écran d'attente, plus un message « calcul en cours ».
- **C9. Colonne latérale incohérente entre mockups** : 01 (Worth knowing, Sources, Tunnel, Pages), 09 (Pages « hover to filter »
  d'abord, pas de carte), 10 (Where they are + Compare, KPI « Share of all views » à la place d'Events). Je prends 01 comme
  référence, 09 comme état de survol de la même colonne, 10 comme variante filtrée (bande de filtres + KPI adaptés).
- **C10. Mockup Pays** : « Pages read » et « Arrives from » portent « France » sans filtre visible. Interprétation : pays
  sélectionné par défaut = le premier du classement ; un clic sur la carte ou le classement change la sélection.
- **C11. Réglages** : le menu du mockup range Team / Sharing / API tokens / Email / Security / Modules / Data storage / Updates
  dans trois groupes (« This site », « Instance », « You »), alors que dans le produit Team, Sharing et API tokens sont **par
  site** et le reste par instance. Proposition : trois groupes `This site` (General, Tracking, Sharing, Team, API tokens),
  `Instance` (Email, Security, Modules, License, Data storage, Updates, Health, Audit) et `You` (Account, Sign-in security).
  Les boutons **Cancel / Save changes** du mockup supposent un enregistrement global ; les formulaires actuels s'enregistrent
  par section. Je garde l'enregistrement par formulaire et affiche les deux boutons dans l'en-tête de chaque écran de formulaire.
- **C12. Boutons dont l'action n'existe pas** : « Compare with the rest » (mockup 10), « Turn this path into a funnel »
  (Parcours → création de tunnel, petit, je l'implémente), « See the paths of these 649 » (lien vers Parcours filtré, petit),
  « Open the best day » (période d'un jour, petit), « Using a CMS? Open the guide » (`/guides/{guide}` existe). **« Compare with
  the rest »** exige une comparaison source contre le reste du trafic : pas de calcul existant → bouton masqué et signalé.
- **C13. Accessibilité des mockups eux-mêmes** (contrastes calculés) : texte discret `#6E6E73` sur panneau 5,07:1, sur fond
  général 4,54:1, **sur la teinte de barre `#EAF2FC` 4,49:1 (sous 4,5)** ; gris des séries passées `#C4C4C9` sur blanc 1,74:1 et
  `#46536B` sur sombre 2,37:1 (sous les 3:1 des éléments graphiques) ; teinte la plus claire de la carte (1,46:1) indiscernable.
  Corrections prévues sans changer l'allure : légende textuelle ou tooltip toujours présents, texte discret passé à `#686870`
  sur teinte de barre, série passée accompagnée d'un tracé en tirets et d'un libellé « Previous », carte doublée du classement
  textuel, tableaux « View chart data » conservés. À valider (D4).
- **C14. Langue** : le mockup « identité » est en français, l'interface en anglais. Je garde l'anglais pour tout le texte du produit
  (les chaînes passent par `__()` ; les fichiers de langue existants sont conservés).
- **C15. Responsive** : aucun mockup en dessous de 1440 px. Je suis la règle donnée : colonne latérale sous la principale à
  < 1100 px, sidebar en tiroir à < 768 px, rien de plus.

## 6. Ordre d'implémentation (un commit par étape, branche `feat/ui-sidebar-redesign`)

1. **Tokens** : `tokens.css` (clair/sombre, rayons 12/6/5, rampe carte, séries), `sync-brand` lu et non modifié, adaptation de `branding.mjs`.
2. **Coque** : sidebar 208 px, feuille unique, en-tête de page (titre + période + filtre), bascule de thème, tiroir mobile, suppression de la barre haute.
3. **Composants partagés** : `SectionTitle` (glyphe `M0 0H6V4H10V10H7V7H3V10H0Z`), `StatStrip`, `RankList`, `Sparkline`, `WorthKnowing`, `DataTable`, `EmptyState`, `Skeleton`, `FormSection`, `ToggleRow`.
4. **Graphiques** : `StepChart` (ECharts `step: 'middle'`, point « maintenant »), `StackedSteps`, `DotMap`, `FunnelSteps` (hachures), `FlowChart`.
5. **Serveur** (avant les écrans qui en dépendent, un test par règle) : canaux, continents, Pages/session, variations par ligne, `WorthKnowing`, jour de semaine, heure, `Getting started`.
6. **Écrans**, un par un, avec capture 1440 px, comparaison côte à côte au PNG et correction : Accueil → Trafic → Sources → Campagnes → Pays → Événements → Objectifs → Tunnel → Parcours → Réglages → Compte → Onboarding → palette ⌘K ; puis écrans sans mockup.
7. **Fin** : `npm run build`, `composer test`, `npm run test:*`, `CHANGELOG.md` + `CHANGELOG.fr.md` (règle du dépôt), liste des écarts restants.

Méthode de comparaison : Playwright (`~/tools/headless`, Chromium headless), viewport 1440, `deviceScaleFactor: 2`, même site de démo, PNG à côté
du mockup avec différence de pixels (zones, pas un score global) ; les HTML de `design/perysee-mockups/html` servent de source des valeurs exactes.

## 7. Idées notées, non codées

- Choisir l'objectif « principal » d'un site explicitement (réglage) plutôt que « le premier actif » (C5).
- Table hôte → canal éditable par l'administrateur (aujourd'hui liste fermée dans le code).
- Taux de conversion quotidien du tunnel dans une table agrégée (nouvelle agrégation) pour ne plus dépendre de `events`.
- Sessions par événement : stocker l'attribution à l'ingestion.
- Raccourci clavier `g` puis lettre pour changer de rapport ; comparaison « source contre le reste » (mockup 10).
- Série passée en pointillés par défaut sur tous les graphiques pour passer le 3:1 sans changer la couleur.

## 8. Décisions que j'attends de toi

- **D0.** OK pour `perysee:demo-reset --only=perysee.com` (et le seed des mockups si tu l'as) ?
- **D1.** Tokens dans une couche Core (`tokens.css`), sans toucher à `perysee-web` ?
- **D2.** Accent de marque blanche : seul l'accent reste personnalisable (C1) ?
- **D3.** Tunnel : calculer taux quotidien et ventilation source/appareil dans le job (C7), ou masquer ces deux blocs ?
- **D4.** Corrections de contraste (C13) acceptées, écarts minimes avec les mockups assumés ?
- **D5.** Objectif « principal » = premier actif, colonne « Downloads » nommée d'après lui (C5) ; sessions par événement masquées (C6) ?
