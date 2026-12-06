<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Date d'ajout d'une carte au jeu, commune aux trois familles (page « Nouveautés »).
 * Renseignée par le constructeur de la carte ; null pour les cartes créées avant son ajout.
 */
trait DateAjoutTrait
{
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
