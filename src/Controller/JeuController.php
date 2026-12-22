<?php

namespace App\Controller;

use App\Entity\Jeu;
use App\Enum\CardType;
use App\Form\JeuType;
use App\Service\CardComposer;
use App\Service\StatsAdmin;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/jeu')]
#[IsGranted('ROLE_ADMIN')]
final class JeuController extends AbstractController
{
    use OeuvreAdminTrait;

    #[Route(name: 'app_jeu_index', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $entityManager, PaginatorInterface $paginator, StatsAdmin $stats): Response
    {
        return $this->listerOeuvres($request, CardType::Jeu, JeuType::class, $entityManager, $paginator, $stats);
    }

    #[Route('/new', name: 'app_jeu_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $jeu = new Jeu();
        $form = $this->createForm(JeuType::class, $jeu);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($jeu);
            $entityManager->flush();

            $this->addFlash('success', 'Le jeu vidéo a été créé avec succès !');
            return $this->redirectToRoute('app_jeu_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('jeu/new.html.twig', [
            'jeu' => $jeu,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_jeu_show', methods: ['GET'])]
    public function show(Jeu $jeu, EntityManagerInterface $entityManager, StatsAdmin $stats): Response
    {
        return $this->ficherOeuvre(CardType::Jeu, $jeu, $entityManager, $stats);
    }

    #[Route('/{id}/edit', name: 'app_jeu_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Jeu $jeu, EntityManagerInterface $entityManager, CardComposer $composer): Response
    {
        $ancienNom = $jeu->getNom();
        $form = $this->createForm(JeuType::class, $jeu);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Le jeu vidéo a été modifié avec succès !');

            // Le nom du jeu est imprimé sur les cartes générées par l'éditeur : on les régénère.
            if ($jeu->getNom() !== $ancienNom) {
                $echecs = $composer->regenererComposees($jeu->getCards());
                $entityManager->flush();
                if ($echecs > 0) {
                    $this->addFlash('error', sprintf('%d carte(s) n\'ont pas pu être régénérées : lancez app:cartes:regenerer.', $echecs));
                }
            }
            return $this->redirectToRoute('app_jeu_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('jeu/edit.html.twig', [
            'jeu' => $jeu,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_jeu_delete', methods: ['POST'])]
    public function delete(Request $request, Jeu $jeu, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$jeu->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($jeu);
            $entityManager->flush();
            $this->addFlash('success', 'Le jeu vidéo a été supprimé avec succès !');
        }

        return $this->redirectToRoute('app_jeu_index', [], Response::HTTP_SEE_OTHER);
    }
}
