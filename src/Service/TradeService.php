<?php

namespace App\Service;

use App\Entity\CardAnime;
use App\Entity\CardFilm;
use App\Entity\CardJeu;
use App\Entity\Obtention;
use App\Entity\TradeOffer;
use App\Entity\TradeOfferItem;
use App\Entity\User;
use App\Entity\UserCardAnime;
use App\Entity\UserCardFilm;
use App\Entity\UserCardJeu;
use App\Enum\SourceObtention;
use App\Repository\TradeOfferRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class TradeService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TradeOfferRepository $tradeOfferRepository,
        private readonly BadgeService $badgeService,
        private readonly WishlistService $wishlistService,
        private readonly DiscordNotifier $discordNotifier,
    ) {
    }

    /**
     * Crée une nouvelle offre d'échange.
     *
     * @param array<int, array{owner: User, type: string, cardId: int, quantity: int}> $itemsData
     *
     * @throws \InvalidArgumentException si l'offre est invalide (cartes non possédées en quantité suffisante, offre vide, etc.)
     */
    public function proposeTrade(User $proposer, User $recipient, array $itemsData, ?TradeOffer $parentOffer = null): TradeOffer
    {
        if ($proposer === $recipient) {
            throw new \InvalidArgumentException("Impossible de proposer un échange à soi-même.");
        }

        if (empty($itemsData)) {
            throw new \InvalidArgumentException("L'offre doit contenir au moins une carte.");
        }

        $offer = new TradeOffer();
        $offer->setProposer($proposer);
        $offer->setRecipient($recipient);
        $offer->setParentOffer($parentOffer);

        $hasProposerItem = false;
        $hasRecipientItem = false;

        // On regroupe d'abord les lignes portant sur la même carte du même joueur :
        // sans ça, deux lignes "anime:42:1" passeraient la validation alors que le
        // joueur ne possède qu'un seul exemplaire.
        foreach ($this->aggregateItems($itemsData) as $data) {
            $owner = $data['owner'];
            if ($owner !== $proposer && $owner !== $recipient) {
                throw new \InvalidArgumentException('Le propriétaire de la carte doit être un des deux joueurs.');
            }

            $item = new TradeOfferItem();
            $item->setOwner($owner);
            $item->setQuantity($data['quantity']);

            $card = $this->findCard($data['type'], $data['cardId']);
            $this->assertOwnsCard($owner, $card, $data['quantity']);

            if ($card instanceof CardAnime) {
                $item->setCardAnime($card);
            } elseif ($card instanceof CardFilm) {
                $item->setCardFilm($card);
            } else {
                $item->setCardJeu($card);
            }

            if ($owner === $proposer) {
                $hasProposerItem = true;
            } else {
                $hasRecipientItem = true;
            }

            $offer->addItem($item);
        }

        if (!$hasProposerItem || !$hasRecipientItem) {
            throw new \InvalidArgumentException("L'échange doit contenir au moins une carte de chaque joueur.");
        }

        $this->entityManager->persist($offer);
        $this->entityManager->flush();

        $this->discordNotifier->notifyTradeProposed($offer);

        return $offer;
    }

    public function accept(TradeOffer $offer, User $currentUser): void
    {
        $this->assertPending($offer);

        if ($offer->getRecipient() !== $currentUser) {
            throw new \InvalidArgumentException("Seul le destinataire de l'offre peut l'accepter.");
        }

        $proposer = $offer->getProposer();
        $recipient = $offer->getRecipient();

        // Tout le transfert doit être atomique : si une seule ligne échoue, personne ne
        // doit perdre de carte. Les verrous pessimistes empêchent en plus deux échanges
        // concurrents de dépenser la même carte, et deux acceptations simultanées de la
        // même offre (double-clic) de transférer les cartes deux fois.
        $this->withLockedPendingOffer($offer, function () use ($offer, $proposer, $recipient): void {
            $this->lockUserCards($offer);

            // Revérification après verrouillage : les cartes ont pu être échangées
            // ou retirées entre la création de l'offre et son acceptation.
            foreach ($offer->getItems() as $item) {
                $this->assertOwnsCard($item->getOwner(), $item->getCard(), $item->getQuantity());
            }

            foreach ($offer->getItems() as $item) {
                $receiver = $item->getOwner() === $proposer ? $recipient : $proposer;
                $this->transferCard($item->getOwner(), $receiver, $item->getCard(), $item->getQuantity());
            }

            $offer->setStatus(TradeOffer::STATUS_ACCEPTED);
            $offer->setResolvedAt(new \DateTimeImmutable());

            $this->entityManager->flush();

            // Les autres offres en attente qui engageaient ces mêmes cartes peuvent
            // être devenues impossibles : on les annule au lieu de les laisser échouer
            // plus tard avec un message incompréhensible.
            $this->invalidateImpossibleOffers($offer, $proposer, $recipient);
        });

        // Effets de bord post-échange : ils ont leur propre flush et ne doivent pas
        // pouvoir faire échouer (ni rollback) le transfert lui-même.
        $this->cleanWishlistsAfterTrade($offer);
        $this->badgeService->refreshCollectorBadges($proposer);
        $this->badgeService->refreshCollectorBadges($recipient);

        $this->discordNotifier->notifyTradeAccepted($offer);
    }

    public function decline(TradeOffer $offer, User $currentUser): void
    {
        $this->assertPending($offer);

        if ($offer->getRecipient() !== $currentUser) {
            throw new \InvalidArgumentException("Seul le destinataire de l'offre peut la refuser.");
        }

        $this->withLockedPendingOffer($offer, function () use ($offer): void {
            $offer->setStatus(TradeOffer::STATUS_DECLINED);
            $offer->setResolvedAt(new \DateTimeImmutable());

            $this->entityManager->flush();
        });
    }

    public function cancel(TradeOffer $offer, User $currentUser): void
    {
        $this->assertPending($offer);

        if ($offer->getProposer() !== $currentUser) {
            throw new \InvalidArgumentException("Seul l'auteur de l'offre peut l'annuler.");
        }

        $this->withLockedPendingOffer($offer, function () use ($offer): void {
            $offer->setStatus(TradeOffer::STATUS_CANCELLED);
            $offer->setResolvedAt(new \DateTimeImmutable());

            $this->entityManager->flush();
        });
    }

    /**
     * Le destinataire refuse l'offre initiale et en propose une nouvelle en retour (rôles inversés).
     *
     * @param array<int, array{owner: User, type: string, cardId: int, quantity: int}> $itemsData
     */
    public function counter(TradeOffer $offer, User $currentUser, array $itemsData): TradeOffer
    {
        $this->assertPending($offer);

        if ($offer->getRecipient() !== $currentUser) {
            throw new \InvalidArgumentException("Seul le destinataire de l'offre peut faire une contre-offre.");
        }

        return $this->withLockedPendingOffer($offer, function () use ($offer, $itemsData): TradeOffer {
            $offer->setStatus(TradeOffer::STATUS_COUNTERED);
            $offer->setResolvedAt(new \DateTimeImmutable());

            try {
                return $this->proposeTrade($offer->getRecipient(), $offer->getProposer(), $itemsData, $offer);
            } catch (\InvalidArgumentException $e) {
                // Contre-offre invalide : l'offre d'origine reste en attente (le formulaire
                // est réaffiché pour corriger la saisie).
                $offer->setStatus(TradeOffer::STATUS_PENDING);
                $offer->setResolvedAt(null);

                throw $e;
            }
        });
    }

    /**
     * Clôt les offres restées sans réponse au-delà de leur durée de validité.
     *
     * Pas de tâche planifiée : appelé avant chaque affichage des échanges, ce qui
     * suffit puisqu'une offre expirée n'a d'effet que lorsqu'on la consulte.
     */
    public function expireOverdueOffers(): int
    {
        return $this->tradeOfferRepository->expireOverdue(new \DateTimeImmutable());
    }

    /**
     * Marque cette offre comme expirée si sa date limite est passée.
     *
     * @return bool true si l'offre vient d'expirer
     */
    public function expireIfOverdue(TradeOffer $offer): bool
    {
        if (!$offer->isOverdue()) {
            return false;
        }

        $offer->setStatus(TradeOffer::STATUS_EXPIRED);
        $offer->setResolvedAt($offer->getExpiresAt());
        $this->entityManager->flush();

        return true;
    }

    /**
     * Regroupe les lignes portant sur la même carte du même joueur en additionnant les quantités.
     *
     * @param array<int, array{owner: User, type: string, cardId: int, quantity: int}> $itemsData
     *
     * @return array<string, array{owner: User, type: string, cardId: int, quantity: int}>
     */
    private function aggregateItems(array $itemsData): array
    {
        $aggregated = [];

        foreach ($itemsData as $data) {
            $quantity = (int) $data['quantity'];
            if ($quantity < 1) {
                throw new \InvalidArgumentException('La quantité doit être supérieure à 0.');
            }

            if (!in_array($data['type'], ['anime', 'film', 'jeu'], true)) {
                throw new \InvalidArgumentException('Type de carte invalide.');
            }

            $key = spl_object_id($data['owner']) . '|' . $data['type'] . '|' . (int) $data['cardId'];

            if (isset($aggregated[$key])) {
                $aggregated[$key]['quantity'] += $quantity;
                continue;
            }

            $aggregated[$key] = [
                'owner' => $data['owner'],
                'type' => $data['type'],
                'cardId' => (int) $data['cardId'],
                'quantity' => $quantity,
            ];
        }

        return $aggregated;
    }

    private function findCard(string $type, int $cardId): CardAnime|CardFilm|CardJeu
    {
        $card = match ($type) {
            'anime' => $this->entityManager->getRepository(CardAnime::class)->find($cardId),
            'film' => $this->entityManager->getRepository(CardFilm::class)->find($cardId),
            default => $this->entityManager->getRepository(CardJeu::class)->find($cardId),
        };

        if (!$card) {
            throw new \InvalidArgumentException(match ($type) {
                'anime' => 'Carte anime introuvable.',
                'film' => 'Carte film introuvable.',
                default => 'Carte jeu vidéo introuvable.',
            });
        }

        return $card;
    }

    /**
     * Pose un verrou d'écriture sur les cartes engagées dans l'offre, puis sur les lignes
     * UserCard* correspondantes.
     *
     * Le verrou sur la carte (le même que CardAttributionService) sérialise aussi les
     * créations de lignes : sans lui, deux échanges simultanés donnant une carte jamais
     * possédée au même joueur inséreraient chacun leur ligne (refusée par la contrainte
     * unique user/carte). Les verrous sont pris dans un ordre déterministe (classe puis
     * id) pour que deux échanges concurrents ne se bloquent pas mutuellement.
     */
    private function lockUserCards(TradeOffer $offer): void
    {
        $cards = [];
        foreach ($offer->getItems() as $item) {
            $card = $item->getCard();
            $cards[sprintf('%s#%010d', $card::class, $card->getId())] = $card;
        }

        ksort($cards);

        foreach ($cards as $card) {
            $this->entityManager->lock($card, LockMode::PESSIMISTIC_WRITE);
        }

        $userCards = [];

        foreach ($offer->getItems() as $item) {
            foreach ([$offer->getProposer(), $offer->getRecipient()] as $participant) {
                $userCard = $this->findUserCard($participant, $item->getCard());
                if ($userCard !== null) {
                    $userCards[sprintf('%s#%010d', $userCard::class, $userCard->getId())] = $userCard;
                }
            }
        }

        ksort($userCards);

        foreach ($userCards as $userCard) {
            // SELECT ... FOR UPDATE : verrouille la ligne ET relit la quantité committée
            // par une éventuelle transaction concurrente qui vient de se terminer.
            $this->entityManager->refresh($userCard, LockMode::PESSIMISTIC_WRITE);
        }
    }

    /**
     * Annule les offres en attente devenues irréalisables parce que ce joueur a perdu
     * des cartes en dehors d'un échange (retrait par un admin).
     */
    public function invalidateImpossibleOffersFor(User $user): void
    {
        $this->invalidateImpossibleOffers(null, $user);
    }

    /**
     * Annule les autres offres en attente devenues irréalisables après cet échange.
     */
    private function invalidateImpossibleOffers(?TradeOffer $acceptedOffer, User ...$users): void
    {
        $checked = [];

        foreach ($users as $user) {
            foreach ($this->tradeOfferRepository->findPendingWithItemOwnedBy($user, $acceptedOffer) as $offer) {
                if (isset($checked[$offer->getId()])) {
                    continue;
                }
                $checked[$offer->getId()] = true;

                foreach ($offer->getItems() as $item) {
                    $userCard = $this->findUserCard($item->getOwner(), $item->getCard());

                    if (!$userCard || $userCard->getQuantity() < $item->getQuantity()) {
                        $offer->setStatus(TradeOffer::STATUS_INVALIDATED);
                        $offer->setResolvedAt(new \DateTimeImmutable());
                        break;
                    }
                }
            }
        }

        $this->entityManager->flush();
    }

    /**
     * Une carte reçue par échange n'a plus rien à faire dans la wishlist de celui qui la reçoit.
     */
    private function cleanWishlistsAfterTrade(TradeOffer $offer): void
    {
        foreach ($offer->getItems() as $item) {
            $receiver = $item->getOwner() === $offer->getProposer() ? $offer->getRecipient() : $offer->getProposer();
            $this->wishlistService->removeCardFromWishlist($receiver, $item->getCard());
        }
    }

    /**
     * Exécute $action dans une transaction, après avoir verrouillé la ligne de l'offre
     * (SELECT ... FOR UPDATE) et relu son statut committé. Deux requêtes concurrentes sur
     * la même offre (double-clic sur « Accepter », annulation pendant une acceptation...)
     * s'exécutent donc l'une après l'autre, et la seconde voit l'offre déjà traitée.
     *
     * Transaction gérée à la main plutôt que wrapInTransaction() : ce dernier ferme
     * l'EntityManager à la moindre exception, or un refus est un cas normal après lequel
     * la page (formulaire de contre-offre notamment) doit encore pouvoir s'afficher.
     *
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    private function withLockedPendingOffer(TradeOffer $offer, callable $action): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->entityManager->refresh($offer, LockMode::PESSIMISTIC_WRITE);

            if (!$offer->isPending()) {
                throw new \InvalidArgumentException('Cette offre a déjà été traitée.');
            }

            $result = $action();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    private function assertPending(TradeOffer $offer): void
    {
        if ($this->expireIfOverdue($offer)) {
            throw new \InvalidArgumentException('Cette offre a expiré.');
        }

        if (!$offer->isPending()) {
            throw new \InvalidArgumentException('Cette offre a déjà été traitée.');
        }
    }

    private function assertOwnsCard(User $owner, CardAnime|CardFilm|CardJeu $card, int $quantity): void
    {
        $userCard = $this->findUserCard($owner, $card);

        if (!$userCard || $userCard->getQuantity() < $quantity) {
            throw new \InvalidArgumentException(sprintf(
                '%s ne possède pas %dx "%s".',
                $owner->getPseudo(),
                $quantity,
                $card->getNom()
            ));
        }
    }

    private function findUserCard(User $owner, CardAnime|CardFilm|CardJeu $card): UserCardAnime|UserCardFilm|UserCardJeu|null
    {
        if ($card instanceof CardAnime) {
            return $this->entityManager->getRepository(UserCardAnime::class)
                ->findOneBy(['user' => $owner, 'cardAnime' => $card]);
        }

        if ($card instanceof CardFilm) {
            return $this->entityManager->getRepository(UserCardFilm::class)
                ->findOneBy(['user' => $owner, 'cardFilm' => $card]);
        }

        return $this->entityManager->getRepository(UserCardJeu::class)
            ->findOneBy(['user' => $owner, 'cardJeu' => $card]);
    }

    private function transferCard(User $from, User $to, CardAnime|CardFilm|CardJeu $card, int $quantity): void
    {
        $fromUserCard = $this->findUserCard($from, $card);

        if ($fromUserCard->getQuantity() <= $quantity) {
            $this->entityManager->remove($fromUserCard);
        } else {
            $fromUserCard->setQuantity($fromUserCard->getQuantity() - $quantity);
        }

        $toUserCard = $this->findUserCard($to, $card);

        // Journal des obtentions : la carte reçue par échange (pas comptée comme un drop).
        $this->entityManager->persist(new Obtention($to, $card, $quantity, SourceObtention::Echange, $toUserCard?->getQuantity() ?? 0));

        if ($toUserCard) {
            $toUserCard->setQuantity($toUserCard->getQuantity() + $quantity);
        } else {
            if ($card instanceof CardAnime) {
                $toUserCard = new UserCardAnime();
                $toUserCard->setCardAnime($card);
            } elseif ($card instanceof CardFilm) {
                $toUserCard = new UserCardFilm();
                $toUserCard->setCardFilm($card);
            } else {
                $toUserCard = new UserCardJeu();
                $toUserCard->setCardJeu($card);
            }
            $toUserCard->setUser($to);
            $toUserCard->setQuantity($quantity);
            $toUserCard->setObtainedAt(new \DateTimeImmutable());
            $this->entityManager->persist($toUserCard);
        }
    }
}
