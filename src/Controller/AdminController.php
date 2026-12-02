<?php

namespace App\Controller;

use App\Enum\CardType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class AdminController extends AbstractController
{
    #[Route('/admin', name: 'app_admin')]
    #[IsGranted('ROLE_ADMIN')]
    public function index(EntityManagerInterface $em): Response
    {
        // Nombre de cartes et d'œuvres par famille, affiché dans l'en-tête de chaque colonne.
        $stats = [];
        foreach (CardType::cases() as $type) {
            $stats[$type->value] = [
                'cartes' => $em->getRepository($type->cardClass())->count([]),
                'oeuvres' => $em->getRepository($type->titleClass())->count([]),
            ];
        }

        return $this->render('admin/index.html.twig', ['stats' => $stats]);
    }
}
