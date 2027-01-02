# Journal des modifications

Les changements notables de Perysee Core, écrits pour celles et ceux qui l’utilisent. Chaque version dit ce qui change pour une instance ; la plus récente vient en premier.

## [Unreleased]

## [0.35.4] - 2027-01-02

> Sauvegarde et restauration complètes, collecte et rapports plus fiables.

### Ajouté

- Le nombre d'événements qu'une adresse peut envoyer par site se règle avec `PERYSEE_COLLECT_RATE_LIMIT` (120 par défaut) et `PERYSEE_COLLECT_RATE_SECONDS` (60 par défaut).
- La vérification de l'installation indique quand des requêtes sont écartées parce qu'elles viennent d'un robot.
- `php artisan perysee:backup` écrit une archive unique avec la base, les tables des modules, les fichiers privés, les modules, le fichier d'environnement et la clé d'application, lisible par son seul propriétaire. Les tables d'une autre application partageant la base ne sont ni sauvegardées ni touchées.
- `php artisan perysee:restore <archive>` remet cette archive en place, sur le même serveur ou un autre : les sommes de contrôle, la version, la série MariaDB et la clé d'application sont vérifiées d'abord, une archive d'un Perysee plus récent est refusée et une confirmation est demandée.

### Modifié

- Les robots, les navigateurs sans interface et les requêtes sans nom de navigateur ne sont plus comptés par le collecteur ni par les Web Vitals, comme c'était déjà le cas pour les pixels et les visiteurs du jour. Le nombre de pages vues peut baisser. Les téléphones Cubot sont comptés. Les compteurs des robots d'IA ne changent pas.
- Traceur 1.7.0 : les navigateurs automatisés n'envoient rien, et les événements sont renvoyés après une réponse 500, 502 ou 504.
- Un appel ne relit plus le site ni le sel du jour dans la base quand le cache est un cache fichier, Redis ou Memcached. Une modification faite directement dans la base est prise en compte en cinq minutes au plus.
- Les sels et empreintes des jours passés ne sont plus détruits que par le planificateur : gardez la tâche cron active.
- `install.sh --mode docker --upgrade` enregistre la base dans `<dossier>/backups/` avant de reconstruire, et s'arrête si cela échoue.
- Une mise à jour est refusée avant tout changement quand la nouvelle version ne prend pas en charge la version de MariaDB du serveur.
- Perysee est testé sur chaque couple PHP 8.3 ou 8.4 avec MariaDB 10.11, 11.4 ou 11.8, et toujours sur PHP 8.5.
- La mise à jour ajoute des index à la base. Sur une grosse installation, elle prend plus de temps que d’habitude.

### Corrigé

- Une invitation à un site n'est désormais acceptée que tant que la personne qui l'a envoyée peut encore gérer les membres du site. Retirer ou rétrograder un membre, ou son départ, révoque les invitations qu'il a envoyées ; renvoyer une invitation en fait celle de la personne qui la renvoie.
- Un même envoi qui arrive deux fois au même instant n'est enregistré qu'une fois.
- Un événement envoyé en retard compte son visiteur le jour où il a eu lieu.
- Le dump PHP de la base lit désormais toutes les tables au même instant et n'arrondit plus les nombres décimaux à 14 chiffres.
- Des paramètres de campagne anormalement longs ne peuvent plus arrêter la consolidation des statistiques. Un événement que la base refuse est mis de côté, et les autres sont comptés.
- Les événements bruts expirés sont supprimés au rythme où ils expirent : un site fréquenté n'est plus limité à 1 000 événements toutes les cinq minutes.
- La suppression d'un gros site ne suspend plus le reste de la rétention pendant qu'elle se déroule, et ne peut plus laisser derrière elle des événements du site supprimé.
- Les chiffres de performances web, de lecture, des robots d'IA et de visiteurs quotidiens expirent désormais avec la rétention des statistiques, même pour un site qui ne reçoit plus rien, et `perysee:purge stats` les inclut.
- La consolidation, les purges, les rapports filtrés, le calcul des tunnels et la reconstruction des statistiques croisées lisent beaucoup moins la base, ce qui compte à mesure que l'historique grandit.

## [0.35.3] - 2027-01-02

> Les écrans correspondent de nouveau à la maquette, et le tableau des campagnes tient sur un téléphone.

### Corrigé

- Sur téléphone, le tableau des campagnes tient de nouveau dans l'écran : les colonnes d'objectif et d'évolution étaient coupées.
- Les tableaux des rapports, l'en-tête des modules, les étapes d'installation et la largeur de la page correspondent de nouveau à la maquette.

## [0.35.2] - 2027-01-01

> Les titres des cartes des réglages rejoignent les autres titres.

### Corrigé

- Les titres des cartes des réglages ont la même graisse que les autres titres.

## [0.35.1] - 2027-01-01

> Les titres en Manrope sur tous les écrans.

### Corrigé

- Les titres sont bien en Manrope sur tous les écrans.

### Modifié

- Le nom Perysee à côté du logo passe en Manrope.

## [0.35.0] - 2027-01-01

> De nouvelles polices, et Péry en icône d’onglet.

### Modifié

- Nouvelles polices : Manrope pour les titres, Rethink Sans pour le texte.
- Les étapes d’installation d’un nouveau site redeviennent trois barres nommées, comme sur la maquette.
- L’icône de l’onglet est Péry. Une instance en marque blanche garde la sienne.

## [0.34.1] - 2027-01-01

> Péry montre qu’une réponse arrive.

### Ajouté

- Péry a un dessin pour une réponse qui arrive, utilisé par le module assistant.

## [0.34.0] - 2027-01-01

> Un nouveau design, et Péry, le chat de Perysee.

### Ajouté

- Péry, le chat de Perysee, sur la page d’installation du suivi, la page introuvable et un accueil encore vide. Une instance en marque blanche ne l’affiche jamais.

### Modifié

- Les boutons, menus et onglets partagent les mêmes formes plus rondes, et les panneaux reposent sur un gris neutre.
- Le menu, les en-têtes de page, les tableaux des rapports, les réglages et les étapes d’installation sont redessinés avec les mêmes composants que le reste de l’interface ; les chiffres, les graphiques et les adresses ne changent pas. Sur téléphone, le menu s’ouvre dans un panneau que la touche Échap referme.

### Sécurité

- Mise à jour de bibliothèques PHP visées par des avis de sécurité, dont une injection de commandes SMTP dans la vérification des adresses e-mail.

## [0.33.0] - 2026-12-25

> Le taux de rebond et les visiteurs par jour, sans cookie.

### Ajouté

- Les visiteurs par jour, coupés par défaut, par site : comptés sans cookie avec un sel détruit chaque jour ; une période est la somme de ses jours.
- Le taux de rebond d’un site qui mesure les sessions : sur l’accueil et le trafic, par page d’entrée et par source, et dans l’API.

## [0.32.0] - 2026-12-25

> Lecture des pages, robots d’IA, objectifs chiffrés et filtre du trafic parasite.

### Ajouté

- Un rapport Robots IA : quels robots des services d’IA lisent vos pages, comptés côté serveur par l’extension WordPress.
- Trafic parasite : ouvrez votre site avec ?perysee=ignore pour ne plus compter votre navigateur, et listez les référents à refuser dans les réglages du site.
- Un objectif chiffré par mois sur un objectif : ce qui est fait, l’écart avec le rythme régulier et la fin de mois projetée.
- Liens cassés, Erreurs et Performance reprennent le cadre des autres rapports : boutons de période, bandeau de chiffres, courbe et colonne latérale.
- Un rapport Lecture : le temps passé à l’écran par page et jusqu’où elle est lue. Coupé par défaut, par site.

### Modifié

- Les badges sont partout des pastilles douces : un fond teinté et un point pour l’état, sans contour.
- Liens cassés, Erreurs et Performance s’ouvrent sur un total, son évolution sur la période précédente et une courbe par jour. Un clic sur une ligne ouvre son détail.
- Erreurs : les nouvelles sont signalées, la première apparition est affichée, et une erreur peut être marquée résolue ; elle revient si elle se reproduit.
- Performance : les pages les plus lentes viennent en premier, chaque mesure montre son évolution et un conseil, et le rapport s’exporte en CSV.
- L’accueil d’un site liste les nouvelles erreurs, les nouveaux liens cassés et les pages ralenties des sept derniers jours.

## [0.31.0] - 2026-12-24

> Liens cassés, erreurs JavaScript et Web Vitals.

### Ajouts

- Une page « Performance » : les Web Vitals (chargement, réactivité, stabilité) de chaque page sur les appareils des visiteurs, notés bon, à améliorer ou mauvais. Coupé par défaut, à activer dans les réglages du site ; rien n’est enregistré comme événement (aussi `GET /api/v1/performance`).
- Une page « Errors » : les erreurs JavaScript que vivent les visiteurs, avec leur place dans le code, les pages et les navigateurs. Coupé par défaut, à activer dans les réglages du site (aussi `GET /api/v1/errors`).
- Une page « Broken links » : les adresses introuvables et d’où viennent leurs liens (tracker 1.5.0, avec « Pages not found » activé ; aussi `GET /api/v1/broken-links`).
- Un préréglage « WordPress » à la création d’un jeton d’API coche ce que lit l’extension ; la connexion en un clic donne désormais exactement cela.

## [0.30.0] - 2026-12-24

> Des courbes lisses, une carte vivante et des écrans e-mail plus nets.

### Ajouts

- La carte du monde s’anime : des traits partent des pays qui visitent le plus vers votre site, d’autant plus souvent que le pays est actif. Elle rejoue les visites de la période affichée, et reste immobile pour qui demande moins d’animations à son système.

### Changements

- Les graphiques dessinent des courbes lisses au lieu d’escaliers, sans jamais passer sous zéro ni inventer de pic.
- Les écrans e-mail sont plus nets : un pixel se crée dans un panneau latéral, chaque pixel est une ligne qui se déplie sur son code, et le générateur de liens montre le lien à côté du formulaire.

### Corrections

- Aux couleurs de Perysee, l’aplat sous une courbe redevient une teinte légère au lieu d’un bloc plein.

## [0.29.0] - 2026-12-24

> WordPress en un clic, et une barre latérale en deux colonnes.

### Ajouts

- L’extension WordPress se connecte en un clic : vous vous connectez, choisissez le site et acceptez, et elle reçoit un jeton en lecture seule (extension 0.3.0).
- L’API donne le nombre, les montants et les propriétés d’un événement, pour les ventes par produit ou les pages introuvables par adresse.

### Changements

- La barre latérale passe en deux colonnes : une barre de rubriques avec la recherche, le thème et le compte, et à côté les pages de la rubrique ouverte. Le logo de l’instance est au-dessus des deux, le sélecteur montre l’icône du site et la page en cours est marquée sans ombre.
- Sur grand écran, le bouton « Ask » de l’assistant rejoint la barre de rubriques au lieu de flotter sur la page.
- La liste des sites est une feuille d’un seul tenant, avec un trait entre les sites, et sa ligne de résumé se lit comme une phrase.
- Tous les sites : la recherche est dans l’en-tête, les lignes ont la même hauteur et un site silencieux a sa colonne.

## [0.28.1] - 2026-12-24

> Connexion plus sûre, consolidation plus solide et première page plus légère.

### Sécurité

- Les bibliothèques tierces passent à des versions sans faille de sécurité connue.
- Les essais de connexion sont aussi limités par adresse et par compte, sans vous bloquer depuis une adresse que vous utilisez déjà.
- La page Santé signale un proxy inverse non déclaré, qui fait compter tous les visiteurs comme un seul.

### Corrections

- Une page dont l’hébergeur a refusé un fichier attend quelques secondes avant de se recharger, au lieu d’échouer de nouveau aussitôt.
- Le nom en marque blanche reste sur une ligne sur les écrans de connexion, et le bouton de la double authentification reste aligné quand un code est refusé.
- Un événement mis de côté ne retient plus la clôture des sessions, les purges, les alertes ni les rapports filtrés.
- La première page charge deux fois moins de JavaScript sur une instance sans module.
- Les erreurs de formulaire sont en rouge, un ancien lien d’invitation s’explique, et la vue partagée garde le nom du site sur une ligne.
- Un événement impossible à consolider ne bloque plus les rapports de tous les sites : il est mis de côté et signalé sur la page Santé.
- Une tâche planifiée interrompue par l’hébergeur n’empêche plus les suivantes de s’exécuter.

### Changements

- Les rapports filtrés répondent beaucoup plus vite sur un site très visité (MariaDB).
- Les rapports filtrés se chargent avec moins de requêtes.

## [0.28.0] - 2026-12-23

> Une interface plus calme : un seul trait, une barre latérale discrète, des pages qui tiennent sur téléphone.

### Changements

- L’assistant (1.5.1) a un nouveau chat : une seule feuille comme le reste de Perysee, chaque question en titre, des courbes en escalier, les chiffres comparés côte à côte avec leur évolution en pourcentage, un seul champ de saisie et des dates lisibles.
- Le bouton « Ask » de l’assistant quitte la barre latérale et flotte en bas à droite de la page.
- La barre latérale n’affiche plus de barre de défilement ni de trait au-dessus de son pied. Le choix du thème est à côté de la recherche, et les réglages s’ouvrent depuis le menu du compte.
- Séparateurs, cartes, boutons et pastilles partagent la même couleur de trait ; seuls les champs, les cases et les interrupteurs gardent un contour plus marqué.
- Sur téléphone, les pages de réglages et de santé n’élargissent plus l’écran, les sources, les campagnes et les objectifs tiennent dedans, et le flux des sessions défile au lieu de se superposer.
- La vue publique partagée adopte la nouvelle interface : une feuille avec le site, la période et le choix clair ou sombre, les chiffres, la courbe en escalier et les rapports en onglets, le premier étant ouvert d’emblée.

### Corrections

- Les pages des modules sont bien mises en page : le titre d’Annotations, les boutons de configuration et, sur téléphone, les boutons de période. Le choix du thème passe à côté de la recherche, pour laisser sa place à un logo large.

## [0.27.0] - 2026-12-22

> Une nouvelle interface : une barre latérale, une seule feuille et des courbes qui montent par marches.

### Changements

- Les objectifs, les tunnels et les parcours s’ouvrent sur les 30 derniers jours comme les autres rapports ; le champ de recherche de la palette, les avatars de l’équipe, les libellés du flux de sessions et les pages des propriétés d’événement et de la vérification d’installation sont harmonisés avec la nouvelle interface.
- La barre du haut laisse place à une barre latérale avec les rapports d’un site, le sélecteur de site, la recherche et le compte, et les pages s’ouvrent dans une seule feuille. Les thèmes clair et sombre partagent les couleurs du site web. La bascule de thème se trouve à côté de l’icône des réglages, en bas de la barre latérale.
- Le tunnel montre ses étapes en escalier, avec les sessions perdues à chaque étape hachurées, son taux de conversion jour par jour et ses résultats par source et par appareil. Un parcours dessine son flux en rubans proportionnels et liste les chemins les plus fréquents ; les deux ont une carte « À savoir ».
- Les graphiques, la carte, les barres et la carte « À savoir » suivent la couleur d’accent d’une instance en marque blanche au lieu de rester bleus.
- Les pages, les appareils, les sessions et l’activité récente utilisent le même cadre de rapport, les mêmes onglets et les mêmes classements que les autres rapports.
- Les réglages se lisent en groupes titrés avec leurs champs à côté ; la page du compte et le guide d’installation suivent, et le guide s’ouvre seul, sans la barre latérale.
- Un site sans première visite montre comment installer le script et ce qui reste à faire ; l’accueil filtré montre sa part de toutes les vues, les pages lues et la provenance géographique. Un rapport qui tarde à charger affiche un squelette grisé, et les filtres se placent dans une bande teintée avec un lien « Tout effacer ». Survoler une page de l’accueil propose de filtrer dessus.

### Ajouts

- Les rapports montrent la variation par rapport à la période précédente sur chaque ligne des pages, sources, pays, campagnes et événements, avec une petite courbe par jour là où l’écran a la place pour une. Une nouvelle période de 12 mois lit 365 jours, une marche par jour.
- Les sources sont regroupées en canaux (recherche, assistants IA, direct, réseaux sociaux, sites référents, e-mail), avec une part, une variation et une courbe chacun, et un classement des sources qui ont gagné le plus de vues.
- Le trafic montre les pages par session, l’écart avec le même jour avant, les vues par jour de la semaine et par heure de la journée (quand l’historique horaire couvre la période).
- Les pays sont regroupés par continent, avec les pages lues et les sources d’un pays. Les campagnes montrent leurs sources, leur medium, leurs sessions et les conversions du premier objectif, et les objectifs montrent leur variation et leur taux. Chaque écran peut porter une phrase utile, tirée de vos propres chiffres par des règles fixes.

## [0.26.0] - 2026-12-17

> Les modules peuvent rejoindre les menus de rapports d’un site au lieu d’ajouter des onglets à la barre du haut.

### Ajouts

- Un module peut placer sa page dans le menu Traffic, Audience ou Behavior d’un site, comme il le peut déjà dans Email, au lieu d’ajouter un onglet à la barre du haut.

## [0.25.0] - 2026-12-17

> Le script de mesure suit les formulaires et la recherche interne, et un module peut répondre sur une adresse courte `/l/<code>`.

### Ajouts

- Le script de mesure peut suivre les formulaires d’un site (commencés, envoyés, champs refusés, abandonnés) et sa recherche interne (le terme, mis en minuscules et coupé, et l’absence de résultat), chacun activé dans les réglages du site. Il ne lit jamais ce qui est tapé dans un champ, et un terme peut contenir des données personnelles : laissez la recherche désactivée si vos visiteurs y décrivent leur situation.
- Un module peut placer sa page dans le menu Email d’un site, et dessiner un code QR sur l’instance, sans rien envoyer à un tiers.
- Un module peut répondre sur une adresse courte, `/l/<code>`, sans session ni cookie, pour les liens qu’il garde. Un seul module la tient à la fois.

## [0.24.0] - 2026-12-16

> Les e-mails ont leur section, et un pixel peut porter le consentement donné par ses destinataires à leur inscription.

### Ajouts

- Un groupe Email dans la navigation d’un site, entre Behavior et Live. « E-mail campaigns » montre les ouvertures de vos e-mails par campagne, la part passée par un proxy de messagerie et les pages vues amenées par les liens marqués de la même campagne, puis les pixels du site. « Campaign links » construit les liens d’un e-mail avec leurs balises UTM, pour le mesurer sans pixel.
- Un pixel d’e-mail peut porter le consentement de ses destinataires : l’expéditeur atteste qu’ils l’ont donné à l’inscription, et où. Ses chargements sont alors enregistrés avec ce consentement, y compris sur un site qui exige le consentement, et l’attestation est gardée dans le journal d’accès. Elle peut être retirée à tout moment.
- À la création d’un pixel d’e-mail, une phrase prête pour la case à cocher d’un formulaire d’inscription, en anglais et en français, demande leur consentement aux abonnés.
- Le code d’un pixel d’e-mail se copie pour Brevo, Mailchimp ou MailerLite, dans une condition qui ne le fait charger qu’aux contacts qui ont accepté, avec la campagne de l’e-mail déjà dans son adresse.

### Changements

- Les pixels d’un site quittent le menu Manage pour la section Email ; leur ancienne adresse y mène. Dans l’espace de travail, un lien Email ouvre la liste de tous les pixels.
- L’audit de configuration ne compte plus les pixels d’e-mail dont le consentement est attesté.

## [0.23.0] - 2026-12-16

> Les rapports deviennent des fichiers PDF à la marque de chaque client, et des pixels de suivi mesurent là où aucun script ne tourne.

### Ajouts

- Les rapports imprimables des modules (rapports client, attestations de conformité, rapports programmés) se téléchargent en PDF, produit par Perysee lui-même sur tout hébergement, avec le logo, la couleur et le nom de la marque.
- Les e-mails de rapport des modules peuvent joindre leur PDF ; s’il ne peut pas être produit, l’e-mail part avec son seul lien.
- Depuis l’accueil ou les réglages, la palette de commandes (Ctrl+K) trouve les rapports de chaque site, y compris ceux des modules, dès que l’on tape.
- Les modules peuvent donner des mots-clés à leurs entrées de menu : la palette les trouve aussi sous d’autres mots (par exemple « ventes » pour Ventes).
- Pixels de suivi, gratuits pour tous les sites : une image à placer dans un e-mail, dans une page pour les visiteurs sans JavaScript ou sur une autre plateforme, qui enregistre un événement ou une page vue à chaque chargement. Chaque pixel montre ses chargements par jour, la part venue d’un proxy d’images de messagerie et ses campagnes (`?c=`).
- L’audit de configuration compte les pixels placés dans des e-mails, un point d’attention avec le profil CNIL : mesurer l’ouverture d’un e-mail demande le consentement de son destinataire.
- L’API de lecture donne les pixels de suivi d’un site et les chargements de chacun par jour et par campagne, avec la part passée par un proxy d’images de messagerie (`GET /api/v1/pixels`, avec un jeton qui a le nouveau droit « Tracking pixels »).

## [0.22.2] - 2026-12-15

> L’installateur cPanel programme lui-même sa tâche cron, et se présente.

### Changements

- L’installateur s’ouvre sur le logo de Perysee et les adresses de la documentation, du support et du code source.

### Corrections

- Sur les hébergements cPanel sans module Cron (CloudLinux, comme o2switch), l’installateur ajoute la tâche cron du planificateur par crontab, puis vérifie qu’elle est en place.
- Quand l’hébergeur choisit lui-même la version de PHP (sélecteur PHP de CloudLinux), l’installateur la lit et indique quelle version choisir si elle est antérieure à 8.3.

## [0.22.1] - 2026-12-14

> Les cartes des sites gardent leur état lisible.

### Corrections

- Une carte de site s’agrandit quand son état passe sur deux lignes, au lieu de le couper.

## [0.22.0] - 2026-12-13

> Des mises à jour qui s’installent la nuit, et qui vous le disent.

- Settings › Updates peut installer seul les nouvelles versions, dans une fenêtre de deux heures la nuit : les correctifs seuls par défaut, ou les correctifs et les nouvelles fonctionnalités. Jamais une nouvelle version majeure.
- Les modules installés depuis le catalogue suivent le même réglage : chacun est désactivé, mis à jour puis réactivé, et reste désactivé si la nouvelle version ne peut pas démarrer.
- Les administrateurs sont prévenus par e-mail, et sur les canaux qu’ils choisissent, quand une nouvelle version sort et quand une mise à jour s’est terminée, avec son résultat.
- Un badge « Update available » apparaît dans la barre, et le bouton Update de la page Modules ne demande plus de désactiver le module au préalable.

## [0.21.0] - 2026-12-13

> Interrogez l’assistant depuis les rapports.

- Les tuiles de l’accueil d’un site portent un bouton Ask qui ouvre l’assistant sur la question de la tuile et la période affichée.
- Les modules peuvent lire les tunnels, les visites des dernières minutes et des répartitions filtrées sur une source, une page, un pays ou un appareil.
- Un écran qui ne se charge pas est réessayé avant qu’une erreur s’affiche, et la raison est inscrite dans le journal de l’instance.
- La page Modules et l’installeur interrogent de nouveau le catalogue : une version publiée entre-temps s’affiche et s’installe.

### Modules

- Assistant 1.5
- Annotations 1.5

## [0.20.0] - 2026-12-13

> Un seul nom par écran, et une seule façon de confirmer.

- Chaque écran garde un seul nom dans le menu, dans son titre et dans la palette de commandes : Sites, Installation check, Health, General.
- Les rapports d’objectifs et de tunnels ramènent à leur liste, et le guide de configuration propose une seule façon de passer une étape.
- Supprimer, révoquer ou se déconnecter passe par une seule boîte de dialogue qui nomme l’action et ce qu’elle change, y compris dans les modules.
- Les modules placent leurs pages là où elles ont leur place : Sales avec les rapports, les alertes et les rapports sous Manage.

### Modules

- Alertes 1.2
- Rapports programmés 1.2
- Rapports clients 1.1
- Rapport de conformité 1.1
- Vue agence 1.1
- E-commerce 1.1
- Annotations 1.4

## [0.19.0] - 2026-12-12

> Un premier site en trois étapes, et plus léger sur mutualisé.

- Ajouter un site ouvre un guide : l’extrait de code ou les réglages de l’extension pour HTML, WordPress, WooCommerce et PrestaShop, puis une vérification en direct qui attend la première visite.
- Health gagne une carte « Your hosting » : PHP, mémoire, intervalle du planificateur, disque et file d’e-mails, chacun avec ce qu’il faut changer dans cPanel.
- Les rapports coûteux sont gardés quelques minutes et renouvelés à chaque agrégation du site : les pages s’ouvrent plus vite sur un hébergement mutualisé.
- Avec APCu partagé par PHP, collecter un événement n’écrit plus sur le disque.

### Modules

- Assistant 1.1

## [0.18.0] - 2026-12-11

> Un seul endroit pour les réglages, et une palette de commandes plus calme.

- Les réglages s’ouvrent depuis le menu de l’avatar, avec un menu latéral pour votre compte, l’instance et sa surveillance.
- Rétention, quota de stockage, budget de stockage et base de données des pays passent dans Data & storage ; les mises à jour du logiciel ont leur propre page.
- Health ne fait plus que surveiller : chaque avertissement mène à la page qui le corrige.
- La palette de commandes (Ctrl+K) reste en place pendant la saisie et décrit chaque réglage qu’elle trouve.

## [0.17.0] - 2026-12-11

> L’assistant, les ventes, et une marque qui tient en mode sombre.

- Une marque blanche garde sa couleur en mode sombre, dès le premier affichage, avec son logo sombre.
- Les modules peuvent lire les ventes et les statistiques par le Core, et joindre un modèle sur le réseau local d’un VPS.
- Un point d’accès d’intégration transmet les réglages du site à l’extension WordPress et au module PrestaShop.

### Modules

- Assistant 1.0 (bêta)
- E-commerce 1.0 (bêta)

## [0.16.0] - 2026-12-11

> Des rôles pour les agences, et un portail pour leurs clients.

- Deux nouveaux rôles par site : analyste, qui gère la mesure sans pouvoir casser le site, et client, qui lit seulement.
- Les clients ont une interface allégée, le portail, décidée de nouveau à chaque page d’après leurs rôles.
- Les modules peuvent auditer un site et produire des documents imprimables.

### Modules

- Vue agence
- Rapports clients
- Rapport de conformité

## [0.15.0] - 2026-12-10

> Des e-mails qui respectent les limites de votre hébergeur.

- Les e-mails sortants passent par une file avec un plafond horaire : un hébergement mutualisé ne bloque jamais le compte.
- Les modules envoient leurs requêtes sortantes par un seul client vérifié, qui refuse les adresses privées.
- Les changements d’équipe vérifient de nouveau les droits de la personne, sous verrou.

### Modules

- Alertes
- Rapports programmés
- Canaux de notification

## [0.14.0] - 2026-12-10

> Des étapes de tunnel par motif, et une API pour les modules.

- Une étape de tunnel peut correspondre à une page par préfixe ou par motif, pas seulement par chemin exact.
- Les modules peuvent publier des routes d’API en lecture seule, protégées par un jeton de site.

## [0.13.0] - 2026-12-10

> Suivi automatique et objectifs par motif.

- Par site, désactivé par défaut : les liens sortants, les téléchargements de fichiers et les pages 404 sont comptés comme événements.
- Un objectif peut correspondre à des pages par préfixe ou avec un joker, avec un aperçu des pages qu’il compterait.
- Les modules peuvent créer des objectifs et des tunnels, et lire des statistiques consolidées.

## [0.12.0] - 2026-12-10

> Plus léger sur hébergement mutualisé.

- Un fichier de traceur statique, des événements envoyés par lots et toutes les tâches planifiées dans un seul processus.
- Les caches du framework construits à l’installation et à la mise à jour.

## [0.11.0] - 2026-12-09

> Des notes sur les courbes et une marque par site.

- Les modules peuvent tracer des notes sur les courbes et donner à un site sa propre marque.
- Des angles arrondis dans toute l’interface, un seul état vide et un seul rythme d’espacement.
- Une tuile de conversion lisible sur les tunnels.

## [0.10.0] - 2026-12-08

> Licences et modules payants.

- Une instance peut être liée à une licence Pro ou Agence, qui installe ses modules.
- La page de licence affiche l’offre, les modules qu’elle comprend et le nombre de sites.
