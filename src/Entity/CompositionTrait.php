<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Champs de l'éditeur de cartes (`App\Service\CardComposer`), communs aux trois familles.
 * Une carte dont l'image a été montée à la main garde `composition` à null.
 */
trait CompositionTrait
{
    /** Numéro affiché dans le médaillon des cartes générées par l'éditeur (null = aucun). */
    #[ORM\Column(nullable: true)]
    private ?int $numero = null;

    /**
     * Paramètres de l'éditeur de carte : image source du perso et cadrage choisi
     * (`source`, `x`, `y`, `scale`). Null pour une carte dont l'image a été montée à la main.
     *
     * @var array{source: string, x: float, y: float, scale: float}|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $composition = null;

    public function getNumero(): ?int
    {
        return $this->numero;
    }

    public function setNumero(?int $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    /**
     * @return array{source: string, x: float, y: float, scale: float}|null
     */
    public function getComposition(): ?array
    {
        return $this->composition;
    }

    /**
     * @param array{source: string, x: float, y: float, scale: float}|null $composition
     */
    public function setComposition(?array $composition): static
    {
        $this->composition = $composition;

        return $this;
    }

    /** Vrai si l'image de la carte est générée par l'éditeur (et donc régénérable). */
    public function isComposee(): bool
    {
        return $this->composition !== null;
    }
}
