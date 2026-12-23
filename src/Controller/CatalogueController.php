<?php

namespace App\Controller;

use App\Entity\Anime;
use App\Entity\Film;
use App\Entity\Jeu;
use App\Entity\Rarities;
use App\Entity\User;
use App\Enum\CardType;
use App\Service\RechercheTitre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CatalogueController extends AbstractController
{
    private const CARDS_PER_PAGE = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/catalogue', name: 'app_catalogue')]
    public function index(): Response
    {
        return $this->render('catalogue/index.html.twig', [
            'animes' => $this->getTitlesWithCardCount(CardType::Anime),
            'films' => $this->getTitlesWithCardCount(CardType::Film),
            'jeux' => $this->getTitlesWithCardCount(CardType::Jeu),
        ]);
    }

    /**
     * Cartes ajoutées, toutes familles confondues, un jour d'ajout par page (page 1 = jour le
     * plus récent). La date est posée automatiquement à la création de la carte ; les cartes
     * créées avant son ajout (`createdAt` null) n'y figurent pas.
     */
    #[Route('/catalogue/nouveautes', name: 'app_catalogue_nouveautes')]
    public function nouveautes(Request $request): Response
    {
        $jours = $this->joursDAjout();
        $page = min(max(1, (int) ($request->query->get('page') ?: 1)), max(1, count($jours)));
        $jour = $jours[$page - 1] ?? null;

        $cartes = [];
        if ($jour !== null) {
            $debut = new \DateTimeImmutable($jour);
            foreach (CardType::cases() as $type) {
                $resultats = $this->entityManager->getRepository($type->cardClass())
                    ->createQueryBuilder('c')
                    ->addSelect('r', 't')
                    ->join('c.rarity', 'r')
                    ->leftJoin('c.' . $type->titleProperty(), 't')
                    ->where('c.createdAt >= :debut AND c.createdAt < :fin')
                    ->setParameter('debut', $debut)
                    ->setParameter('fin', $debut->modify('+1 day'))
                    ->getQuery()
                    ->getResult();

                foreach ($resultats as $carte) {
                    $cartes[] = ['carte' => $carte, 'type' => $type, 'oeuvre' => $type->titleOf($carte)];
                }
            }
        }

        // De la plus rare à la plus commune, puis la plus récente d'abord.
        $rang = [
            Rarities::MYTHIQUE => 0,
            Rarities::EVENT => 1,
            Rarities::LEGENDAIRE => 2,
            Rarities::EPIQUE => 3,
            Rarities::RARE => 4,
            Rarities::COMMUNE => 5,
        ];
        usort($cartes, fn (array $a, array $b) =>
            ($rang[$a['carte']->getRarity()->getId()] ?? 9) <=> ($rang[$b['carte']->getRarity()->getId()] ?? 9)
            ?: $b['carte']->getCreatedAt() <=> $a['carte']->getCreatedAt()
        );

        // Nombre de cartes par rareté, dans le même ordre (pastilles du résumé).
        $parRarete = [];
        foreach ($cartes as $entree) {
            $rarete = $entree['carte']->getRarity();
            $parRarete[$rarete->getId()] ??= ['id' => $rarete->getId(), 'libelle' => $rarete->getLibelle(), 'nombre' => 0];
            $parRarete[$rarete->getId()]['nombre']++;
        }

        // Une section par famille (animés, films, jeux), dans l'ordre de CardType.
        $parFamille = [];
        foreach (CardType::cases() as $type) {
            $liste = array_values(array_filter($cartes, fn (array $e) => $e['type'] === $type));
            if ($liste !== []) {
                $parFamille[$type->value] = $liste;
            }
        }

        return $this->render('catalogue/nouveautes.html.twig', [
            'jour' => $jour !== null ? self::dateEnFrancais($jour) : null,
            'nbCartes' => count($cartes),
            'parFamille' => $parFamille,
            'parRarete' => $parRarete,
            // Cœur wishlist : ids en wishlist et ids possédés, par famille.
            'wishlistedIds' => array_combine(
                array_map(fn (CardType $t) => $t->value, CardType::cases()),
                array_map(fn (CardType $t) => $this->getWishlistedIds($t), CardType::cases()),
            ),
            'ownedIds' => array_combine(
                array_map(fn (CardType $t) => $t->value, CardType::cases()),
                array_map(fn (CardType $t) => $this->getOwnedIds($t), CardType::cases()),
            ),
            'page' => $page,
            'nbPages' => count($jours),
            // Page 1 = jour le plus récent : « plus récent » = page - 1, « plus ancien » = page + 1.
            'plusRecent' => isset($jours[$page - 2]) ? self::dateEnFrancais($jours[$page - 2], court: true) : null,
            'plusAncien' => isset($jours[$page]) ? self::dateEnFrancais($jours[$page], court: true) : null,
        ]);
    }

    /**
     * « mardi 2 décembre 2026 », ou « 02/12 » en version courte (sans dépendre d'intl).
     */
    private static function dateEnFrancais(string $jour, bool $court = false): string
    {
        $date = new \DateTimeImmutable($jour);
        if ($court) {
            return $date->format('d/m');
        }

        $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

        return sprintf('%s %d %s %s', $jours[(int) $date->format('w')], (int) $date->format('j'), $mois[(int) $date->format('n') - 1], $date->format('Y'));
    }

    /**
     * Jours (Y-m-d) où au moins une carte a été ajoutée, du plus récent au plus ancien.
     *
     * @return list<string>
     */
    private function joursDAjout(): array
    {
        $jours = [];
        foreach (CardType::cases() as $type) {
            $dates = $this->entityManager->getRepository($type->cardClass())
                ->createQueryBuilder('c')
                ->select('c.createdAt')
                ->where('c.createdAt IS NOT NULL')
                ->getQuery()
                ->getSingleColumnResult();

            foreach ($dates as $date) {
                // Résultat scalaire : chaîne brute de la base ("Y-m-d H:i:s"), pas un objet date.
                $jours[$date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10)] = true;
            }
        }

        $jours = array_keys($jours);
        rsort($jours);

        return $jours;
    }

    #[Route('/catalogue/anime/{id}', name: 'app_catalogue_anime_cards')]
    public function showAnimeCards(Anime $anime, Request $request): Response
    {
        return $this->renderCards($request, CardType::Anime, $anime);
    }

    #[Route('/catalogue/anime', name: 'app_catalogue_all_anime_cards')]
    public function showAllAnimeCards(Request $request): Response
    {
        return $this->renderCards($request, CardType::Anime);
    }

    #[Route('/catalogue/film/{id}', name: 'app_catalogue_film_cards')]
    public function showFilmCards(Film $film, Request $request): Response
    {
        return $this->renderCards($request, CardType::Film, $film);
    }

    #[Route('/catalogue/film', name: 'app_catalogue_all_film_cards')]
    public function showAllFilmCards(Request $request): Response
    {
        return $this->renderCards($request, CardType::Film);
    }

    /**
     * Cartes d'un jeu vidéo précis.
     */
    #[Route('/catalogue/jeu/{id}', name: 'app_catalogue_jeu_cards')]
    public function showJeuCards(Jeu $jeu, Request $request): Response
    {
        return $this->renderCards($request, CardType::Jeu, $jeu);
    }

    #[Route('/catalogue/jeu', name: 'app_catalogue_all_jeu_cards')]
    public function showAllJeuCards(Request $request): Response
    {
        return $this->renderCards($request, CardType::Jeu);
    }

    /**
     * Œuvres ayant au moins une carte, avec leur nombre de cartes.
     *
     * @return array<int, array{id: int, nom: string, card_count: int}>
     */
    private function getTitlesWithCardCount(CardType $type): array
    {
        return $this->entityManager->getRepository($type->cardClass())
            ->createQueryBuilder('c')
            ->select('t.id, t.nom, count(c.id) as card_count')
            ->join('c.' . $type->titleProperty(), 't')
            ->groupBy('t.id, t.nom')
            ->orderBy('t.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste paginée des cartes d'une famille, filtrable par nom et par rareté.
     *
     * Avec une œuvre ($title), seules ses cartes sont listées et la recherche porte sur
     * le nom de la carte ; sans œuvre, toutes les cartes de la famille sont listées et la
     * recherche porte aussi sur le nom de l'œuvre.
     */
    private function renderCards(Request $request, CardType $type, Anime|Film|Jeu|null $title = null): Response
    {
        $page = max(1, (int) ($request->query->get('page') ?: 1));

        // Récupération des paramètres de recherche et filtrage
        $search = $request->query->get('search', '');
        $rarity = $request->query->get('rarity', '');

        $qb = $this->entityManager->getRepository($type->cardClass())
            ->createQueryBuilder('c')
            ->leftJoin('c.rarity', 'r');

        if ($title !== null) {
            $qb->where(sprintf('c.%s = :title', $type->titleProperty()))
               ->setParameter('title', $title);
        } else {
            $qb->leftJoin('c.' . $type->titleProperty(), 't');
        }

        if (!empty($search)) {
            $qb->andWhere($title !== null ? 'LOWER(c.nom) LIKE :search' : 'LOWER(c.nom) LIKE :search OR ' . RechercheTitre::condition('t', 'search'))
               ->setParameter('search', RechercheTitre::motif($search));
        }

        if (!empty($rarity)) {
            $qb->andWhere('r.libelle = :rarity')
               ->setParameter('rarity', $rarity);
        }

        // Compte total pour la pagination
        $totalCards = (clone $qb)
            ->select('count(c.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $cards = $qb
            ->orderBy('r.id', 'DESC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult(($page - 1) * self::CARDS_PER_PAGE)
            ->setMaxResults(self::CARDS_PER_PAGE)
            ->getQuery()
            ->getResult();

        $parameters = [
            'cards' => $cards,
            'currentPage' => $page,
            'totalPages' => ceil($totalCards / self::CARDS_PER_PAGE),
            'totalCards' => $totalCards,
            'search' => $search,
            'selectedRarity' => $rarity,
            'rarities' => $this->entityManager->getRepository(Rarities::class)->findAll(),
            'wishlistedIds' => $this->getWishlistedIds($type),
            'ownedIds' => $this->getOwnedIds($type),
        ];

        // Le template attend l'œuvre sous son propre nom : `anime`, `film` ou `jeu`.
        if ($title !== null) {
            $parameters = [$type->value => $title] + $parameters;
        }

        return $this->render(sprintf('catalogue/%sCards.html.twig', $type->value), $parameters);
    }

    /**
     * @return int[]
     */
    private function getWishlistedIds(CardType $type): array
    {
        $user = $this->getUser();

        return $user instanceof User
            ? array_map(fn ($card) => $card->getId(), $type->wishlistOf($user)->toArray())
            : [];
    }

    /**
     * @return int[]
     */
    private function getOwnedIds(CardType $type): array
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return [];
        }

        return array_map(
            fn ($userCard) => $type->cardOf($userCard)->getId(),
            array_filter($type->userCardsOf($user)->toArray(), fn ($userCard) => $userCard->getQuantity() > 0)
        );
    }
}
