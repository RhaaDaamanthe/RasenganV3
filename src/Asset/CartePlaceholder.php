<?php

namespace App\Asset;

/**
 * Carte SVG de remplacement pour une image de public/images/Cartes/ absente en local
 * (ces images ne sont pas versionnées). Utilisée en dev seulement, par
 * PlaceholderPackages (image intégrée à la page) et ImagePlaceholderController (URL directe).
 */
final class CartePlaceholder
{
    /** Couleur de la carte de remplacement selon le dossier de rareté. */
    private const COULEURS = [
        'Communes' => '#8a8f98',
        'Rares' => '#3b82f6',
        'Épiques' => '#a855f7',
        'Legendaires' => '#f59e0b',
        'Mythiques' => '#ef4444',
        'Events' => '#10b981',
    ];

    /**
     * @param string $chemin chemin sous images/Cartes/, ex. "Rares/12_Rock Lee.webp"
     */
    public static function svg(string $chemin): string
    {
        $dossier = explode('/', $chemin)[0];
        $rarete = preg_replace('/^(Films|Jeux)_/', '', $dossier);
        $couleur = self::COULEURS[$rarete] ?? '#6b7280';

        // "12_Rock Lee.webp" -> "Rock Lee"
        $nom = pathinfo($chemin, PATHINFO_FILENAME);
        $nom = preg_replace('/^\d+_/', '', $nom);
        $nom = htmlspecialchars($nom, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $legende = htmlspecialchars($dossier, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="726" height="1000" viewBox="0 0 726 1000">
              <rect x="8" y="8" width="710" height="984" rx="36" fill="#1f2430" stroke="{$couleur}" stroke-width="16"/>
              <text x="363" y="470" text-anchor="middle" font-family="sans-serif" font-size="56" font-weight="bold" fill="#ffffff">{$nom}</text>
              <text x="363" y="550" text-anchor="middle" font-family="sans-serif" font-size="36" fill="{$couleur}">{$legende}</text>
              <text x="363" y="930" text-anchor="middle" font-family="sans-serif" font-size="28" fill="#9ca3af">image absente en local</text>
            </svg>
            SVG;
    }

    public static function dataUri(string $chemin): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode(self::svg($chemin));
    }
}
