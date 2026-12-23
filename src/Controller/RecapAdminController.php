<?php

namespace App\Controller;

use App\Entity\Rarities;
use App\Entity\User;
use App\Service\RecapAnnuel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Récap annuel vu par les admins, en cours d'année : vérifier que les journaux se
 * remplissent (drops, échanges, badges) avant la vraie page de récap des joueurs.
 */
#[IsGranted('ROLE_ADMIN')]
class RecapAdminController extends AbstractController
{
    #[Route('/admin/recap', name: 'app_admin_recap')]
    public function index(Request $request, RecapAnnuel $recap, EntityManagerInterface $em): Response
    {
        $annees = $recap->annees();
        $annee = (int) ($request->query->get('annee') ?: $annees[0]);
        if (!in_array($annee, $annees, true)) {
            $annee = $annees[0];
        }

        $joueurs = $em->getRepository(User::class)->findBy([], ['pseudo' => 'ASC']);
        $joueur = null;
        if ((int) $request->query->get('joueur') > 0) {
            $joueur = $em->getRepository(User::class)->find((int) $request->query->get('joueur'));
        }

        return $this->render('admin/recap.html.twig', [
            'annees' => $annees,
            'annee' => $annee,
            'joueurs' => $joueurs,
            'joueur' => $joueur,
            'global' => $recap->global($annee),
            'perso' => $joueur ? $recap->pourJoueur($joueur, $annee) : null,
            'raretes' => $em->getRepository(Rarities::class)->findBy([], ['id' => 'ASC']),
        ]);
    }
}
