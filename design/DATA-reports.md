# Contrat des props de rapports (serveur -> front)

Tout est **additif** : les props Inertia et l'API `/api/v1` existantes gardent leur forme. Chaque valeur vient des tables
agrégées (`stats_daily`, `stats_hourly`, `stats_dimension_daily`, `stats_segment_daily`, `stats_goal_daily`), jamais de `events`.
Code : `app/Analytics/Reporting/{SectionReports,RowTrends,ChannelReports,Channels,Continents,CountryReports,CampaignReports,TrafficReports,GoalTrends}.php`
et `app/Analytics/Insights/`. Tests : `tests/Feature/ReportTrendsTest.php`, `tests/Unit/ChannelsTest.php`.

## Règles communes

- **`compare=previous` est requis** pour toute valeur « précédente » (`previous`, `change`, `gap`, `whatGrew`, `worth` d'accueil et de
  trafic, variations d'objectifs). Sans lui : `previous = null`, `change = null`, `gap = null`, `whatGrew = []`, et **aucune requête
  sur la période précédente** (test `ComparisonReportTest`). L'accueil l'applique déjà par défaut (`compare=off` pour le couper) ;
  les autres écrans doivent envoyer `compare=previous` dans l'URL.
- **`change`** = variation en % entier `round((courant - précédent) / précédent * 100)`, `null` quand le précédent vaut 0 ou quand
  le verdict serveur (`ComparisonReliability`) refuse le pourcentage. Une période qui inclut aujourd'hui (`current_period`) reste
  affichée comme sur l'accueil actuel, avec `provisional: true`.
- **`rowChange`** (écrans de section) / `pagesPerSession.reason` : `{percent_allowed, reason, provisional}`. `reason` vaut `null`,
  `current_period`, `previous_zero`, `config_change`, `rebuilding`, `unavailable`, `partial_coverage`, `not_applicable`, ou
  `no_comparison` (pas de `compare`). Métrique : pages vues (événements pour la page Events, sessions pour entrées/sorties).
- **`days`** : liste des dates locales de la période (`["2026-10-12", ...]`). Les `series` entières des lignes ont cette longueur
  et cet ordre. Période `today` : une seule date (lecture horaire du jour inchangée, garde « 24H » = `today`).
- **Période `12m`** : `period=12m` = 365 jours locaux se terminant aujourd'hui (`from = aujourd'hui - 364`), granularité `day`,
  une marche par jour. `today`, `7d`, `30d` inchangés. Plafond de 1 095 jours inchangé.
- Sessions indisponibles (mode pages vues) : `sessions`, `rate`, `conversions`, `pagesPerSession.value` valent `null`.
- Textes visibles (`title`, `body`, `label`, noms de canaux) passent par `__()` en anglais.
- Filtres croisés (`filters[...]`, `source_group=ai`) : toutes les valeurs ci-dessous les respectent (lecture sur les tables segments).
  Le filtre `country` accepte au plus 20 valeurs.

## Écran `sites.home` (`/sites/{id}`)

Props existantes inchangées (`sources`, `countries`, `goal`, `funnels`, `changed`, `now`, `comparison`...). Ajouts :

| Prop | Forme |
|---|---|
| `days` | `string[]` |
| `channels` | voir « Canaux » |
| `topPages` | 7 lignes `{value, count, previous, change}` |
| `pagesPerSession`, `gap`, `weekdays`, `hours` | voir « Trafic » |
| `rowChange` | verdict (pages vues) |
| `worth` | insight `growing-source` ou `null` |

`funnelPreview` : déjà fourni par `funnels.first` (inchangé). `gettingStarted` : non fait ici (autre agent).

## Écran `sites.show` sans section (`/sites/{id}/overview`, « Traffic »)

Props existantes inchangées. Mêmes ajouts que l'accueil (`days`, `rowChange`, `topPages`, `pagesPerSession`, `gap`, `weekdays`,
`hours`) plus `topSources` (7 lignes `{value, count, previous, change, label, provider, category, icon}`) ; `worth` = insight
`days-ahead` ou `null`.

### Trafic

```jsonc
"pagesPerSession": {"value": 2.0, "previous": 2.78, "change": -28, "percent_allowed": true, "reason": null},
// value = pages vues des sessions mesurées / sessions ; null si sessions indisponibles. Avec filtres : pages vues / sessions de la sélection.
"gap": {                                  // null si période horaire (today) ou précédent indisponible
  "days": [{"date": "2026-10-16", "current": 10, "previous": 20, "gap": -10}],   // aligné par rang de jour
  "ahead": 6, "behind": 1, "total": 7, "delta": 20                              // delta = somme des écarts
},
"weekdays": [{"day": 1, "label": "Mon", "count": 10, "days": 1}, /* ... 7 entrées, ISO 1 = lundi */],  // null si période horaire
"hours": {"available": true, "reason": null, "timezone": "Europe/Paris", "values": [/* 24 entiers, heure locale 0..23 */], "covered": 70, "expected": 70}
// available:false -> values:null, reason "hourly_history_short" (stats_hourly, purgée plus tôt, compte moins de vues que stats_daily sur la période)
//                    ou "not_applicable" (filtre d'événement). covered = vues horaires, expected = vues journalières.
```

## Écran `sites.show` section `sources`

`dimensionReport.data[]` (existant `{value, count, label, provider, category, icon}`) gagne :
`previous` (int|null), `change` (int|null), `series` (int[] de la longueur de `days`, pour les 50 premières lignes, sinon absent),
`channel` (`search|ai|direct|social|referral|email`), `channelLabel`. Nouvelles props :

```jsonc
"channels": [   // toujours 6 entrées, dans cet ordre
  {"key": "search", "label": "Search", "count": 40, "share": 57.1, "previous": 20, "change": 100,
   "series": [{"date": "2026-10-12", "count": 20}, ...]}   // une entrée par jour, même longueur que days
],
"whatGrew": [{"value": "google.com", "label": "google.com", "gain": 20, "count": 40, "previous": 20, "channel": "search"}],  // top 7, gain > 0, [] sans compare
"days": [...], "rowChange": {...},
"worth": null | {"key": "ai-share", ...}   // voir Insights
```

`share` = part des vues de la période (1 décimale). Classification (`Channels`, liste fermée, testée) : assistants IA via
`Sources::PROVIDERS` ; `Direct` et `Unknown` -> direct ; moteurs (google, bing, duckduckgo, ecosia, qwant, yahoo, baidu, yandex, brave,
startpage...) ; réseaux (facebook, instagram, linkedin, twitter/x/t.co, reddit, news.ycombinator.com, youtube, mastodon, producthunt...) ;
e-mail = source nommée e-mail/newsletter/mailchimp/webmail... **ou** source dont toutes les campagnes UTM de la période (et de la
précédente) ont un `utm_medium` e-mail (`email`, `e-mail`, `mail`, `newsletter`, `emailing`) ; le reste = referral. Le medium est lu
dans la dimension `campaign` (JSON `{"source","medium","campaign"}`).

## Section `countries`

`dimensionReport.data[]` : `previous`, `change`, `series` pour les **8 premières** lignes. Props :

```jsonc
"continents": {"countries": {"FR": "EU", "US": "NA"},            // code pays -> continent, pour les pays vus
               "totals": [{"key": "EU", "label": "Europe", "count": 35, "share": 50.0, "previous": 25, "change": 40}]},  // trié, part des vues à pays connu
"regionShare": {"key": "EU", "label": "Europe", "count": 35, "share": 50.0, "europe": 50.0} | null,   // région dominante ; europe = part Europe
"regionSeries": [{"key": "EU", "label": "Europe", "data": [{"date": "...", "count": 35}]},
                 {"key": "US", "label": "United States", "data": [...]}, {"key": "other", "label": "Elsewhere", "data": [...]}],
                 // région dominante, États-Unis (absent si la région dominante est l'Amérique du Nord), reste
"countryDetail": {"selected": "FR", "name": "France", "pages": [{"value": "/", "count": 429}], "arrivesFrom": [{"value": "google.com", "count": 604, "label": "...", ...}]},
                 // selected = period.filters.country[0], sinon le 1er du classement ; 5 lignes au plus
"worth": null | {"key": "dominant-region", ...}
```

Régions et carte ignorent le filtre `country` (il ne fait que sélectionner). Les pays inconnus (`Unknown`) ne comptent dans aucune région.

## Section `events`

`dimensionReport.data[]` : `previous`, `change` (sur les événements personnalisés), `series` (50 premières lignes). Pas de sessions par événement
(non calculable). Prop :

```jsonc
"events": {"stack": {"series": [{"key": "download_core", "label": "download_core", "data": [{"date": "...", "count": 3}]}, /* 3 noms au plus, puis */
                                {"key": "other", "label": "Other", "data": [...]}],     // « other » seulement s'il reste des noms
                     "legend": [{"key": "...", "label": "..."}]},
           "names": 3,                                         // noms distincts
           "perSession": {"value": 0.34, "previous": 0.36, "change": -7}}   // événements / sessions
```

## Section `campaigns`

```jsonc
"campaigns": {
  "primaryGoal": {"id": 7, "name": "Core downloaded"} | null,      // premier objectif actif par nom (comme l'accueil)
  "total": 6,                                                      // campagnes distinctes
  "sessionsAvailable": true,
  "rows": [{"campaign": "core-launch" | null, "label": "core-launch", "sources": ["linkedin", "newsletter"], "medium": "email",
            "views": 201, "previous": 150, "change": 34, "sessions": 96 | null, "series": [int...],        // series : length(days)
            "goalConversions": 16 | null,                                                                   // null sans objectif ou sans sessions
            "values": ["{\"source\":...}"]}],     // valeurs brutes de la dimension, à passer à filters[campaign][]
  "mediums": [{"medium": "email" | null, "count": 360, "previous": 320, "change": 11}]
},
"worth": null | {"key": "best-campaign", ...}
```
Une ligne regroupe toutes les (source, medium) d'un même `utm_campaign` ; `medium` = le plus vu. `campaign: null` = tags sans nom de campagne.
`dimensionReport` reste la liste brute (valeurs JSON). `sessions` vient de `stats_segment_daily` (donc de la rétention des segments).

## Section `pages`

`dimensionReport.data[]` : `previous`, `change` (pas de `series`). Entrées/sorties : verdict sur les sessions.

## Écran `goals`

Chaque élément de `goals[]` actif gagne (les archivés gardent leur forme) :
`conversions` (sessions converties, `null` hors mode sessions), `hits`, `sessions`, `rate` (% , 1 décimale, `null` si indisponible),
`previous`, `previousRate`, `change` (% sur les conversions), `series: [{date, conversions, hits, sessions}]`. Props : `worth` (`main-goal` ou `null`).

## Écran `goal.report`

`report` inchangé (`series`, `totals`, `breakdown`...). Ajouts :

```jsonc
"trend": {"conversions": {"value": 6, "previous": 4, "change": 50}, "sessions": {...}, "rate": {"value": 30.0, "previous": 20.0, "delta": 10.0, "change": 50},
          "percent_allowed": true, "reason": null},
"worth": null | {"key": "main-goal", ...}
```

## Insights (`worth`)

Prop `worth` : `null` (trop peu de données, seuils en constantes nommées des classes) ou :

```jsonc
{"key": "days-ahead", "title": "Ahead 20 days out of 30", "body": "1,444 pageviews more, added up day after day.",
 "chart": {"type": "steps" | "stacked" | "bars",          // "split" est dans le contrat mais aucune règle ne l'émet aujourd'hui
           "series": [{"key": "current", "label": "This period, running total", "data": [{"date": "2026-10-12", "count": 10}]}],
           "legend": [{"key": "current", "label": "This period, running total"}]},
 "action": {"label": "Open the best day, Oct 12", "url": "/sites/1/overview?from=2026-10-12&to=2026-10-12", "complete": true}}
```
`action.complete` n'existe que pour le filtre de région (faux si la région compte plus de 20 pays vus : le filtre ne porte que les 20 plus gros).

| Écran | Clé | Règle (seuil) | Chart |
|---|---|---|---|
| home | `growing-source` | source au plus gros gain (`WhatChanged`, >= 10 % et >= 5), en hausse ; compare requis ; période >= 2 jours | steps : courant / précédent de la source |
| traffic | `days-ahead` | jours en avance > moitié, cumul > 0, `MIN_DAYS = 7` | steps : cumuls courant / précédent ; action = meilleur jour |
| sources | `ai-share` | part IA >= `MIN_SHARE = 10` %, >= `MIN_VIEWS = 20` ; nul si déjà filtré IA/source | stacked par assistant ; action `source_group=ai` |
| countries | `dominant-region` | région >= `MIN_SHARE = 50` % des vues à pays connu, `MIN_VIEWS = 20` | stacked région / États-Unis / ailleurs ; action filtre pays |
| campaigns | `best-campaign` | meilleur taux conversions/sessions du premier objectif, `MIN_SESSIONS = 5` | bars : vues par jour |
| goals, goal.report | `main-goal` | taux du premier objectif (page `goals`) ou de l'objectif ouvert, `MIN_SESSIONS = 5`, conversions > 0 | bars : conversions par jour |

Tunnel / Parcours : non écrits ici (autre agent).
