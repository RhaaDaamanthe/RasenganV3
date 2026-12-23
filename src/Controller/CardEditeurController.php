<?php

namespace App\Controller;

use App\Entity\CardAnime;
use App\Entity\CardFilm;
use App\Entity\CardJeu;
use App\Entity\Rarities;
use App\Enum\CardType;
use App\Form\CardEditeurType;
use App\Service\Cadrage;
use App\Service\CardComposer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Éditeur de cartes (animé, film, jeu vidéo) : l'admin choisit l'image du perso, la place et
 * la zoome sur un aperçu en direct, puis le serveur génère l'image finale (cadre + perso +
 * textes) avec `CardComposer`. Une action par famille, qui délègue au code commun.
 */
#[IsGranted('ROLE_ADMIN')]
final class CardEditeurController extends AbstractController
{
    public function __construct(
        private readonly CardComposer $composer,
        private readonly EntityManagerInterface $em,
        private readonly Packages $packages,
    ) {
    }

    #[Route('/admin/cartes-anime/creer', name: 'app_card_anime_editeur_new', methods: ['GET', 'POST'])]
    public function nouvelleAnime(Request $request): Response
    {
        return $this->nouvelle($request, CardType::Anime);
    }

    #[Route('/admin/cartes-film/creer', name: 'app_card_film_editeur_new', methods: ['GET', 'POST'])]
    public function nouvelleFilm(Request $request): Response
    {
        return $this->nouvelle($request, CardType::Film);
    }

    #[Route('/admin/cartes-jeu/creer', name: 'app_card_jeu_editeur_new', methods: ['GET', 'POST'])]
    public function nouvelleJeu(Request $request): Response
    {
        return $this->nouvelle($request, CardType::Jeu);
    }

    #[Route('/admin/cartes-anime/{id}/editer', name: 'app_card_anime_editeur_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editerAnime(Request $request, CardAnime $carte): Response
    {
        return $this->editer($request, $carte);
    }

    #[Route('/admin/cartes-film/{id}/editer', name: 'app_card_film_editeur_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editerFilm(Request $request, CardFilm $carte): Response
    {
        return $this->editer($request, $carte);
    }

    #[Route('/admin/cartes-jeu/{id}/editer', name: 'app_card_jeu_editeur_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editerJeu(Request $request, CardJeu $carte): Response
    {
        return $this->editer($request, $carte);
    }

    private function nouvelle(Request $request, CardType $type): Response
    {
        $raretes = $this->composer->raretesDisponibles($type);
        if ($raretes === []) {
            $this->addFlash('error', 'Aucun cadre de carte n\'est installé (dossier public/' . CardComposer::dossierCadres($type) . ').');

            return $this->redirectToRoute($this->routeListe($type));
        }

        $classe = $type->cardClass();
        $carte = new $classe(); // numéro proposé par le JS une fois la rareté choisie

        // Préremplissage depuis la fiche d'une œuvre (?oeuvre=id&rarete=id).
        if (!$request->isMethod('POST')) {
            $oeuvre = (int) $request->query->get('oeuvre') ? $this->em->getRepository($type->titleClass())->find((int) $request->query->get('oeuvre')) : null;
            if ($oeuvre !== null) {
                $carte->{'set' . ucfirst($type->titleProperty())}($oeuvre);
            }
            if (in_array((int) $request->query->get('rarete'), $raretes, false)) {
                $carte->setRarity($this->em->getRepository(Rarities::class)->find((int) $request->query->get('rarete')));
            }
        }
        $form = $this->createForm(CardEditeurType::class, $carte, [
            'type' => $type,
            'raretes_disponibles' => $raretes,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $fichier */
            $fichier = $form->get('image')->getData();

            try {
                $source = $this->composer->enregistrerSource($type, $fichier);
            } catch (\Throwable $e) {
                $form->get('image')->addError(new FormError($e->getMessage()));

                return $this->afficher('card_editeur/new.html.twig', $form, $carte);
            }

            $carte->setQuantity($carte->getRarity()?->getQuantiteParDefaut() ?? 1);
            $carte->setComposition($this->composition($type, $form, $source['chemin'], $source['largeur'], $source['hauteur']));

            try {
                // Premier flush pour obtenir l'id (il entre dans le nom du fichier généré).
                $this->em->persist($carte);
                $this->em->flush();
                $this->composer->generer($carte);
                $this->em->flush();
            } catch (\Throwable $e) {
                if ($carte->getId() !== null) {
                    $this->em->remove($carte);
                    $this->em->flush();
                }
                $this->composer->supprimer($source['chemin']);
                $this->composer->supprimer($carte->getImagePath());
                $this->addFlash('error', 'La carte n\'a pas pu être générée : ' . $e->getMessage());

                return $this->afficher('card_editeur/new.html.twig', $form, $carte);
            }

            $this->addFlash('success', sprintf('La carte « %s » a été créée.', $carte->getNom()));

            // « Créer et en faire une autre » : retour à l'éditeur, même œuvre et même rareté.
            if ($request->request->has('encore')) {
                return $this->redirectToRoute('app_card_' . $type->value . '_editeur_new', [
                    'oeuvre' => $type->titleOf($carte)?->getId(),
                    'rarete' => $carte->getRarity()?->getId(),
                ], Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute($this->routeListe($type), [], Response::HTTP_SEE_OTHER);
        }

        return $this->afficher('card_editeur/new.html.twig', $form, $carte);
    }

    /**
     * Recadrage / modification d'une carte. Une carte montée à la main (sans composition)
     * peut passer à l'éditeur, à condition d'envoyer l'image du perso.
     */
    private function editer(Request $request, CardAnime|CardFilm|CardJeu $carte): Response
    {
        $type = CardType::fromCard($carte);
        $etaitComposee = $carte->isComposee();
        $ancienneComposition = $carte->getComposition();
        $ancienneImage = $carte->getImagePath();

        $form = $this->createForm(CardEditeurType::class, $carte, [
            'type' => $type,
            'image_requise' => !$etaitComposee,
            'raretes_disponibles' => $this->composer->raretesDisponibles($type),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $fichier */
            $fichier = $form->get('image')->getData();
            $nouvelleSource = null;

            try {
                if ($fichier !== null) {
                    $nouvelleSource = $this->composer->enregistrerSource($type, $fichier);
                    $source = $nouvelleSource;
                } else {
                    [$largeur, $hauteur] = $this->composer->dimensionsSource($ancienneComposition['source']);
                    $source = ['chemin' => $ancienneComposition['source'], 'largeur' => $largeur, 'hauteur' => $hauteur];
                }

                $carte->setQuantity($carte->getRarity()?->getQuantiteParDefaut() ?? 1);
                $carte->setComposition($this->composition($type, $form, $source['chemin'], $source['largeur'], $source['hauteur']));
                if (!$etaitComposee) {
                    // L'image montée à la main est conservée sur le disque : generer() ne
                    // doit pas la supprimer en la remplaçant.
                    $carte->setImagePath(null);
                }
                $this->composer->generer($carte);
                $this->em->flush();
            } catch (\Throwable $e) {
                $this->composer->supprimer($nouvelleSource['chemin'] ?? null);
                $this->addFlash('error', 'La carte n\'a pas pu être générée : ' . $e->getMessage());
                $this->em->refresh($carte);

                return $this->redirectToRoute('app_card_' . $type->value . '_editeur_edit', ['id' => $carte->getId()]);
            }

            if ($nouvelleSource !== null && $ancienneComposition !== null) {
                $this->composer->supprimer($ancienneComposition['source']);
            }

            $this->addFlash('success', sprintf('La carte « %s » a été mise à jour.', $carte->getNom()));

            return $this->redirectToRoute($this->routeListe($type), [], Response::HTTP_SEE_OTHER);
        }

        return $this->afficher('card_editeur/edit.html.twig', $form, $carte, $ancienneImage);
    }

    /**
     * Cadrage choisi dans l'éditeur, borné côté serveur ; cadrage par défaut si les champs
     * cachés sont vides (JS désactivé) ou incohérents.
     */
    private function composition(CardType $type, FormInterface $form, string $source, int $largeur, int $hauteur): array
    {
        $cadrage = Cadrage::depuisSaisie(
            $form->get('cadrageX')->getData(),
            $form->get('cadrageY')->getData(),
            $form->get('cadrageScale')->getData(),
        );
        $cadrage = $cadrage !== null && $cadrage->scale > 0
            ? CardComposer::borner($type, $cadrage, $largeur, $hauteur)
            : CardComposer::cadrageParDefaut($type, $largeur, $hauteur);

        return [
            'source' => $source, 'x' => $cadrage->x, 'y' => $cadrage->y, 'scale' => $cadrage->scale,
            'titreDeuxLignes' => (bool) $form->get('titreDeuxLignes')->getData(),
        ];
    }

    private function routeListe(CardType $type): string
    {
        return 'app_card_' . $type->value . '_index';
    }

    private function afficher(string $template, FormInterface $form, CardAnime|CardFilm|CardJeu $carte, ?string $imageActuelle = null): Response
    {
        $type = CardType::fromCard($carte);
        $config = $this->composer->configurationEditeur($type);
        $config['police'] = $this->packages->getUrl($config['police']);
        foreach ($config['raretes'] as $id => $rarete) {
            $config['raretes'][$id]['cadre'] = $this->packages->getUrl($rarete['cadre']);
        }

        $config['numeros'] = $this->em->getRepository($type->cardClass())->findProchainsNumeros();

        $composition = $carte->getComposition();
        $config['initial'] = $composition !== null ? [
            'source' => $this->packages->getUrl($composition['source']),
            'x' => $composition['x'],
            'y' => $composition['y'],
            'scale' => $composition['scale'],
        ] : null;

        return $this->render($template, [
            'form' => $form,
            'carte' => $carte,
            'type' => $type->value,
            'champ_titre' => $type->titleProperty(),
            'libelle_titre' => $type->titleLabel(),
            'route_liste' => $this->routeListe($type),
            'image_actuelle' => $imageActuelle,
            'config_editeur' => $config,
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? 422 : 200));
    }
}
