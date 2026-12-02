<?php

namespace App\Repository;

use App\Entity\UserCardAnime;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCardAnime>
 */
class UserCardAnimeRepository extends ServiceEntityRepository
{
    use UserCardTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCardAnime::class);
    }
}