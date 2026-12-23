<?php

namespace App\Controller;

use App\Entity\Rarities;
use App\Entity\User;
use App\Enum\CardType;
use App\Enum\SourceObtention;
use App\Exception\StockEpuiseException;
use App\Repository\UserRepository;
use App\Service\CardAttributionService;
use App\Service\RechercheTitre;
use App\Service\StatsAdmin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/assign-cards')]
#[IsGranted('ROLE_ADMIN')]
class CardAssignmentController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CardAttributionService $cardAttributionService,
        private readonly StatsAdmin $statsAdmin,
    ) {
    }

    // Liste des utilisateurs pour attribuer des cartes d'animé
    #[Route('/anime/users', name: 'app_assign_anime_users')]
    public function animeUsers(UserRepository $userRepository): Response
    {
        return $this->renderUsers($userRepository, CardType::Anime);
    }

    // Liste des utilisateurs pour attribuer des cartes de film
    #[Route('/film/users', name: 'app_assign_film_users')]
    public function filmUsers(UserRepository $userRepository): Response
    {
        return $this->renderUsers($userRepository, CardType::Film);
    }

    // Liste des utilisateurs pour attribuer des cartes de jeu vidéo
    #[Route('/jeu/users', name: 'app_assign_jeu_users')]
    public function jeuUsers(UserRepository $userRepository): Response
    {
        return $this->renderUsers($userRepository, CardType::Jeu);
    }

    // Formulaire d'attribution de cartes d'animé à un utilisateur
    #[Route('/anime/user/{id}', name: 'app_assign_anime_to_user')]
    public function assignAnimeToUser(User $user, Request $request): Response
    {
        return $this->assign($user, $request, CardType::Anime);
    }

    // Formulaire d'attribution de cartes de film à un utilisateur
    #[Route('/film/user/{id}', name: 'app_assign_film_to_user')]
    public function assignFilmToUser(User $user, Request $request): Response
    {
        return $this->assign($user, $request, CardType::Film);
    }

    // Formulaire d'attribution de cartes de jeu vidéo à un utilisateur
    #[Route('/jeu/user/{id}', name: 'app_assign_jeu_to_user')]
    public function assignJeuToUser(User $user, Request $request): Response
    {
        return $this->assign($user, $request, CardType::Jeu);
    }

    private function renderUsers(UserRepository $userRepository, CardType $type): Response
    {
        $users = $userRepository->createQueryBuilder('u')
            ->orderBy('u.pseudo', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('admin/choix_joueur.html.twig', [
            'users' => $users,
            'type' => $type->value,
            'stats' => $this->statsAdmin->joueurs($type),
            'mode' => 'attribution',
        ]);
    }

    private function assign(User $user, Request $request, CardType $type): Response
    {
        if ($request->isMethod('POST')) {
            $this->handleAssignment($user, $request, $type);

            // Post/Redirect/Get : un F5 ne doit pas rejouer l'attribution (et la notif Discord).
            return $this->redirect($request->getRequestUri());
        }

        $search = trim((string) $request->query->get('search', ''));
        $filtre = in_array($request->query->get('filtre'), ['nouvelles', 'wishlist', 'stock'], true) ? $request->query->get('filtre') : null;
        $rarete = (int) $request->query->get('rarete') ?: null;
        $limit = 30;

        $possession = sprintf('SELECT %%s FROM %s %%s WHERE %%s.%s = c', $type->userCardClass(), $type->cardProperty());
        $distribuees = sprintf($possession, 'COALESCE(SUM(ud.quantity), 0)', 'ud', 'ud');
        $possedee = sprintf($possession, 'up.id', 'up', 'up') . ' AND up.user = :user AND up.quantity > 0';

        // Cartes de la famille, avec recherche sur le nom de la carte ou de l'œuvre
        $qb = $this->entityManager->getRepository($type->cardClass())
            ->createQueryBuilder('c')
            ->leftJoin('c.' . $type->titleProperty(), 't')
            ->leftJoin('c.rarity', 'r');

        if ($search !== '') {
            $qb->andWhere('LOWER(c.nom) LIKE :search OR ' . RechercheTitre::condition('t', 'search'))
               ->setParameter('search', RechercheTitre::motif($search));
        }
        if ($rarete) {
            $qb->andWhere('r.id = :rarete')->setParameter('rarete', $rarete);
        }
        match ($filtre) {
            'nouvelles' => $qb->andWhere("NOT EXISTS ($possedee)")->setParameter('user', $user),
            'wishlist' => $qb->andWhere(':user MEMBER OF c.wishlistedByUsers')->setParameter('user', $user),
            'stock' => $qb->andWhere("c.quantity > ($distribuees)"),
            default => null,
        };

        $totalCards = (int) (clone $qb)->select('count(c.id)')->getQuery()->getSingleScalarResult();
        $totalPages = max(1, (int) ceil($totalCards / $limit));
        $page = min(max(1, (int) ($request->query->get('page') ?: 1)), $totalPages);

        $cards = $qb->addSelect('t')
            ->orderBy('r.id', 'DESC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        // Possessions et wishlist du joueur dans la famille.
        $possedees = [];
        foreach ($type->userCardsOf($user) as $userCard) {
            if ($userCard->getQuantity() > 0) {
                $possedees[$type->cardOf($userCard)->getId()] = $userCard->getQuantity();
            }
        }
        $wishlist = array_flip(array_map(fn ($c) => $c->getId(), $type->wishlistOf($user)->toArray()));

        return $this->render('card_assignment/assign_cards.html.twig', [
            'user' => $user,
            'cards' => $cards,
            'type' => $type->value,
            'search' => $search,
            'filtre' => $filtre,
            'rarete' => $rarete,
            'raretes' => $this->entityManager->getRepository(Rarities::class)->findBy([], ['id' => 'ASC']),
            'possedees' => $possedees,
            'wishlist' => $wishlist,
            'distribuees' => $this->statsAdmin->distribuees($type),
            'currentPage' => $page,
            'totalPages' => $totalPages,
        ]);
    }

    private function handleAssignment(User $user, Request $request, CardType $type): void
    {
        if (!$this->isCsrfTokenValid('assign-card' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', '❌ Jeton de sécurité invalide.');

            return;
        }

        $cardId = $request->request->get('card_id');
        $quantity = (int) $request->request->get('quantity', 1);
        if (!$cardId || $quantity < 1) {
            return;
        }

        $card = $this->entityManager->getRepository($type->cardClass())->find($cardId);
        if (!$card) {
            return;
        }

        try {
            $this->cardAttributionService->attribuer($user, $card, $quantity, source: SourceObtention::Manuel);
            $this->addFlash('success', "✅ {$quantity}x {$card->getNom()} attribuée(s) à {$user->getPseudo()} !");
        } catch (StockEpuiseException $e) {
            $this->addFlash('error', "❌ Stock insuffisant pour {$card->getNom()} : {$e->getRestant()} exemplaire(s) restant(s).");
        }
    }
}
