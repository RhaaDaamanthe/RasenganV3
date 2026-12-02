<?php

namespace App\Repository;

use App\Entity\User;
use App\Enum\CardType;

/**
 * Requêtes communes aux repositories de possession des trois familles.
 */
trait UserCardTrait
{
    /** Cartes du joueur, de la plus rare à la plus commune, puis par id de carte. */
    public function findByUserSorted(User $user): array
    {
        foreach (CardType::cases() as $type) {
            if ($type->userCardClass() === $this->getEntityName()) {
                break;
            }
        }

        return $this->createQueryBuilder('uc')
            ->leftJoin('uc.' . $type->cardProperty(), 'c')
            ->leftJoin('c.rarity', 'r')
            ->andWhere('uc.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.id', 'DESC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
