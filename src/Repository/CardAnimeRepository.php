<?php

namespace App\Repository;

use App\Entity\CardAnime;
use App\Entity\Anime;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CardAnime>
 */
class CardAnimeRepository extends ServiceEntityRepository
{
    use CarteComposeeTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CardAnime::class);
    }
}