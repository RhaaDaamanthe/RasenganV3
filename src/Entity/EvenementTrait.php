<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Événement d'une carte Event (« Noël 2024 », « Halloween 2025 »…), commun aux trois familles.
 * Simple texte : les cartes d'un même événement partagent exactement le même nom. Sert à
 * regrouper et filtrer les cartes Event dans le catalogue.
 */
trait EvenementTrait
{
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $evenement = null;

    public function getEvenement(): ?string
    {
        return $this->evenement;
    }

    public function setEvenement(?string $evenement): static
    {
        $evenement = $evenement !== null ? trim(preg_replace('/\s+/', ' ', $evenement)) : null;
        $this->evenement = $evenement !== '' ? $evenement : null;

        return $this;
    }
}
