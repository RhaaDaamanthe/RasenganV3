<?php

namespace App\Controller;

use App\Entity\Anime;
use App\Form\AnimeType;
use App\Service\CardComposer;
use App\Service\RechercheTitre;
use App\Repository\AnimeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/anime')]
#[IsGranted('ROLE_ADMIN')]
final class AnimeController extends AbstractController
{
    #[Route(name: 'app_anime_index', methods: ['GET'])]
    public function index(AnimeRepository $animeRepository, PaginatorInterface $paginator, Request $request): Response
    {
        $search = trim($request->query->get('search', ''));

        $qb = $animeRepository->createQueryBuilder('a')
            ->orderBy('a.nom', 'ASC');

        if ($search !== '') {
            $qb->andWhere(RechercheTitre::condition('a', 'search'))
                ->setParameter('search', RechercheTitre::motif($search));
        }

        $animes = $paginator->paginate(
            $qb->getQuery(),
            $request->query->getInt('page', 1),
            30
        );

        return $this->render('anime/index.html.twig', [
            'animes' => $animes,
            'search' => $search,
        ]);
    }

    #[Route('/new', name: 'app_anime_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $anime = new Anime();
        $form = $this->createForm(AnimeType::class, $anime);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($anime);
            $entityManager->flush();

            $this->addFlash('success', 'L\'animé a été créé avec succès !');
            return $this->redirectToRoute('app_anime_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('anime/new.html.twig', [
            'anime' => $anime,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_anime_show', methods: ['GET'])]
    public function show(Anime $anime): Response
    {
        return $this->render('anime/show.html.twig', [
            'anime' => $anime,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_anime_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Anime $anime, EntityManagerInterface $entityManager, CardComposer $composer): Response
    {
        $ancienNom = $anime->getNom();
        $form = $this->createForm(AnimeType::class, $anime);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'L\'animé a été modifié avec succès !');

            // Le nom de l'animé est imprimé sur les cartes générées par l'éditeur : on les régénère.
            if ($anime->getNom() !== $ancienNom) {
                $echecs = $composer->regenererComposees($anime->getCards());
                $entityManager->flush();
                if ($echecs > 0) {
                    $this->addFlash('error', sprintf('%d carte(s) n\'ont pas pu être régénérées : lancez app:cartes:regenerer.', $echecs));
                }
            }
            return $this->redirectToRoute('app_anime_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('anime/edit.html.twig', [
            'anime' => $anime,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_anime_delete', methods: ['POST'])]
    public function delete(Request $request, Anime $anime, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$anime->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($anime);
            $entityManager->flush();
            $this->addFlash('success', 'L\'animé a été supprimé avec succès !');
        }

        return $this->redirectToRoute('app_anime_index', [], Response::HTTP_SEE_OTHER);
    }
}