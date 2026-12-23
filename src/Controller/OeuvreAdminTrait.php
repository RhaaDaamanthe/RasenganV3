<?php

namespace App\Controller;

use App\Entity\Anime;
use App\Entity\Film;
use App\Entity\Jeu;
use App\Entity\Rarities;
use App\Enum\CardType;
use App\Service\RechercheTitre;
use App\Service\StatsAdmin;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Liste et fiche d'une œuvre en administration, communes à AnimeController,
 * FilmController et JeuController (templates admin/oeuvres.html.twig et admin/oeuvre.html.twig).
 */
trait OeuvreAdminTrait
{
    private const OEUVRES_PAR_PAGE = 20;
    private const TRIS = ['nom' => 'Nom A → Z', 'nom_desc' => 'Nom Z → A', 'cartes' => 'Nb de cartes'];

    private function listerOeuvres(Request $request, CardType $type, string $formType, EntityManagerInterface $em, PaginatorInterface $paginator, StatsAdmin $stats): Response
    {
        $search = trim((string) $request->query->get('search', ''));
        $tri = array_key_exists($request->query->get('tri'), self::TRIS) ? $request->query->get('tri') : 'nom';

        $qb = $em->getRepository($type->titleClass())->createQueryBuilder('o')
            ->addSelect(sprintf('(SELECT COUNT(c2.id) FROM %s c2 WHERE c2.%s = o) AS HIDDEN nbCartes', $type->cardClass(), $type->titleProperty()));
        if ($search !== '') {
            $qb->andWhere(RechercheTitre::condition('o', 'search'))
                ->setParameter('search', RechercheTitre::motif($search));
        }
        match ($tri) {
            'nom_desc' => $qb->orderBy('o.nom', 'DESC'),
            'cartes' => $qb->orderBy('nbCartes', 'DESC')->addOrderBy('o.nom', 'ASC'),
            default => $qb->orderBy('o.nom', 'ASC'),
        };

        $oeuvres = $paginator->paginate($qb->getQuery(), (int) ($request->query->get('page') ?: 1), self::OEUVRES_PAR_PAGE, ['wrap-queries' => true]);
        $ids = array_map(fn ($o) => $o->getId(), iterator_to_array($oeuvres));

        $classe = $type->titleClass();
        $nouvelle = $this->createForm($formType, new $classe(), [
            'action' => $this->generateUrl('app_' . $type->value . '_new'),
        ]);

        return $this->render('admin/oeuvres.html.twig', [
            'type' => $type->value,
            'oeuvres' => $oeuvres,
            'search' => $search,
            'tri' => $tri,
            'tris' => self::TRIS,
            'repartition' => $stats->repartitionParOeuvre($type, $ids),
            'raretes' => $em->getRepository(Rarities::class)->findBy([], ['id' => 'ASC']),
            'nouvelle' => $nouvelle,
            'totalCartes' => $em->getRepository($type->cardClass())->count([]),
        ]);
    }

    private function ficherOeuvre(CardType $type, Anime|Film|Jeu $oeuvre, EntityManagerInterface $em, StatsAdmin $stats): Response
    {
        // De la plus rare à la plus commune, les Event à la fin.
        $raretes = $em->getRepository(Rarities::class)->findBy([], ['id' => 'DESC']);
        usort($raretes, fn (Rarities $a, Rarities $b) => $a->isEvent() <=> $b->isEvent());
        $parRarete = array_fill_keys(array_map(fn (Rarities $r) => $r->getId(), $raretes), []);
        foreach ($oeuvre->getCards() as $carte) {
            $parRarete[$carte->getRarity()?->getId() ?? Rarities::COMMUNE][] = $carte;
        }

        return $this->render('admin/oeuvre.html.twig', [
            'type' => $type->value,
            'oeuvre' => $oeuvre,
            'raretes' => $raretes,
            'parRarete' => $parRarete,
            'stats' => $stats->oeuvre($type, $oeuvre),
        ]);
    }
}
