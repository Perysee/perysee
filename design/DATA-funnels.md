# Données serveur : Tunnel, Parcours, Getting started

Tout est additif. Les exemples viennent du site demo `perysee.com` (id 3), rapports calculés par `perysee:journey-reports`
sur 21 jours (2026-12-02 → 2026-12-22). Tout est calculé dans le job asynchrone (une seule passe), jamais à l'affichage.
Un rapport calculé avant ce changement n'a pas les nouvelles clés : le front doit les traiter comme absentes.

Où lire : `job.data` des pages `funnel.report` et `journeys` (déjà présent, ensuite renvoyé par le sondage
`/api/sites/{id}/journey-reports/{report}` dans `data`). Les props `worth` sont aussi au premier niveau de ces deux pages.

## 1. Tunnel (`job.data` d'un rapport `kind=funnel`)

Clés existantes inchangées (`entries`, `conversions`, `pending`, `conversion_rate`, `steps`, `nodes`, `links`, `coverage`).

| Clé | Forme | Note |
|---|---|---|
| `entered`, `completed` | int | alias de `entries`, `conversions` |
| `lost_per_step` | `[{label, lost}]` aligné sur `steps` | `lost` = sessions closes sans passer à l'étape suivante (= `steps[i].abandoned`) ; dernière étape = 0 |
| `daily.series` | `[{date:"Y-m-d", entries, conversions, rate\|null}]` | un point par jour local du site de la période (jours vides inclus), jour = jour d'entrée dans le tunnel |
| `daily.average` | float\|null | = `conversion_rate` |
| `by_channel` | `[{key, label, entries, conversions, rate\|null}]` | ordre fixe Search, AI assistants, Direct, Social, Referral, Email ; canaux à 0 omis ; sessions sans dimensions disponibles non comptées |
| `by_device` | `[{key, label, entries, conversions, rate\|null}]` | ordre desktop, mobile, tablet, unknown ; à 0 omis |
| `coverage.notes` | `[string]` | notes de couverture (sessions exclues, période avant la rétention) ; vide si tout va bien |
| `worth` | carte ou `null` | voir §3 |

`rate` = conversions / (entrées - sessions encore ouvertes), en %, 2 décimales ; `null` s'il n'y a aucune session close, et
`null` partout (comme `conversion_rate`) quand `coverage.status = partial`. Les comptes restent exacts.

Exemple (extrait) :

```json
{"entered":807,"completed":255,"lost_per_step":[{"label":"Home","lost":151},{"label":"Product","lost":398},{"label":"Core downloaded","lost":0}],
 "daily":{"average":31.72,"series":[{"date":"2026-12-02","entries":44,"conversions":17,"rate":38.64}]},
 "by_channel":[{"key":"Search","label":"Search","entries":259,"conversions":89,"rate":34.5},{"key":"AI assistants","label":"AI assistants","entries":207,"conversions":67,"rate":32.52}],
 "by_device":[{"key":"desktop","label":"Desktop","entries":378,"conversions":120,"rate":31.91},{"key":"tablet","label":"Tablet","entries":24,"conversions":6,"rate":25}],
 "coverage":{"status":"available","excluded_sessions":0,"raw_retention_days":90,"message":"…","notes":[]}}
```

Le filtre d'entrée garde sa sémantique (filtres évalués sur le premier événement d'entrée).

## 2. Parcours (`job.data` d'un rapport `kind=journey`)

`nodes`, `links`, `entries` inchangés. Ajouts :

| Clé | Forme |
|---|---|
| `paths` | 8 chemins complets au plus, triés par sessions décroissantes : `[{labels:[…,"Left"], steps:[{type:"path"\|"event", value}], end:"left"\|"in_progress"\|"limit", count, share}]` |
| `limit_sessions` | int : sessions au-delà de 8 actions (affichées « Depth limit ») |
| `coverage.notes` | comme ci-dessus (inclut la note de limite de profondeur) |
| `worth` | carte ou `null` |

`labels` : pages en chemin, événements par leur nom, dernier libellé « Left » / « In progress » / « Depth limit » ; `steps` n'a pas
ce dernier élément. `share` = % des entrées (1 décimale).

```json
{"labels":["/","/product","/pricing","Left"],"steps":[{"type":"path","value":"/"},{"type":"path","value":"/product"},{"type":"path","value":"/pricing"}],"end":"left","count":198,"share":24.5}
```

Point de départ : déjà choisissable par la requête `GET /sites/{id}/journeys?start_type=path|event&start_value=…`
(+ `from`, `to`, `filters[...]`) ; la prop `start` {type, value} le renvoie.

## 3. « Worth knowing » (`worth`, ou `null`)

Forme : `{key, title, body, chart:{type:"split", series:[{key,label,value}], legend:[{key,label}]}, action:{label, url}}`.
Les URL sont relatives. Les types `steps|stacked|bars` ne sont pas produits par ces deux écrans.

- Tunnel (`FunnelWorth`) : l'étape où le plus de sessions s'arrêtent, seuil `FunnelWorth::MIN_LOST = 20`. `series` : `kept` =
  sessions de l'étape suivante, `lost` = sorties. Action : Parcours démarrant à cette étape, même période et filtres.

```json
{"key":"funnel-step-to-fix","title":"Product is the step to fix","body":"398 sessions get to Product and go no further.",
 "chart":{"type":"split","series":[{"key":"kept","label":"Reached Core downloaded","value":255},{"key":"lost","label":"Left after Product","value":398}],"legend":[{"key":"kept","label":"Reached Core downloaded"},{"key":"lost","label":"Left after Product"}]},
 "action":{"label":"See the paths of these 398","url":"/sites/3/journeys?from=2026-12-02&to=2026-12-22&start_type=path&start_value=%2Fproduct"}}
```

- Parcours (`JourneyWorth`) : cible = événement le plus atteint (sinon page la plus atteinte après la première étape) ; seuils
  `MIN_ENTRIES = 50`, `MIN_REACHED = 20`. `series` = les deux routes principales jusqu'à la cible (clés `a`, `b`) ; avec une seule
  route : « Reached X » / « Did not reach it ». Action : formulaire de création de tunnel pré-rempli.

```json
{"key":"journey-reach","title":"32 % reach download_core","body":"255 of 807 sessions that start here get to download_core.",
 "chart":{"type":"split","series":[{"key":"a","label":"Straight from /product","value":139},{"key":"b","label":"Through /pricing","value":116}],"legend":[…]},
 "action":{"label":"Turn this path into a funnel","url":"/sites/3/funnels?name=%2F+→+download_core&steps[0][type]=path&steps[0][value]=%2F&steps[1][type]=path&steps[1][value]=%2Fproduct&steps[2][type]=event&steps[2][value]=download_core"}}
```

## 4. Création de tunnel pré-remplie

`GET /sites/{id}/funnels?name=…&steps[i][type]=path|event&steps[i][value]=…[&steps[i][match]=…&steps[i][label]=…]` ajoute la prop
`prefill` : `{name, steps:[{type,value,…}]}`, ou `null` si absente ou invalide (mêmes règles que le formulaire : 2 à 8 étapes).
Le formulaire s'envoie toujours vers `createUrl` (POST).

## 5. Getting started

`App\Analytics\Reporting\GettingStarted::for(Website): array` renvoie deux props à fusionner dans `sites.home` (sans appel
coûteux : une requête `goals`, plus le diagnostic collecteur seulement tant que rien n'est reçu) :

```php
Ui::render('sites.home', [... , ...app(GettingStarted::class)->for($website)]);
```

```json
{"gettingStarted":{"done":1,"total":4,"steps":[{"key":"created","label":"Site created","done":true},{"key":"installed","label":"Script installed","done":false},{"key":"view","label":"First view received","done":false},{"key":"goal","label":"First goal","done":false}]},
 "snippet":{"code":"<script defer … data-site=\"…\" data-mode=\"sessions\" …></script>","guide_url":"/guides/tracking","setup_url":"/sites/3/onboarding"}}
```

`installed` : vrai dès que `first_collected_at` existe ou que le collecteur a refusé au moins un envoi de ce site (le script
tourne). `view` : `first_collected_at`. `goal` : au moins un objectif (même archivé). `snippet` est exempté de la mise en
relatif par `Ui::render` (clé `snippet`), le code garde l'URL absolue du script.
