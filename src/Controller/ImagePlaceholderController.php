<?php

namespace App\Controller;

use App\Asset\CartePlaceholder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Dev uniquement : les images de cartes (public/images/Cartes/) ne sont pas versionnées,
 * un poste local n'en a donc qu'une partie. Quand une image demandée n'existe pas, le
 * serveur web retombe sur index.php (.htaccess) et cette route renvoie une carte de
 * remplacement au lieu d'une image cassée.
 *
 * Les pages n'y passent plus (PlaceholderPackages intègre l'image directement) : reste
 * utile pour une URL d'image ouverte à la main.
 *
 * La route n'existe pas en prod (`env: 'dev'`).
 */
final class ImagePlaceholderController extends AbstractController
{
    #[Route('/images/Cartes/{chemin}', name: 'app_dev_image_carte', requirements: ['chemin' => '.+'], env: 'dev', priority: 100)]
    public function carte(string $chemin): Response
    {
        $fichier = $this->getParameter('app.public_dir') . '/images/Cartes/' . $chemin;

        // Serveur sans réécriture conditionnelle (ex. `php -S ... public/index.php`) :
        // toutes les requêtes passent ici, y compris celles d'images présentes.
        if (!str_contains($chemin, '..') && is_file($fichier)) {
            return new BinaryFileResponse($fichier);
        }

        $svg = CartePlaceholder::svg($chemin);

        return new Response($svg, Response::HTTP_OK, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store',
        ]);
    }
}
