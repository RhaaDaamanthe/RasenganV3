<?php

namespace App\Repository;

use App\Entity\Badge;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Badge>
 */
class BadgeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Badge::class);
    }

    /**
     * @return Badge[]
     */
    public function findCollectorBadgesOrderedByLevel(): array
    {
        return $this->findBy(['type' => 'collectionneur'], ['level' => 'ASC']);
    }

    /**
     * @return Badge[]
     */
    public function findSeniorityBadgesOrderedByLevel(): array
    {
        return $this->findBy(['type' => 'anciennete'], ['level' => 'ASC']);
    }

    /**
     * @return Badge[]
     */
    public function findEventBadgesOrderedByPosition(): array
    {
        return $this->findBy(['type' => 'event'], ['position' => 'ASC']);
    }
}
