<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserCardJeu;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCardJeu>
 */
class UserCardJeuRepository extends ServiceEntityRepository
{
    use UserCardTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCardJeu::class);
    }
}
