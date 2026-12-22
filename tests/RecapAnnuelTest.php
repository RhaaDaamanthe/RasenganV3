<?php

namespace App\Tests;

use App\Service\RecapAnnuel;
use PHPUnit\Framework\TestCase;

class RecapAnnuelTest extends TestCase
{
    private const RARETES = [1 => 'Communes', 2 => 'Rares', 5 => 'Mythiques'];

    private function ligne(string $date, string $source, int $carteId = 1, int $quantite = 1, int $doublons = 0, string $famille = 'anime', int $rarete = 1, ?int $oeuvreId = 10): array
    {
        return [
            'famille' => $famille, 'carteId' => $carteId, 'carteNom' => 'Carte ' . $carteId,
            'carteImage' => null, 'rareteId' => $rarete, 'oeuvreId' => $oeuvreId,
            'oeuvreNom' => $oeuvreId ? 'Œuvre ' . $oeuvreId : null, 'quantite' => $quantite,
            'doublons' => $doublons, 'source' => $source, 'obtenueLe' => $date,
        ];
    }

    public function testLesEchangesNeSontPasDesDrops(): void
    {
        $r = RecapAnnuel::resumer([
            $this->ligne('2027-01-05 10:00:00', 'roue'),
            $this->ligne('2027-01-06 10:00:00', 'echange', 2, 3),
        ], self::RARETES);

        self::assertSame(1, $r['drops']);
        self::assertSame(3, $r['recuesParEchange']);
        self::assertSame(3, $r['parSource']['echange']);
        self::assertSame(1, $r['parFamille']['anime']);
        self::assertCount(2, $r['cartes']);
        self::assertSame('Carte 1', $r['derniere']['carteNom'], 'un échange n\'est pas la dernière carte droppée');
    }

    public function testTotauxEtRecords(): void
    {
        $r = RecapAnnuel::resumer([
            $this->ligne('2027-03-02 09:00:00', 'roue', 1, 1, 0, 'film', 2, 20),
            $this->ligne('2027-01-10 09:00:00', 'manuel', 3, 4, 3),
            $this->ligne('2027-03-02 18:00:00', 'roue', 1, 1, 1, 'film', 2, 20),
            $this->ligne('2027-03-15 18:00:00', 'mythique', 9, 1, 0, 'jeu', 5, null),
        ], self::RARETES);

        self::assertSame(7, $r['drops']);
        self::assertSame(4, $r['doublons']);
        self::assertSame(['anime' => 4, 'film' => 2, 'jeu' => 1], $r['parFamille']);
        self::assertSame([1 => 4, 2 => 2, 5 => 1], $r['parRarete']);
        self::assertSame(1, $r['mythiques']);
        self::assertSame(['mois' => '2027-01', 'total' => 4], $r['moisLePlusActif']);
        self::assertSame(['jour' => '2027-01-10', 'total' => 4], $r['record']);
        self::assertSame('Carte 3', $r['carteLaPlusDroppee']['carteNom']);
        self::assertSame(4, $r['carteLaPlusDroppee']['total']);
        self::assertSame('Œuvre 10', $r['oeuvreLaPlusDroppee']['nom']);
        self::assertSame('Carte 3', $r['premiere']['carteNom']);
        self::assertSame('Carte 9', $r['derniere']['carteNom']);
        self::assertSame('2027-01-10', $r['cartes'][0]['obtenueLe']->format('Y-m-d'), 'liste triée par date');
    }

    public function testAnneeVide(): void
    {
        $r = RecapAnnuel::resumer([], self::RARETES);

        self::assertSame(0, $r['drops']);
        self::assertNull($r['record']);
        self::assertNull($r['premiere']);
        self::assertSame([1 => 0, 2 => 0, 5 => 0], $r['parRarete']);
    }
}
