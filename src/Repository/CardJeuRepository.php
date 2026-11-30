<?php

namespace App\Repository;

use App\Entity\CardJeu;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CardJeu>
 */
class CardJeuRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CardJeu::class);
    }

    /**
     * Prochain numéro libre de chaque rareté (plus grand numéro + 1), commun à tous les
     * jeux, pour pré-remplir l'éditeur. Les numéros ne sont jamais réattribués : un trou
     * laissé par une suppression reste un trou. Une rareté absente commence à 1.
     *
     * @return array<int, int> id de rareté => prochain numéro
     */
    public function findProchainsNumeros(): array
    {
        $lignes = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.rarity) AS rarete, MAX(c.numero) AS maximum')
            ->groupBy('c.rarity')
            ->getQuery()
            ->getArrayResult();

        $numeros = [];
        foreach ($lignes as $ligne) {
            $numeros[(int) $ligne['rarete']] = (int) $ligne['maximum'] + 1;
        }

        return $numeros;
    }

    /** @return CardJeu[] cartes dont l'image est générée par l'éditeur */
    public function findComposees(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.composition IS NOT NULL')
            ->getQuery()
            ->getResult();
    }
}
