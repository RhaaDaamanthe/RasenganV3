<?php

namespace App\Repository;

use App\Entity\CardFilm;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CardFilm>
 */
class CardFilmRepository extends ServiceEntityRepository
{
    use CarteComposeeTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CardFilm::class);
    }
}
