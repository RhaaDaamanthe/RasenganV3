<?php

namespace App\Twig;

use App\Service\Evenements;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `evenements_existants()` : noms d'événement déjà utilisés, pour la <datalist> des
 * formulaires de carte (templates/_evenements_datalist.html.twig).
 */
class EvenementsExtension extends AbstractExtension
{
    public function __construct(
        private readonly Evenements $evenements,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('evenements_existants', $this->evenements->tous(...)),
        ];
    }
}
