<?php

namespace App\Repository;

use App\Entity\UserCardFilm;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCardFilm>
 */
class UserCardFilmRepository extends ServiceEntityRepository
{
    use UserCardTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCardFilm::class);
    }
}
