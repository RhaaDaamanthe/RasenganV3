<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `famille_admin(type)` : libellés d'une famille pour les pages d'administration
 * (templates/admin/_page_famille.html.twig et les pages qui l'étendent).
 */
class AdminExtension extends AbstractExtension
{
    private const FAMILLES = [
        'anime' => ['nom' => 'Animé', 'oeuvre' => 'animé', 'oeuvres' => 'animés', 'Oeuvres' => 'Animés', 'nouvelle' => 'Nouvel animé'],
        'film' => ['nom' => 'Film', 'oeuvre' => 'film', 'oeuvres' => 'films', 'Oeuvres' => 'Films', 'nouvelle' => 'Nouveau film'],
        'jeu' => ['nom' => 'Jeu vidéo', 'oeuvre' => 'jeu vidéo', 'oeuvres' => 'jeux vidéo', 'Oeuvres' => 'Jeux vidéo', 'nouvelle' => 'Nouveau jeu vidéo'],
    ];

    public function getFunctions(): array
    {
        return [
            new TwigFunction('famille_admin', fn (string $type): array => self::FAMILLES[$type] + ['type' => $type]),
            new TwigFunction('familles_admin', fn (): array => array_keys(self::FAMILLES)),
        ];
    }
}
