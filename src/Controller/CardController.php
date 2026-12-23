<?php

namespace App\Controller;

use App\Entity\CardAnime;
use App\Entity\CardFilm;
use App\Entity\CardJeu;
use App\Entity\Rarities;
use App\Enum\CardType;
use App\Form\CardAnimeType;
use App\Form\CardFilmType;
use App\Form\CardJeuType;
use App\Service\CardComposer;
use App\Service\RechercheTitre;
use App\Service\StatsAdmin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD des cartes montées à la main (import d'une image déjà assemblée), pour les trois
 * familles. Chaque route garde son action et délègue au code commun paramétré par CardType.
 */
#[IsGranted('ROLE_ADMIN')]
final class CardController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CardComposer $composer,
        private readonly StatsAdmin $statsAdmin,
    ) {
    }

    #[Route('/card/anime', name: 'app_card_anime_index', methods: ['GET'])]
    public function animeIndex(Request $request): Response { return $this->index($request, CardType::Anime); }

    #[Route('/card/film', name: 'app_card_film_index', methods: ['GET'])]
    public function filmIndex(Request $request): Response { return $this->index($request, CardType::Film); }

    #[Route('/card/jeu', name: 'app_card_jeu_index', methods: ['GET'])]
    public function jeuIndex(Request $request): Response { return $this->index($request, CardType::Jeu); }

    #[Route('/card/anime/new', name: 'app_card_anime_new', methods: ['GET', 'POST'])]
    public function animeNew(Request $request): Response { return $this->form($request, new CardAnime(), true); }

    #[Route('/card/film/new', name: 'app_card_film_new', methods: ['GET', 'POST'])]
    public function filmNew(Request $request): Response { return $this->form($request, new CardFilm(), true); }

    #[Route('/card/jeu/new', name: 'app_card_jeu_new', methods: ['GET', 'POST'])]
    public function jeuNew(Request $request): Response { return $this->form($request, new CardJeu(), true); }

    #[Route('/card/anime/{id}/edit', name: 'app_card_anime_edit', methods: ['GET', 'POST'])]
    public function animeEdit(Request $request, CardAnime $card): Response { return $this->form($request, $card, false); }

    #[Route('/card/film/{id}/edit', name: 'app_card_film_edit', methods: ['GET', 'POST'])]
    public function filmEdit(Request $request, CardFilm $card): Response { return $this->form($request, $card, false); }

    #[Route('/card/jeu/{id}/edit', name: 'app_card_jeu_edit', methods: ['GET', 'POST'])]
    public function jeuEdit(Request $request, CardJeu $card): Response { return $this->form($request, $card, false); }

    #[Route('/card/anime/{id}', name: 'app_card_anime_delete', methods: ['POST'])]
    public function animeDelete(Request $request, CardAnime $card): Response { return $this->delete($request, $card); }

    #[Route('/card/film/{id}', name: 'app_card_film_delete', methods: ['POST'])]
    public function filmDelete(Request $request, CardFilm $card): Response { return $this->delete($request, $card); }

    #[Route('/card/jeu/{id}', name: 'app_card_jeu_delete', methods: ['POST'])]
    public function jeuDelete(Request $request, CardJeu $card): Response { return $this->delete($request, $card); }

    private const CARTES_PAR_PAGE = 30;

    /**
     * Liste des cartes d'une famille, filtrée côté serveur : texte (nom, description, œuvre
     * ou surnom), œuvre, origine (éditeur / montée à la main), rareté, stock épuisé.
     */
    private function index(Request $request, CardType $type): Response
    {
        $filtres = [
            'q' => trim((string) $request->query->get('q', '')),
            'oeuvre' => (int) $request->query->get('oeuvre') ?: null,
            'origine' => in_array($request->query->get('origine'), ['editeur', 'montee'], true) ? $request->query->get('origine') : null,
            'rarete' => (int) $request->query->get('rarete') ?: null,
            'epuise' => $request->query->getBoolean('epuise'),
        ];

        $distribuees = $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(uc.quantity), 0)')
            ->from($type->userCardClass(), 'uc')
            ->where(sprintf('uc.%s = c', $type->cardProperty()))
            ->getDQL();

        $qb = $this->entityManager->getRepository($type->cardClass())->createQueryBuilder('c')
            ->leftJoin('c.' . $type->titleProperty(), 't');
        if ($filtres['q'] !== '') {
            $qb->andWhere('LOWER(c.nom) LIKE :q OR LOWER(c.description) LIKE :q OR ' . RechercheTitre::condition('t', 'q'))
                ->setParameter('q', RechercheTitre::motif($filtres['q']));
        }
        if ($filtres['oeuvre']) {
            $qb->andWhere('t.id = :oeuvre')->setParameter('oeuvre', $filtres['oeuvre']);
        }
        if ($filtres['origine']) {
            $qb->andWhere($filtres['origine'] === 'editeur' ? 'c.composition IS NOT NULL' : 'c.composition IS NULL');
        }

        // Compteurs des pastilles de rareté et « stock épuisé », avant ces deux filtres.
        $parRarete = [];
        foreach ((clone $qb)->select('IDENTITY(c.rarity) AS rid, COUNT(c.id) AS n')->groupBy('rid')->getQuery()->getArrayResult() as $ligne) {
            $parRarete[(int) $ligne['rid']] = (int) $ligne['n'];
        }
        $epuises = (int) (clone $qb)->select('COUNT(c.id)')->andWhere("c.quantity <= ($distribuees)")->getQuery()->getSingleScalarResult();

        if ($filtres['rarete']) {
            $qb->andWhere('c.rarity = :rarete')->setParameter('rarete', $filtres['rarete']);
        }
        if ($filtres['epuise']) {
            $qb->andWhere("c.quantity <= ($distribuees)");
        }

        $total = (int) (clone $qb)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / self::CARTES_PAR_PAGE));
        $page = min(max(1, (int) ($request->query->get('page') ?: 1)), $pages);

        $cartes = $qb->addSelect('t')
            ->orderBy('c.id', 'DESC')
            ->setFirstResult(($page - 1) * self::CARTES_PAR_PAGE)
            ->setMaxResults(self::CARTES_PAR_PAGE)
            ->getQuery()->getResult();

        return $this->render('admin/cartes.html.twig', [
            'type' => $type->value,
            'cartes' => $cartes,
            'filtres' => $filtres,
            'parRarete' => $parRarete,
            'epuises' => $epuises,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'distribuees' => $this->statsAdmin->distribuees($type),
            'raretes' => $this->entityManager->getRepository(Rarities::class)->findBy([], ['id' => 'ASC']),
            'oeuvres' => $this->entityManager->getRepository($type->titleClass())->findBy([], ['nom' => 'ASC']),
            'totalCartes' => $this->entityManager->getRepository($type->cardClass())->count([]),
            'totalOeuvres' => $this->entityManager->getRepository($type->titleClass())->count([]),
        ]);
    }

    /** Création (`$nouvelle`) ou modification d'une carte montée à la main. */
    private function form(Request $request, CardAnime|CardFilm|CardJeu $card, bool $nouvelle): Response
    {
        $type = CardType::fromCard($card);
        $vue = 'admin/carte_importee.html.twig';
        $parametres = [
            'type' => $type->value,
            'carte' => $card,
            'nouvelle' => $nouvelle,
            'champ_titre' => $type->titleProperty(),
        ];

        // Une carte générée par l'éditeur se modifie dans l'éditeur, qui régénère son image.
        if (!$nouvelle && $card->isComposee()) {
            return $this->redirectToRoute("app_card_{$type->value}_editeur_edit", ['id' => $card->getId()]);
        }

        $formType = match ($type) {
            CardType::Anime => CardAnimeType::class,
            CardType::Film => CardFilmType::class,
            CardType::Jeu => CardJeuType::class,
        };
        $form = $this->createForm($formType, $card, $nouvelle ? ['image_obligatoire' => true] : []);
        $form->handleRequest($request);
        $parametres['form'] = $form;

        if ($form->isSubmitted() && $form->isValid()) {
            // Quantité déterminée automatiquement par la rareté choisie
            $card->setQuantity($card->getRarity()?->getQuantiteParDefaut() ?? 1);

            // En modification, sans nouvelle image on garde l'actuelle.
            $imageFile = $form->get('imagePath')->getData();
            if ($imageFile instanceof UploadedFile) {
                try {
                    $card->setImagePath($this->enregistrerImage($imageFile, $type, $card->getRarity()));
                } catch (FileException $e) {
                    $this->addFlash('error', "Erreur lors du téléchargement de l'image. La carte n'a pas été "
                        . ($nouvelle ? 'créée' : 'modifiée') . ' : ' . $e->getMessage());

                    return $this->render($vue, $parametres, new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
                }
            }

            if ($nouvelle) {
                $this->entityManager->persist($card);
            }
            $this->entityManager->flush();
            $this->addFlash('success', $nouvelle ? 'La carte a été créée avec succès !' : 'La carte a été modifiée avec succès !');

            return $this->redirectToRoute("app_card_{$type->value}_index", [], Response::HTTP_SEE_OTHER);
        }

        return $this->render($vue, $parametres);
    }

    private function delete(Request $request, CardAnime|CardFilm|CardJeu $card): Response
    {
        $type = CardType::fromCard($card);

        if ($this->isCsrfTokenValid('delete' . $card->getId(), $request->getPayload()->getString('_token'))) {
            // Carte générée par l'éditeur : son image source part avec elle.
            $this->composer->supprimer($card->getComposition()['source'] ?? null);

            $imagePath = $card->getImagePath();
            if ($imagePath) {
                $absolutePath = $this->getParameter('app.public_dir') . '/' . $imagePath;
                if (file_exists($absolutePath)) {
                    unlink($absolutePath);
                }
            }

            $this->entityManager->remove($card);
            $this->entityManager->flush();
            $this->addFlash('success', 'La carte a été supprimée avec succès !');
        }

        return $this->redirectToRoute("app_card_{$type->value}_index", [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Range l'image envoyée dans le dossier de la famille et de la rareté
     * (`CardType::imageFolder()`) sous son nom d'origine nettoyé, et renvoie le chemin
     * public à stocker dans `imagePath`.
     *
     * @throws FileException si le dossier ne peut pas être créé ou le fichier déplacé
     */
    private function enregistrerImage(UploadedFile $imageFile, CardType $type, Rarities $rarity): string
    {
        $dossier = $type->imageFolder($rarity->getLibelle());
        $targetDirectory = $this->getParameter('app.public_dir') . '/' . $dossier;

        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0777, true) && !is_dir($targetDirectory)) {
            throw new FileException(sprintf('Le dossier "%s" n’a pas pu être créé.', $targetDirectory));
        }

        $newFilename = $this->cleanFilename($imageFile->getClientOriginalName());
        $imageFile->move($targetDirectory, $newFilename);

        return $dossier . '/' . $newFilename;
    }

    /**
     * Nom de fichier sans accents ni caractères spéciaux (underscores et tirets conservés).
     */
    private function cleanFilename(string $filename): string
    {
        $info = pathinfo($filename);
        $extension = $info['extension'] ?? '';

        $cleanedName = iconv('UTF-8', 'ASCII//TRANSLIT', $info['filename']);
        if ($cleanedName === false) {
            $cleanedName = $info['filename'];
        }
        $cleanedName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $cleanedName);

        return $cleanedName . ($extension === '' ? '' : '.' . $extension);
    }
}
