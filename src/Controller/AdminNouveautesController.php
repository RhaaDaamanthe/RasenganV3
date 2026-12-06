<?php

namespace App\Controller;

use App\Enum\CardType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Date d'ajout d'une plage de cartes (« de la carte X à la carte Y »), pour faire
 * apparaître dans les Nouveautés des cartes créées avant que la date n'existe,
 * ou corriger la date d'un lot.
 */
#[IsGranted('ROLE_ADMIN')]
class AdminNouveautesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/admin/nouveautes/{type}', name: 'app_admin_nouveautes', requirements: ['type' => 'anime|film|jeu'], defaults: ['type' => 'anime'])]
    public function index(string $type, Request $request): Response
    {
        $cardType = CardType::from($type);

        if ($request->isMethod('POST')) {
            return $this->dater($cardType, $request);
        }

        $cartes = $this->entityManager->getRepository($cardType->cardClass())
            ->createQueryBuilder('c')
            ->addSelect('t')
            ->leftJoin('c.' . $cardType->titleProperty(), 't')
            ->orderBy('c.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $this->render('admin/nouveautes.html.twig', [
            'type' => $cardType,
            'cartes' => $cartes,
            'aujourdhui' => new \DateTimeImmutable(),
        ]);
    }

    private function dater(CardType $type, Request $request): Response
    {
        $retour = $this->redirectToRoute('app_admin_nouveautes', ['type' => $type->value]);

        if (!$this->isCsrfTokenValid('nouveautes_' . $type->value, $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Jeton invalide, réessaie.');

            return $retour;
        }

        $debut = $request->getPayload()->getInt('debut');
        $fin = $request->getPayload()->getInt('fin');
        if ($debut <= 0 || $fin <= 0) {
            $this->addFlash('error', 'Choisis la première et la dernière carte.');

            return $retour;
        }

        $retirer = $request->getPayload()->getString('action') === 'retirer';
        $date = null;
        if (!$retirer) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->getPayload()->getString('date')) ?: null;
            if ($date === null) {
                $this->addFlash('error', 'Date invalide.');

                return $retour;
            }
            // Heure courante : les cartes datées du même jour restent triées par id.
            $date = $date->setTime((int) date('H'), (int) date('i'), (int) date('s'));
        }

        $nombre = $this->entityManager->createQueryBuilder()
            ->update($type->cardClass(), 'c')
            ->set('c.createdAt', ':date')
            ->where('c.id BETWEEN :debut AND :fin')
            ->setParameter('date', $date, $date ? 'datetime_immutable' : null)
            ->setParameter('debut', min($debut, $fin))
            ->setParameter('fin', max($debut, $fin))
            ->getQuery()
            ->execute();

        $this->addFlash('success', $retirer
            ? sprintf('%d carte(s) retirée(s) des nouveautés.', $nombre)
            : sprintf('%d carte(s) datée(s) du %s.', $nombre, $date->format('d/m/Y')));

        return $retour;
    }
}
