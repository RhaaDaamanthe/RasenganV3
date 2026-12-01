<?php

namespace App\Repository;

/**
 * Requêtes de l'éditeur de cartes, communes aux repositories des trois familles.
 */
trait CarteComposeeTrait
{
    /**
     * Prochain numéro de chaque rareté pour pré-remplir l'éditeur : après le plus grand
     * numéro déjà attribué, et au moins après le nombre de cartes de la rareté (les cartes
     * montées à la main n'ont pas de numéro mais en occupent un). Une rareté vide commence
     * à 1. Numérotation propre à la famille, commune à toutes ses œuvres.
     *
     * @return array<int, int> id de rareté => prochain numéro
     */
    public function findProchainsNumeros(): array
    {
        $lignes = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.rarity) AS rarete, MAX(c.numero) AS maximum, COUNT(c.id) AS total')
            ->where('c.rarity IS NOT NULL')
            ->groupBy('c.rarity')
            ->getQuery()
            ->getArrayResult();

        $numeros = [];
        foreach ($lignes as $ligne) {
            $numeros[(int) $ligne['rarete']] = max((int) $ligne['maximum'], (int) $ligne['total']) + 1;
        }

        return $numeros;
    }

    /** Cartes dont l'image est générée par l'éditeur. */
    public function findComposees(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.composition IS NOT NULL')
            ->getQuery()
            ->getResult();
    }
}
