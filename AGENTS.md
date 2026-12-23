# AGENTS.md

## Règles pour les réponses de l'assistant

> Section réservée au propriétaire du projet. Chaque ligne est une consigne à suivre
> **dans toutes les réponses**, prioritaire sur le reste de ce fichier. Ne pas la modifier
> sans qu'on le demande.

- Répondre en français.
- Écrit des réponses courtes a base de mots clés

## Le projet

**Rasengan V3** (nom affiché : **RasenCards**) — application web Symfony 7.3 (PHP 8.2+) de
collection de cartes à l'effigie d'animes, de films et de jeux vidéo. Interface et données
en français.

Boucle de jeu :
1. un **admin** fait tourner une **roue** (`/admin/wheel/...`) qui tire une rareté puis
   une carte, et l'attribue à un joueur (« drop ») ;
2. le joueur consulte sa **collection** et le **catalogue**, marque des cartes en
   **wishlist**, choisit les cartes de sa **vitrine** ;
3. les joueurs **échangent** leurs doublons (`/echanges`) ;
4. certaines cartes **mythiques** se débloquent en réunissant d'autres cartes (recettes) ;
5. des **badges** (collectionneur, ancienneté) sont recalculés automatiquement ;
6. chaque drop / échange peut être poussé sur **Discord** via webhook.

## Environnement local (à lire avant toute commande)

`php`, `composer` et `docker` **ne sont pas dans le PATH**. Utiliser les chemins absolus :

| Outil | Chemin |
|---|---|
| PHP 8.4.15 (WAMP) | `C:/wamp64/bin/php/php8.4.15/php.exe` |
| Composer 2.10 | `C:/Users/Loris/bin/composer.phar` (à lancer avec le PHP ci-dessus) |

La prod et la CI tournent en **PHP 8.3** : `composer.json` fixe `config.platform.php` à `8.3.0`
pour que `composer update` ne verrouille jamais un paquet qui exige 8.4 (sinon le déploiement
échoue dès `composer install`). Ne pas retirer ce réglage.

D'autres versions de PHP sont installées sous `C:/wamp64/bin/php/` (8.0 → 8.5) ;
le projet exige `>= 8.2`.

**PostgreSQL** : le `php.ini` de WAMP n'active **pas** `pdo_pgsql` (seuls `pdo_mysql` /
`pdo_sqlite` le sont). Les DLL sont présentes dans `ext/` : les charger à la volée plutôt
que modifier `php.ini` :

```bash
PHP="C:/wamp64/bin/php/php8.4.15/php.exe"
$PHP -d extension=pdo_pgsql -d extension=pgsql bin/console dbal:run-sql "SELECT 1"
```

Mais le code **ne marche pas sur Postgres** (table `user` non échappée, mot réservé) : la
prod tourne sur **MySQL**, utiliser Docker.

**Docker** : `docker compose up -d` lance :
- `database` : MySQL 8.0 (`app`/`app`, base `app`, port **3307** côté Windows via
  `compose.override.yaml`, pour ne pas entrer en conflit avec le MySQL de WAMP) ;
- `app` : PHP 8.4 CLI + pdo_mysql + gd (webp, freetype) + zip (`docker/Dockerfile`), code
  monté en volume, servi sur http://localhost:8000 par le serveur intégré avec
  `docker/router.php`. `vendor/` et `var/` restent dans le conteneur (volumes anonymes) :
  partagés avec Windows, ils rendaient chaque requête lente et cassaient `cache:clear`.

Au démarrage, `app` lance `composer install` puis `doctrine:schema:update --force` (les
migrations ne savent pas construire une base vide) : compter environ une minute avant que le
site réponde (`docker compose logs -f app`). Un dump `.sql` / `.sql.gz` déposé dans
`docker/db/` (non versionné) est chargé au **premier** démarrage de la base ; pour le
recharger : `docker compose down -v && docker compose up -d`.

Sans serveur de base démarré, toute commande touchant la base échoue en
`Connection refused` : c'est attendu, ce n'est pas un bug du code. Les commandes qui ne
touchent pas la base (`about`, `debug:router`, `debug:container`, `lint:twig`,
`cache:clear`) fonctionnent.

**Variables d'environnement** (`.env`, ne jamais relayer les valeurs) : `APP_ENV`,
`APP_SECRET`, `APP_PUBLIC_SUBDIR`, `DEFAULT_URI`, `DATABASE_URL`,
`DISCORD_DROP_WEBHOOK_URL`, `DISCORD_TRADE_WEBHOOK_URL`. `APP_PUBLIC_SUBDIR` (paramètres
`app.public_subdir` / `app.public_dir`) vaut `public` en local et `""` sur un hébergement
dont la racine web est la racine du projet : c'est là qu'arrivent les uploads.

## Commandes utiles

```bash
PHP="C:/wamp64/bin/php/php8.4.15/php.exe"
COMPOSER="C:/Users/Loris/bin/composer.phar"

$PHP $COMPOSER install --no-scripts   # dépendances (vendor/ est gitignoré)
$PHP bin/console about                # état du projet
$PHP bin/console debug:router         # toutes les routes
$PHP bin/console lint:twig templates  # vérifier les templates
$PHP bin/console cache:clear
$PHP bin/console doctrine:migrations:migrate      # nécessite la base
$PHP bin/console app:badges:recalculate-collector # recalcul des badges
$PHP bin/console app:cartes:regenerer             # régénère les cartes créées avec l'éditeur
$PHP -S localhost:8000 -t public public/index.php # serveur de dev sans Symfony CLI
$PHP vendor/bin/phpunit                           # suite de tests
```

## Tests

**PHPUnit 10.5** (`phpunit/phpunit` + `symfony/phpunit-bridge` en `require-dev`), lancé
avec `$PHP vendor/bin/phpunit`. Configuration dans `phpunit.dist.xml` (suite = tout
`tests/`, bootstrap `tests/bootstrap.php`, env de test dans `.env.test`).

`symfony/test-pack` **ne s'installe pas** : il tire `browser-kit` → `dom-crawler`, dont
toutes les versions sont bloquées par un avis de sécurité (CVE-2026-45071). Les tests
fonctionnels HTTP (`WebTestCase`) ne sont donc pas disponibles pour l'instant ; s'en tenir
aux tests unitaires (`TestCase`) et, si besoin, aux tests de service (`KernelTestCase`,
fourni par framework-bundle).

Tests existants :
- `tests/DiscordNotifierAttachmentIdsTest.php` — récupération des ids de pièces jointes
  Discord depuis les URLs d'embed ;
- `tests/DiscordNotifierDeferTest.php` — envoi Discord différé à `kernel.terminate`
  pendant une requête HTTP, immédiat en console, ordre des envois conservé ;
- `tests/DiscordNotifierWishlistTest.php` — drop d'une carte en wishlist :
  mentions, ligne « Dans la wishlist de », nouveau message plutôt qu'une édition ;
- `tests/DiscordNotifierTradeTest.php` — notifications d'échange : un embed par carte,
  image jointe quand elle existe ;
- `tests/CardTypeTest.php` — cohérence de l'enum `CardType` avec les entités (les noms de
  propriétés qu'il fournit doivent exister, puisqu'ils servent à construire du DQL) ;
- `tests/WheelOddsTest.php` — tables de poids, plancher de rareté, rareté garantie, seuils du tirage ;
- `tests/RaritiesTest.php` — points par rareté, `isMythique()`, `isAuMoinsLegendaire()` ;
- `tests/TradeServiceTest.php` — règles de `TradeService` (validation d'une offre,
  droits sur accepter / refuser / annuler, expiration, offre traitée en concurrence) avec un
  EntityManager simulé, sans base ;
- `tests/CardComposerTest.php` — éditeur de cartes : bornes du cadrage, nom de fichier, titre sur 2 lignes,
  raretés disponibles, dossiers par famille, assemblage réel avec le cadre de `public/` (GD) ;
- `tests/ImagePlaceholderControllerTest.php` — carte de remplacement servie en dev pour
  une image absente, nom échappé, route inexistante en prod ;
- `tests/PlaceholderPackagesTest.php` — en dev, `asset()` d'une image de carte absente renvoie la carte de remplacement en data URI ;
- `tests/SurnomsTest.php` — nettoyage des surnoms d'une œuvre, recherche par nom ou surnom
  (`RechercheTitre`).
- `tests/JournalObtentionsTest.php` — journaux du récap : `Obtention` fige carte / œuvre /
  rareté, calcul des doublons, `SourceObtention::estUnDrop()`, `MouvementBadge` garde le nom du badge ;
- `tests/RecapAnnuelTest.php` — agrégation du récap (`RecapAnnuel::resumer()`) : échanges
  hors drops, totaux, records, première / dernière carte, année vide.

## Stack et dépendances

- **Symfony 7.3** : framework-bundle, twig-bundle, form, validator, security-bundle,
  http-client, asset, console, dotenv, runtime, mime, translation, yaml.
- **Doctrine** : ORM 3, DBAL 3, doctrine-bundle, migrations-bundle. Mapping par
  **attributs** dans `src/Entity`, `auto_mapping: true`.
- **KnpPaginatorBundle** (pagination des listes), **twig/extra-bundle** + `twig/string-extra`.
- **paragonie/sodium_compat** (secrets Symfony).
- Extension **GD** (webp + freetype) requise par l'éditeur de cartes.
- Dev : **maker-bundle**, **phpunit/phpunit 10.5**, **symfony/phpunit-bridge**.
- Front : **pas de bundler** (ni Webpack Encore, ni AssetMapper, ni npm — aucun
  `package.json`). Le CSS/JS est écrit à la main dans `public/css/` et `public/js/`,
  inclus via `{{ asset(...) }}`. Polices Google, Boxicons et Font Awesome sont chargés
  depuis des CDN dans `templates/base.html.twig`.

## Architecture

```
src/
  Controller/   23 contrôleurs, routes en attributs #[Route]
  Entity/       20 entités Doctrine + 4 traits (CompositionTrait, SurnomsTrait, DateAjoutTrait, EvenementTrait)
  Repository/   repositories Doctrine (DQL / QueryBuilder) + UserCardTrait, CarteComposeeTrait
  Service/      logique métier réutilisable (voir plus bas)
  Twig/         extensions Twig (EvenementsExtension, AdminExtension)
  EventListener/ écouteurs Doctrine (JournalBadgesListener)
  Enum/         CardType (animé / film / jeu vidéo, voir plus bas), SourceObtention
  Exception/    exceptions métier (stock épuisé, carte déjà possédée, déblocage impossible)
  Form/         Symfony Forms (Anime, Film, Jeu, CardAnime, CardFilm, CardJeu, CardEditeur,
                Badge, profil, inscription)
  Command/      commandes console (recalcul badges, régénération des cartes)
config/packages/  doctrine, security, twig, cache, csrf, validator, translation...
migrations/       migrations Doctrine (versions horodatées)
templates/        Twig, un dossier par domaine, tous étendent base.html.twig
public/           point d'entrée index.php, css/, js/, images/, fonts/
docker/           Dockerfile, router.php du serveur intégré, db/ (dumps)
```

Beaucoup de contrôleurs restent **épais** (collection, profil, gestion des joueurs...) : ne
pas supposer qu'un service existe, vérifier avant. La roue, le catalogue, l'attribution
manuelle, les mythiques et le CRUD des cartes (`CardController`) ont été factorisés : chaque
route garde son action dédiée (`animeSpinCard`, `filmSpinCard`...) mais délègue à une méthode
privée commune paramétrée par `CardType`. Les repositories de possession partagent
`UserCardTrait` (`findByUserSorted()` : tri par rareté décroissante puis id de carte), à
utiliser pour lister les cartes d'un joueur dans les trois familles.

### Pages principales

| Zone | Routes | Contrôleur |
|---|---|---|
| Accueil, connexion, inscription | `/`, `/login`, `/register` | `HomeController`, `SecurityController`, `RegistrationController` |
| Règles / infos | `/infos` | `RulesController` |
| Mon compte, paramètres, vitrine | `/mon-compte`, `/mon-compte/parametres`, `/mon-compte/parametres/vitrine` | `UserController` |
| Joueurs et leurs collections | `/joueurs`, `/collection/{id}` | `CollectionController` |
| Catalogue, wishlist, mythiques | `/catalogue/<type>/...` | `CatalogueController`, `WishlistController`, `MythicController` |
| Nouveautés (cartes ajoutées, un jour par page) | `/catalogue/nouveautes` | `CatalogueController` |
| Échanges | `/echanges/...` | `TradeController` |
| Accueil admin | `/admin` | `AdminController` |
| Roue | `/admin/wheel/...` | `WheelController` |
| Attribution manuelle, retrait de cartes | `/admin/assign-cards/...` | `CardAssignmentController` |
| Œuvres | `/admin/anime`, `/admin/film`, `/admin/jeu` | `AnimeController`, `FilmController`, `JeuController` |
| Cartes (import d'une carte montée) | `/card/<type>/...` | `CardController` |
| Éditeur de cartes | `/admin/cartes-<type>/...` | `CardEditeurController` |
| Recettes mythiques | `/admin/mythic-recipes/...` | `MythicRecipeController` |
| Badges | `/admin/badges/...` | `BadgeController` |
| Récap annuel (contrôle admin, en cours d'année) | `/admin/recap?annee=&joueur=` | `RecapAdminController` |
| Gestion des joueurs | `/admin/users/...` (droits admin, mot de passe, Discord id, suppression) | `UserManagementController` |
| Image de remplacement (dev) | `/images/Cartes/{chemin}` | `ImagePlaceholderController` |

### Familles de cartes (`App\Enum\CardType`)

`CardType::Anime|Film|Jeu` (valeur = segment d'URL / de nom de route : `anime`, `film`,
`jeu`) centralise ce qui distingue les familles : `cardClass()`, `userCardClass()`,
`requirementClass()`, `cardProperty()` (`cardAnime`...), `titleProperty()` (`anime`...),
`discordLabel()`, `imageFolder()`, `titleOf()`, `cardOf()`, `newUserCard()`,
`wishlistOf()`, `userCardsOf()`. `CardType::fromCard($card)` retrouve la famille d'une
carte. Pour du code commun aux trois familles, passer par cet enum plutôt que de dupliquer.

### Services (`src/Service`)

- **TradeService** — cœur des échanges : `proposeTrade`, `accept`, `decline`, `cancel`,
  `counter`. À l'acceptation il verrouille les lignes (`lockUserCards`), transfère les
  cartes, **invalide** les autres offres devenues impossibles
  (`invalidateImpossibleOffers`) et nettoie les wishlists. Chaque carte reçue est notée
  dans le journal `Obtention` (source `echange`).
- **CardAttributionService** — `attribuer(user, carte, quantité, unParJoueur, notifierDiscord, source)` :
  seul point d'entrée pour donner une carte (roue, attribution manuelle, mythiques).
  Verrouille la ligne de la carte (`SELECT … FOR UPDATE`) pour ne jamais dépasser son
  `quantity`, lève `App\Exception\StockEpuiseException` / `CarteDejaPossedeeException`, puis
  rafraîchit les badges, notifie Discord (sauf `notifierDiscord: false`) et retire la carte
  de la wishlist. Écrit une ligne `Obtention` dans la même transaction ; `source`
  (`SourceObtention`, défaut `Manuel`) : `Roue` pour la roue, `Mythique` pour les déblocages.
- **MythicRecipeService** — `getStatus()` (JSON de la fenêtre des mythiques) et `unlock()`
  (vérifie la recette, puis attribue via `CardAttributionService`, sans Discord). Les cartes
  requises ne sont **pas consommées** : c'est voulu. Lève `DeblocageImpossibleException`
  dont le message est affiché tel quel au joueur.
- **WishlistService** — ajout/retrait, ids en wishlist, `joueursQuiVeulent(carte, sauf)`
  (joueurs ayant la carte en wishlist, mentionnés dans le drop Discord) et
  `findTradeSuggestions()` qui croise « mes doublons » avec « ce que l'autre veut ».
- **BadgeService** — `refreshCollectorBadges()` / `refreshSeniorityBadges()` (paliers) et
  `getBadgeShowcase()` pour la vitrine de badges du profil.
- **RarityStatsService** — répartition de la collection par rareté (barres du profil).
- **CollectionProgressService** — progression par œuvre (vignette = carte la plus rare
  possédée, détail possédé/total par rareté), triée de la plus fournie à la moins fournie.
- **UserDeletionService** — `supprimer(user)` : suppression définitive d'un compte, en une
  transaction. Vide d'abord les offres d'échange (détache les contre-offres) et les
  possessions, qui n'ont pas de `ON DELETE CASCADE` ; les cartes possédées retournent dans
  le stock. Toujours passer par lui pour supprimer un joueur.
- **Evenements** — noms d'événement utilisés (`noms(CardType)` dans l'ordre chronologique, `tous()`), exposés à Twig par `App\Twig\EvenementsExtension`.
- **RechercheTitre** — recherche d'une œuvre par nom ou surnom (voir « Modèle de domaine »).
- **DiscordNotifier** — webhooks Discord (drops et échanges). Regroupe les drops
  successifs d'un même joueur en **batch** (`BATCH_TTL` 1800 s, stocké en cache), édite le
  message existant, joint l'image de la carte, mentionne le joueur via son `discordId`,
  couleur d'embed selon la rareté. Si des joueurs (receveur compris) avaient la carte en wishlist, une ligne
  « 💖 Dans la wishlist de » les nomme et ils sont mentionnés : ce drop ouvre alors toujours un
  nouveau message (une mention ne notifie pas sur une édition). Les notifications d'échange ajoutent un embed par carte
  engagée (image jointe, rareté, catégorie), dans la limite de 10 embeds par message. Câblé
  dans `config/services.yaml` (`$publicDir`, `DISCORD_DROP_WEBHOOK_URL`,
  `DISCORD_TRADE_WEBHOOK_URL`). Pendant une requête HTTP, l'appel au webhook est **différé**
  après l'envoi de la réponse (`flushPending()`, écouteur de `kernel.terminate` /
  `console.terminate`) ; en console il part immédiatement. Le gain n'existe que si le
  serveur sait terminer la réponse avant la fin du script (PHP-FPM, LiteSpeed) ; sous
  Apache mod_php (WAMP) le navigateur attend quand même.
- **CardComposer** (+ **Cadrage**) — génère l'image des cartes créées avec l'éditeur, pour
  les trois familles (voir « Éditeur de cartes »). Cadrage (`Cadrage`, `borner()`),
  assemblage GD (`composer()`), écriture du fichier et mise à jour d'`imagePath`
  (`generer()`).
- **StatsAdmin** — chiffres des pages d'administration d'une famille, en requêtes groupées :
  `joueurs(type)` (cartes possédées, dernier drop, wishlist, % du catalogue, par joueur),
  `distribuees(type)` (exemplaires distribués par carte), `repartitionParOeuvre(type, ids)`
  (cartes par rareté et par œuvre), `oeuvre(type, oeuvre)` (distribués / tirage, joueurs,
  wishlist).
- **RecapAnnuel** — chiffres du récap à partir des journaux : `global(année)`,
  `pourJoueur(user, année)`, `annees()`. `resumer()` (statique, sans base, testée) agrège
  les lignes d'`Obtention` : drops (doublons compris), par famille / rareté / source, reçues
  par échange, mythiques, mois le plus actif, record d'une journée, carte et œuvre les plus
  droppées, première / dernière carte, liste complète. Sert à la page admin `/admin/recap`
  et servira à la page de récap des joueurs (2027).
- **WheelOdds** — tables de poids de la roue (`RARITY_WEIGHTS`, `RARITY_WEIGHTS_333`),
  plancher de rareté (`weightsForMinimumRarity`), rareté garantie (`weightsForFixedRarity`) et tirage (`pick` / `roll`). Sans
  dépendance, testé unitairement.

### Modèle de domaine

- **User** — `pseudo`, `email` (identifiant de connexion), `password`, `isAdmin` + `roles`
  JSON, `discordId`, `dateCreation`, image/titre de collection. Collections :
  `userCardAnimes`, `userCardFilms`, `userCardJeus`, `badges` (ManyToMany ordonné par
  `position`), `showcaseCards`, wishlists ManyToMany (`user_wishlist_anime`,
  `user_wishlist_film`, `user_wishlist_jeu`).
- **Anime / Film / Jeu** — séries, films et jeux vidéo regroupant les cartes. Chacune a des
  **surnoms** (`SurnomsTrait` : colonne texte, séparés par des virgules, ex. « SNK, Attack on
  Titan ») pris en compte par toutes les recherches sur l'œuvre : en DQL via
  `RechercheTitre::condition()` / `motif()` (insensible à la casse), en PHP via
  `RechercheTitre::correspond()`, et dans les `<select data-recherche>` via l'attribut
  `data-surnoms` des `<option>` (`choice_attr` des formulaires de carte). Toute nouvelle
  recherche sur une œuvre doit passer par `RechercheTitre`.
- **CardAnime / CardFilm / CardJeu** — la carte : `nom`, `description`, `imagePath`,
  `quantity` (tirage total), `rarity`, plus ses `requirements` si elle est mythique, et
  `numero` / `composition` (`CompositionTrait`) si elle vient de l'éditeur. `createdAt` (`DateAjoutTrait`) : date d'ajout, posée par le constructeur, null pour
  les cartes antérieures à son ajout ; alimente la page « Nouveautés ». `evenement` (`EvenementTrait`, texte libre, ex. « Noël 2024 ») : événement d'une carte Event, saisi dans les formulaires de carte et l'éditeur (suggestions via la fonction Twig `evenements_existants()` et `templates/_evenements_datalist.html.twig`) ; le catalogue regroupe les cartes Event par événement (titre de section). Les trois
  familles sont **strictement parallèles** : toute évolution sur l'une doit être répercutée
  sur les autres (entité, repository, contrôleur, formulaire, template, et `CardType`).
- **Rarities** — `libelle` (Communes, Rares, Épiques, Legendaires, Mythiques, Event) et
  `quantiteParDefaut`. Les ids sont figés et exposés en constantes : `Rarities::COMMUNE` (1),
  `RARE` (2), `EPIQUE` (3), `LEGENDAIRE` (4), `MYTHIQUE` (5), `EVENT` (6) — les utiliser
  plutôt que des nombres. `getPoints()` (points de collection, selon le libellé),
  `isMythique()`, `isEvent()` et `isAuMoinsLegendaire()` servent aussi dans les templates.
- **UserCardAnime / UserCardFilm / UserCardJeu** — possession : `user`, `card`,
  `quantity`, `obtainedAt`. `quantity > 1` = doublon échangeable. Une seule ligne par
  joueur et par carte (index unique `uniq_user_card_*`) : toujours incrémenter `quantity`
  d'une ligne existante plutôt qu'en créer une seconde.
- **CardAnimeRequirement / CardFilmRequirement / CardJeuRequirement** — recette d'une
  mythique : carte requise (ou `placeholderNom` si la carte n'existe pas encore),
  `quantityRequired`, et des `alternativeCards` acceptées en remplacement.
- **ShowcaseCard** — vitrine du joueur : `user`, `position` et `cardAnime` **ou**
  `cardFilm` **ou** `cardJeu` (`ON DELETE CASCADE` partout). `DEFAULT_CAPACITY` = 3
  emplacements. Choisie dans `/mon-compte/parametres` (cartes possédées seulement), affichée
  sur la collection du joueur.
- **TradeOffer / TradeOfferItem** — offre avec statuts `pending`, `accepted`, `declined`,
  `cancelled`, `countered`, `invalidated`, `expired`, contre-offres chaînées via `parentOffer`.
  Une offre est valable **1 semaine** (`TradeOffer::DUREE_VALIDITE` = `+7 days`, champ
  `expiresAt`) ; sans tâche planifiée, l'expiration est appliquée à l'affichage
  (`TradeService::expireOverdueOffers()` / `expireIfOverdue()`) et à toute action sur l'offre.
  Un item porte `owner` + `cardAnime` **ou** `cardFilm` **ou** `cardJeu` + `quantity`.
- **Badge** — `name`, `icon`, `type`, `level`, `objective`, `rarity`, `position`.
- **Journaux du récap annuel** (premier récap : 2027, journaux actifs depuis fin
  décembre 2026, rien d'antérieur) — les possessions écrasent `obtainedAt` et les badges
  n'ont pas de date, d'où deux tables en ajout seul, jamais modifiées :
  - **Obtention** — une ligne par carte reçue : `user`, `famille`, `carteId` / `carteNom`,
    `rarete`, `oeuvreId` / `oeuvreNom` (figés au moment du drop), `quantite`, `source`
    (`App\Enum\SourceObtention` : `roue`, `manuel`, `mythique`, `echange` ;
    `estUnDrop()` faux pour un échange : les échanges ne comptent pas comme des drops),
    `obtenueLe`, `carteImage`, `doublons` (exemplaires déjà possédés, calculé au moment
    de l'obtention : impossible à retrouver après coup). Doublons inclus dans les drops. Écrite par `CardAttributionService` et `TradeService`.
  - **MouvementBadge** — badge gagné (`gagne` vrai) ou retiré, avec `badgeNom` figé et
    date `le`. Écrit automatiquement par `App\EventListener\JournalBadgesListener`
    (`onFlush`, toute modification de `User::$badges`) : rien à faire dans le code qui
    ajoute / retire un badge.
  Les deux suivent la suppression du joueur (`ON DELETE CASCADE`).

### Sécurité

`config/packages/security.yaml` : provider entité sur `User.email`, `form_login` avec CSRF,
remember-me **30 jours**. **Tout est protégé sauf** `/`, `/login`, `/register`, `/logout`.
Les zones admin sont en plus sous `#[IsGranted('ROLE_ADMIN')]` et préfixées `/admin`
(exception : `/card/...`, dont `CardController` porte aussi `#[IsGranted('ROLE_ADMIN')]`).
Tout nouveau contrôleur d'administration doit porter cet attribut.

### Roue (drops)

`WheelOdds::RARITY_WEIGHTS` = 42/35/20/3 (commune / rare / épique / légendaire) et un
mode `RARITY_WEIGHTS_333` = 33/33/33/1. Les mythiques ne se tirent pas : elles se craftent.
Les raretés sans carte disponible sont exclues avant le tirage ; l'attribution passe par
`app_wheel_*_confirm`, qui délègue à `CardAttributionService::attribuer()`. Le rendu visuel
est dans `public/js/wheel.js`.

En mode classique / 333, l'admin peut tirer jusqu'à `WheelController::MAX_TIRAGES` (6)
raretés d'un coup (`app_wheel_spin_rarity` avec `count`, réponse `results[]`) : une roue par
tirage, chacune relançable tant que sa carte n'est pas attribuée ; les cartes se tirent ensuite
une par une (relançables aussi), « Annuler » abandonne seulement le tirage courant. Le quitte
ou double (`app_wheel_double_chance`) reste à un seul tirage.

### Jeux vidéo

La famille **Jeu / CardJeu / UserCardJeu / CardJeuRequirement** est complète et ouverte
à tous les joueurs (roue, attribution, catalogue, wishlist, mythiques, échanges, badges,
stats, vitrine, drops Discord — type `Jeu vidéo`), au même titre que les animés et les films.

### Éditeur de cartes

Disponible pour les trois familles (animé, film, jeu vidéo) : au lieu d'envoyer une carte
déjà montée, l'admin envoie l'image du perso seule, la place et la zoome sur un aperçu en
direct, et le serveur assemble cadre + perso + textes (nom, œuvre, numéro). Les cartes
montées à la main restent valables et cohabitent avec les cartes générées ; l'import d'une
carte montée (`app_card_<type>_new`) reste disponible. L'accueil admin a une section dédiée.

- Routes : `app_card_<type>_editeur_new` (`/admin/cartes-<type>/creer`) et
  `app_card_<type>_editeur_edit` (`/admin/cartes-<type>/{id}/editer`), une action par
  famille dans `CardEditeurController`, qui délègue au code commun paramétré par `CardType` ;
  formulaire `CardEditeurType` (option `type`) ; templates `templates/card_editeur/`.
- `CompositionTrait` (utilisé par `CardAnime`, `CardFilm`, `CardJeu`) : `$numero` (numéro du
  médaillon, jamais réattribué) et `$composition` (JSON `source`, `x`, `y`, `scale`, `titreDeuxLignes` : case « Titre sur 2 lignes », coupure à l'espace le plus proche du milieu via `CardComposer::couperEnDeux()`) ;
  `isComposee()` vaut vrai pour une carte générée. `app_card_<type>_edit` redirige ces
  cartes vers l'éditeur.
- Numérotation **par rareté et par famille**, commune à toutes les œuvres de la famille :
  l'éditeur propose `max(plus grand numéro, nombre de cartes de la rareté) + 1`
  (`CarteComposeeTrait::findProchainsNumeros()`), pour que les nouvelles cartes continuent
  après les cartes montées à la main, qui n'ont pas de numéro.
- Mise en page (fenêtre, textes, halo, couleurs par rareté) : constantes de
  `CardComposer` (fenêtre et emplacement des textes par famille dans `MISES_EN_PAGE`, le
  reste commun), transmises à `public/js/card_editor.js` qui dessine l'aperçu `<canvas>`
  avec les mêmes valeurs. Toute modification se fait côté PHP ; le JS suit.
- Fichiers : cadres `public/images/cadres/<type>/<rareté>.png` ou `.webp` (`commune`, `rare`,
  `epique`, `legendaire`, `mythique`, `event` ; fenêtre transparente, 1524×2102 ou de mêmes
  proportions — ceux des animés / films font 742×1024 et sont agrandis). Une rareté n'est
  proposée dans l'éditeur que si son cadre existe (sans aucun cadre, l'éditeur de la famille
  renvoie vers la liste). Police `public/fonts/OPTICopperplate.otf`, images source
  `public/images/sources_<type>/`, image générée en WebP dans le dossier de la famille
  (`CardType::imageFolder()`), nommée `<Nom>_<id>.webp`.
- Régénération : automatique quand on modifie la carte ou qu'on renomme son œuvre ; sinon
  `app:cartes:regenerer` (après avoir remplacé un cadre ou changé la mise en page).

## Conventions

- Code, commentaires, libellés d'UI et noms de routes/templates en **français**
  (`app_trade_new`, `/echanges`, `templates/trade/`). Quelques noms historiques restent en
  anglais (`app_wheel_*`, `app_manage_users`...) : ne pas les renommer sans raison.
- Routes déclarées en **attributs PHP**, jamais dans `config/routes.yaml`.
- Schéma de base : toute modification d'entité s'accompagne d'une migration dans
  `migrations/` (version horodatée `VersionAAAAMMJJhhmmss`).
- Listes longues dans un formulaire (animé / film / jeu d'une carte) : ajouter l'attribut
  `data-recherche="Placeholder..."` au `<select>` et inclure `public/js/select_recherche.js`,
  qui le remplace par un champ de recherche (le `<select>` masqué reste la valeur envoyée
  et reçoit un `change`). Ne pas écraser `attr` dans `form_widget()` sous peine de perdre
  l'attribut.
- Pages d'administration (roue, attribution, cartes, œuvres, éditeur, et sans famille :
  récap annuel, utilisateurs, retrait de cartes) : elles étendent
  `templates/admin/_page_famille.html.twig` (variable `type`, absente pour une page commune :
  couleur `.ap-commun` ; blocs `ariane`,
  `avatar`, `titre`, `infos`, `actions`, `familles_route` = motif de route avec `%s` pour le
  sélecteur Animé / Film / Jeu vidéo, `contenu`), stylées par `public/css/admin_pages.css`
  (classes `ap-*`, couleur de la famille via `.ap-anime` / `.ap-film` / `.ap-jeu`, raretés
  `.r1`…`.r6`). Libellés de famille : fonction Twig `famille_admin(type)`. Pagination :
  `templates/admin/_pagination.html.twig` ; durée relative : `templates/admin/_depuis.html.twig`.
  Templates communs aux trois familles : `admin/choix_joueur.html.twig` (roue et attribution),
  `admin/cartes.html.twig` (liste des cartes, filtres côté serveur dans `CardController::index`),
  `admin/carte_importee.html.twig` (import / modification d'une carte déjà montée),
  `admin/oeuvres.html.twig` / `admin/oeuvre.html.twig` (liste et fiche d'une œuvre, via
  `App\Controller\OeuvreAdminTrait` utilisé par Anime/Film/JeuController). Choix par
  pastilles : `<div data-pilote="id-du-select">` + boutons `[data-valeur]`, avec
  `public/js/pastilles_select.js` qui met à jour le `<select>` masqué et déclenche son
  `change` (roue, rareté de l'éditeur). L'éditeur accepte `?oeuvre=id&rarete=id` pour se
  préremplir, et « Créer et en faire une autre » (`encore`) y revient avec la même œuvre et
  la même rareté.
- Zoom sur une carte : ajouter l'attribut `data-zoom` à son `<img>` ; `public/js/zoom_carte.js`
  (chargé par `base.html.twig`) l'affiche en grand au clic. Pas sur les mythiques du catalogue,
  dont le clic ouvre la fenêtre de recette.
- Messages flash : `base.html.twig` les affiche tous via `templates/_flashes.html.twig`
  (notifs en haut à droite ; types `success`, `error`, `warning`, les autres en `info`). Ne
  pas relire `app.flashes` dans un template de page.
- Autowiring/autoconfiguration complets (`config/services.yaml`) : un service de
  `src/Service` s'injecte directement dans un contrôleur.
- Chemins sur disque des uploads : partir du paramètre `app.public_dir`, jamais d'un
  `public/` codé en dur.
- Les images de cartes sont rangées par rareté sous `public/images/Cartes/<Rareté>/`
  (`Films_<Rareté>/` pour les films, `Jeux_<Rareté>/` pour les jeux vidéo) ; l'upload
  calcule le dossier cible à partir du libellé de rareté.
- Ces images de contenu (`public/images/Cartes/`, `public/images/sources_*/`) ne sont
  **pas versionnées** (`.gitignore`) : un poste local n'en a qu'une partie. En dev,
  `ImagePlaceholderController` (route `env: 'dev'`) répond aux images absentes par une
  carte SVG de remplacement (nom + couleur de rareté). Les pages, elles, ne font même pas la
  requête : en dev, `App\Asset\PlaceholderPackages` décore `assets.packages` et `asset()`
  renvoie directement cette carte en data URI (`CartePlaceholder`) — sinon des dizaines
  d'images absentes d'un coup faisaient tomber le php-cgi du serveur Symfony CLI. Les visuels de l'interface,
  `badges/` et `cadres/` restent versionnés. Ne pas committer d'images de test.
- Ce fichier est la **seule source** des instructions : `CLAUDE.md` se contente de
  l'importer (`@AGENTS.md`). Ne rien écrire dans `CLAUDE.md`. Le mettre à jour quand une
  évolution change ce qu'il décrit (nouveau service, entité, route, commande, test).
- Ne pas committer `.env` (il contient l'`APP_SECRET`, les identifiants de base et les
  webhooks Discord réels) et ne pas relayer son contenu.
- Déploiement : un push sur `main` déclenche `.github/workflows/deploy.yml` (IONOS, rsync
  SSH : PHPUnit d'abord, un test en échec bloque tout ; `vendor/` construit en CI, contenu de `public/` mis à plat à la racine, sans
  toucher `.env*` ni les uploads, puis migrations + `cache:clear`). Secrets GitHub
  `SSH_HOST`, `SSH_USER`, `SSH_KEY`, `DEPLOY_PATH` ; variables `PHP_BIN`, `PHP_VERSION`.
- Git : branche de travail `develop`, PR vers `main`. Messages de commit au format
  `type : description` (`feat`, `fix`, `chore`...).

## Fichiers à ignorer

Ignore le contenu du dossier `public/images/Cartes/` (et tous ses sous-dossiers : Communes,
Rares, Épiques, Légendaires, Mythiques, Films_*, Jeux_*, Events, etc.).

- Ne pas lire, lister en détail, analyser ou décrire ces images.
- Ce sont des assets binaires (illustrations de cartes) sans intérêt pour la compréhension du code.
- Si une tâche nécessite de référencer ces fichiers (ex: ajout/suppression d'une carte), se
  contenter des chemins/noms de fichiers sans ouvrir les images.

Ignore également `vendor/`, `var/` et `composer.lock` (dépendances installées et caches) :
ne pas les parcourir pour comprendre le code applicatif.
