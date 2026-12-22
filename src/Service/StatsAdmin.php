<?php

namespace App\Service;

use App\Entity\Anime;
use App\Entity\Film;
use App\Entity\Jeu;
use App\Entity\User;
use App\Enum\CardType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chiffres affichés dans les pages d'administration d'une famille (choix du joueur, liste
 * des cartes, liste et fiche d'une œuvre). Requêtes groupées : une par tableau, jamais une
 * par ligne.
 */
class StatsAdmin
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Par joueur : cartes distinctes possédées, dernier drop, cartes en wishlist et part du
     * catalogue de la famille.
     *
     * @return array<int, array{cartes: int, dernierDrop: ?\DateTimeImmutable, wishlist: int, pourcentage: int}>
     */
    public function joueurs(CardType $type): array
    {
        $total = $this->em->getRepository($type->cardClass())->count([]);

        $stats = [];
        $possessions = $this->em->createQueryBuilder()
            ->select('IDENTITY(uc.user) AS userId, COUNT(uc.id) AS cartes, MAX(uc.obtainedAt) AS dernier')
            ->from($type->userCardClass(), 'uc')
            ->where('uc.quantity > 0')
            ->groupBy('uc.user')
            ->getQuery()->getArrayResult();
        foreach ($possessions as $ligne) {
            $stats[(int) $ligne['userId']] = [
                'cartes' => (int) $ligne['cartes'],
                'dernierDrop' => $ligne['dernier'] ? new \DateTimeImmutable((string) $ligne['dernier']) : null,
                'wishlist' => 0,
                'pourcentage' => $total ? (int) round($ligne['cartes'] * 100 / $total) : 0,
            ];
        }

        $wishlists = $this->em->createQueryBuilder()
            ->select('u.id AS userId, COUNT(w.id) AS n')
            ->from(User::class, 'u')
            ->join('u.wishlistCard' . ucfirst($type->value) . 's', 'w')
            ->groupBy('u.id')
            ->getQuery()->getArrayResult();
        foreach ($wishlists as $ligne) {
            $id = (int) $ligne['userId'];
            $stats[$id] ??= ['cartes' => 0, 'dernierDrop' => null, 'wishlist' => 0, 'pourcentage' => 0];
            $stats[$id]['wishlist'] = (int) $ligne['n'];
        }

        return $stats;
    }

    /** @return array<int, int> exemplaires distribués par id de carte */
    public function distribuees(CardType $type): array
    {
        $lignes = $this->em->createQueryBuilder()
            ->select('IDENTITY(uc.' . $type->cardProperty() . ') AS carteId, SUM(uc.quantity) AS n')
            ->from($type->userCardClass(), 'uc')
            ->groupBy('uc.' . $type->cardProperty())
            ->getQuery()->getArrayResult();

        return array_column(array_map(fn ($l) => ['id' => (int) $l['carteId'], 'n' => (int) $l['n']], $lignes), 'n', 'id');
    }

    /**
     * Nombre de cartes par rareté pour chaque œuvre.
     *
     * @param int[] $oeuvreIds
     * @return array<int, array<int, int>> [oeuvreId => [rareteId => nombre]]
     */
    public function repartitionParOeuvre(CardType $type, array $oeuvreIds): array
    {
        if (!$oeuvreIds) {
            return [];
        }

        $lignes = $this->em->createQueryBuilder()
            ->select('IDENTITY(c.' . $type->titleProperty() . ') AS oeuvreId, IDENTITY(c.rarity) AS rareteId, COUNT(c.id) AS n')
            ->from($type->cardClass(), 'c')
            ->where('c.' . $type->titleProperty() . ' IN (:ids)')
            ->groupBy('oeuvreId, rareteId')
            ->setParameter('ids', $oeuvreIds)
            ->getQuery()->getArrayResult();

        $repartition = [];
        foreach ($lignes as $l) {
            $repartition[(int) $l['oeuvreId']][(int) $l['rareteId']] = (int) $l['n'];
        }

        return $repartition;
    }

    /**
     * Fiche d'une œuvre : exemplaires distribués / tirage total, joueurs qui en possèdent au
     * moins une carte, cartes de l'œuvre en wishlist (toutes wishlists confondues).
     *
     * @return array{distribues: int, tirage: int, joueurs: int, wishlist: int}
     */
    public function oeuvre(CardType $type, Anime|Film|Jeu $oeuvre): array
    {
        $titre = $type->titleProperty();

        $tirage = (int) $this->em->createQueryBuilder()
            ->select('COALESCE(SUM(c.quantity), 0)')
            ->from($type->cardClass(), 'c')
            ->where('c.' . $titre . ' = :o')
            ->setParameter('o', $oeuvre)
            ->getQuery()->getSingleScalarResult();

        $possession = $this->em->createQueryBuilder()
            ->select('COALESCE(SUM(uc.quantity), 0) AS distribues, COUNT(DISTINCT uc.user) AS joueurs')
            ->from($type->userCardClass(), 'uc')
            ->join('uc.' . $type->cardProperty(), 'c')
            ->where('c.' . $titre . ' = :o')
            ->andWhere('uc.quantity > 0')
            ->setParameter('o', $oeuvre)
            ->getQuery()->getSingleResult();

        $wishlist = (int) $this->em->createQueryBuilder()
            ->select('COUNT(u.id)')
            ->from($type->cardClass(), 'c')
            ->join('c.wishlistedByUsers', 'u')
            ->where('c.' . $titre . ' = :o')
            ->setParameter('o', $oeuvre)
            ->getQuery()->getSingleScalarResult();

        return [
            'distribues' => (int) $possession['distribues'],
            'tirage' => $tirage,
            'joueurs' => (int) $possession['joueurs'],
            'wishlist' => $wishlist,
        ];
    }
}
