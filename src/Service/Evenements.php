<?php

namespace App\Service;

use App\Enum\CardType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Noms d'événement déjà utilisés par les cartes (champ `evenement`, EvenementTrait).
 */
class Evenements
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Événements d'une famille, dans l'ordre chronologique (première carte créée).
     *
     * @return list<string>
     */
    public function noms(CardType $type): array
    {
        return $this->entityManager->getRepository($type->cardClass())
            ->createQueryBuilder('c')
            ->select('c.evenement, MIN(c.id) AS HIDDEN premiere')
            ->where('c.evenement IS NOT NULL')
            ->groupBy('c.evenement')
            ->orderBy('premiere', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Événements des trois familles, sans doublon (suggestions des formulaires).
     *
     * @return list<string>
     */
    public function tous(): array
    {
        $noms = [];
        foreach (CardType::cases() as $type) {
            array_push($noms, ...$this->noms($type));
        }

        return array_values(array_unique($noms));
    }
}
