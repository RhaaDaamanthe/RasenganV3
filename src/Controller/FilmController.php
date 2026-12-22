<?php

namespace App\Controller;

use App\Entity\Film;
use App\Enum\CardType;
use App\Form\FilmType;
use App\Service\CardComposer;
use App\Service\StatsAdmin;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/film')]
#[IsGranted('ROLE_ADMIN')]
final class FilmController extends AbstractController
{
    use OeuvreAdminTrait;

    #[Route(name: 'app_film_index', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $entityManager, PaginatorInterface $paginator, StatsAdmin $stats): Response
    {
        return $this->listerOeuvres($request, CardType::Film, FilmType::class, $entityManager, $paginator, $stats);
    }

    #[Route('/new', name: 'app_film_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $film = new Film();
        $form = $this->createForm(FilmType::class, $film);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($film);
            $entityManager->flush();

            $this->addFlash('success', 'Le film a été créé avec succès !');
            return $this->redirectToRoute('app_film_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('film/new.html.twig', [
            'film' => $film,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_film_show', methods: ['GET'])]
    public function show(Film $film, EntityManagerInterface $entityManager, StatsAdmin $stats): Response
    {
        return $this->ficherOeuvre(CardType::Film, $film, $entityManager, $stats);
    }

    #[Route('/{id}/edit', name: 'app_film_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Film $film, EntityManagerInterface $entityManager, CardComposer $composer): Response
    {
        $ancienNom = $film->getNom();
        $form = $this->createForm(FilmType::class, $film);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'Le film a été modifié avec succès !');

            // Le nom du film est imprimé sur les cartes générées par l'éditeur : on les régénère.
            if ($film->getNom() !== $ancienNom) {
                $echecs = $composer->regenererComposees($film->getCards());
                $entityManager->flush();
                if ($echecs > 0) {
                    $this->addFlash('error', sprintf('%d carte(s) n\'ont pas pu être régénérées : lancez app:cartes:regenerer.', $echecs));
                }
            }
            return $this->redirectToRoute('app_film_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('film/edit.html.twig', [
            'film' => $film,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_film_delete', methods: ['POST'])]
    public function delete(Request $request, Film $film, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$film->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($film);
            $entityManager->flush();
            $this->addFlash('success', 'Le film a été supprimé avec succès !');
        }

        return $this->redirectToRoute('app_film_index', [], Response::HTTP_SEE_OTHER);
    }
}