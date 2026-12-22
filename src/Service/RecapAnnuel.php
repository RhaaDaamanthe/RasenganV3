<?php

namespace App\Service;

use App\Entity\MouvementBadge;
use App\Entity\Obtention;
use App\Entity\Rarities;
use App\Entity\TradeOffer;
use App\Entity\User;
use App\Enum\CardType;
use App\Enum\SourceObtention;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Chiffres du récap annuel, calculés à partir des journaux (Obtention, MouvementBadge).
 * Les lignes d'une année sont chargées puis agrégées en PHP (`resumer()`, sans base,
 * testée unitairement) : quelques milliers de lignes par an, et le DQL n'a pas de
 * fonctions de date pour grouper par mois ou par jour.
 *
 * « Drops » = roue + attribution manuelle + mythiques, doublons compris ; les cartes
 * reçues par échange sont comptées à part.
 */
class RecapAnnuel
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Années ayant au moins une obtention, plus l'année en cours, de la plus récente à la plus ancienne. */
    public function annees(): array
    {
        $dates = $this->em->createQueryBuilder()
            ->select('MIN(o.obtenueLe) AS premiere')
            ->from(Obtention::class, 'o')
            ->getQuery()->getSingleScalarResult();

        $courante = (int) date('Y');
        $premiere = $dates ? (int) substr((string) $dates, 0, 4) : $courante;

        return range($courante, min($premiere, $courante));
    }

    public function global(int $annee): array
    {
        $resume = self::resumer($this->lignes($annee), $this->raretes());

        $qb = $this->em->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(TradeOffer::class, 't')
            ->where('t.status = :statut')
            ->setParameter('statut', TradeOffer::STATUS_ACCEPTED);
        $resume['echangesConclus'] = (int) $this->dansLAnnee($qb, 't.resolvedAt', $annee)
            ->getQuery()->getSingleScalarResult();

        $resume['nouvellesCartes'] = [];
        foreach (CardType::cases() as $type) {
            $qb = $this->em->createQueryBuilder()->select('COUNT(c.id)')->from($type->cardClass(), 'c');
            $resume['nouvellesCartes'][$type->value] = (int) $this->dansLAnnee($qb, 'c.createdAt', $annee)
                ->getQuery()->getSingleScalarResult();
        }

        return $resume;
    }

    public function pourJoueur(User $user, int $annee): array
    {
        $resume = self::resumer($this->lignes($annee, $user), $this->raretes());

        $qb = $this->em->createQueryBuilder()
            ->select('m')
            ->from(MouvementBadge::class, 'm')
            ->where('m.user = :user')
            ->orderBy('m.le', 'ASC')
            ->setParameter('user', $user);
        $resume['badges'] = $this->dansLAnnee($qb, 'm.le', $annee)
            ->getQuery()->getResult();

        return $resume;
    }

    /**
     * Agrège des lignes d'obtention (tableaux : famille, carteId, carteNom, carteImage,
     * rareteId, oeuvreId, oeuvreNom, quantite, doublons, source, obtenueLe).
     *
     * @param array<int, string> $raretes libellé par id de rareté, dans l'ordre d'affichage
     */
    public static function resumer(array $lignes, array $raretes): array
    {
        $r = [
            'drops' => 0,
            'doublons' => 0,
            'parFamille' => array_fill_keys(array_map(fn (CardType $t) => $t->value, CardType::cases()), 0),
            'parRarete' => array_fill_keys(array_keys($raretes), 0),
            'parSource' => array_fill_keys(array_map(fn (SourceObtention $s) => $s->value, SourceObtention::cases()), 0),
            'recuesParEchange' => 0,
            'mythiques' => 0,
            'moisLePlusActif' => null,
            'record' => null,
            'carteLaPlusDroppee' => null,
            'oeuvreLaPlusDroppee' => null,
            'premiere' => null,
            'derniere' => null,
            'cartes' => [],
        ];
        $mois = $jours = $cartes = $oeuvres = [];

        foreach ($lignes as $l) {
            $source = $l['source'] instanceof SourceObtention ? $l['source'] : SourceObtention::from($l['source']);
            $date = $l['obtenueLe'] instanceof \DateTimeInterface
                ? \DateTimeImmutable::createFromInterface($l['obtenueLe'])
                : new \DateTimeImmutable($l['obtenueLe']);
            $quantite = (int) $l['quantite'];
            $l['source'] = $source;
            $l['obtenueLe'] = $date;
            $r['cartes'][] = $l;
            $r['parSource'][$source->value] += $quantite;

            if (!$source->estUnDrop()) {
                $r['recuesParEchange'] += $quantite;
                continue;
            }

            $r['drops'] += $quantite;
            $r['doublons'] += (int) $l['doublons'];
            $r['parFamille'][$l['famille']] = ($r['parFamille'][$l['famille']] ?? 0) + $quantite;
            $r['parRarete'][$l['rareteId']] = ($r['parRarete'][$l['rareteId']] ?? 0) + $quantite;
            if ($source === SourceObtention::Mythique) {
                $r['mythiques'] += $quantite;
            }

            $mois[$date->format('Y-m')] = ($mois[$date->format('Y-m')] ?? 0) + $quantite;
            $jours[$date->format('Y-m-d')] = ($jours[$date->format('Y-m-d')] ?? 0) + $quantite;

            $cle = $l['famille'] . ':' . $l['carteId'];
            $cartes[$cle] ??= ['ligne' => $l, 'total' => 0];
            $cartes[$cle]['total'] += $quantite;

            if ($l['oeuvreId'] !== null) {
                $cle = $l['famille'] . ':' . $l['oeuvreId'];
                $oeuvres[$cle] ??= ['famille' => $l['famille'], 'nom' => $l['oeuvreNom'], 'total' => 0];
                $oeuvres[$cle]['total'] += $quantite;
            }

            if ($r['premiere'] === null || $date < $r['premiere']['obtenueLe']) {
                $r['premiere'] = $l;
            }
            if ($r['derniere'] === null || $date >= $r['derniere']['obtenueLe']) {
                $r['derniere'] = $l;
            }
        }

        usort($r['cartes'], fn ($a, $b) => $a['obtenueLe'] <=> $b['obtenueLe']);

        if ($mois) {
            $cle = self::maximum($mois);
            $r['moisLePlusActif'] = ['mois' => $cle, 'total' => $mois[$cle]];
        }
        if ($jours) {
            $cle = self::maximum($jours);
            $r['record'] = ['jour' => $cle, 'total' => $jours[$cle]];
        }
        if ($cartes) {
            $c = $cartes[self::maximum(array_map(fn ($c) => $c['total'], $cartes))];
            $r['carteLaPlusDroppee'] = $c['ligne'] + ['total' => $c['total']];
        }
        if ($oeuvres) {
            $r['oeuvreLaPlusDroppee'] = $oeuvres[self::maximum(array_map(fn ($o) => $o['total'], $oeuvres))];
        }

        return $r;
    }

    /** Clé de la plus grande valeur ; à égalité, la première rencontrée (la plus ancienne). */
    private static function maximum(array $totaux): string|int
    {
        $meilleure = array_key_first($totaux);
        foreach ($totaux as $cle => $total) {
            if ($total > $totaux[$meilleure]) {
                $meilleure = $cle;
            }
        }

        return $meilleure;
    }

    private function lignes(int $annee, ?User $user = null): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('o.famille, o.carteId, o.carteNom, o.carteImage, IDENTITY(o.rarete) AS rareteId,
                o.oeuvreId, o.oeuvreNom, o.quantite, o.doublons, o.source, o.obtenueLe')
            ->from(Obtention::class, 'o')
            ->orderBy('o.obtenueLe', 'ASC');
        $this->dansLAnnee($qb, 'o.obtenueLe', $annee);

        if ($user !== null) {
            $qb->andWhere('o.user = :user')->setParameter('user', $user);
        }

        return $qb->getQuery()->getArrayResult();
    }

    /** @return array<int, string> */
    private function raretes(): array
    {
        $raretes = [];
        foreach ($this->em->getRepository(Rarities::class)->findBy([], ['id' => 'ASC']) as $rarete) {
            $raretes[$rarete->getId()] = $rarete->getLibelle();
        }

        return $raretes;
    }

    private function dansLAnnee(QueryBuilder $qb, string $champ, int $annee): QueryBuilder
    {
        return $qb
            ->andWhere($champ . ' >= :debut AND ' . $champ . ' < :fin')
            ->setParameter('debut', new \DateTimeImmutable($annee . '-01-01 00:00:00'))
            ->setParameter('fin', new \DateTimeImmutable(($annee + 1) . '-01-01 00:00:00'));
    }
}
