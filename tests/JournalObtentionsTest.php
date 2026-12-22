<?php

namespace App\Tests;

use App\Entity\Anime;
use App\Entity\Badge;
use App\Entity\CardAnime;
use App\Entity\CardFilm;
use App\Entity\MouvementBadge;
use App\Entity\Obtention;
use App\Entity\Rarities;
use App\Entity\User;
use App\Enum\CardType;
use App\Enum\SourceObtention;
use PHPUnit\Framework\TestCase;

/**
 * Journaux du récap annuel : une obtention fige la carte, son œuvre et sa rareté au moment
 * du drop ; seuls les échanges ne comptent pas comme des drops.
 */
class JournalObtentionsTest extends TestCase
{
    public function testObtentionFigeLaCarteEtSonOeuvre(): void
    {
        $rarete = (new Rarities())->setLibelle('Rares');
        $anime = (new Anime())->setNom('Naruto');
        $this->forcerId($anime, 7);
        $carte = (new CardAnime())->setNom('Kakashi')->setRarity($rarete)->setAnime($anime);
        $this->forcerId($carte, 42);
        $user = new User();

        $obtention = new Obtention($user, $carte, 2, SourceObtention::Roue);

        self::assertSame($user, $obtention->getUser());
        self::assertSame(CardType::Anime, $obtention->getFamille());
        self::assertSame(42, $obtention->getCarteId());
        self::assertSame('Kakashi', $obtention->getCarteNom());
        self::assertSame($rarete, $obtention->getRarete());
        self::assertSame(7, $obtention->getOeuvreId());
        self::assertSame('Naruto', $obtention->getOeuvreNom());
        self::assertSame(2, $obtention->getQuantite());
        self::assertSame(1, $obtention->getDoublons(), 'carte nouvelle : seul le 2e exemplaire est un doublon');
        self::assertSame(SourceObtention::Roue, $obtention->getSource());
        self::assertEqualsWithDelta(time(), $obtention->getObtenueLe()->getTimestamp(), 5);
    }

    public function testObtentionSansOeuvre(): void
    {
        $carte = (new CardFilm())->setNom('Neo')->setRarity(new Rarities());
        $this->forcerId($carte, 3);

        $obtention = new Obtention(new User(), $carte, 1, SourceObtention::Echange);

        self::assertSame(CardType::Film, $obtention->getFamille());
        self::assertNull($obtention->getOeuvreId());
        self::assertNull($obtention->getOeuvreNom());
    }

    public function testCarteDejaPossedeeToutEstDoublon(): void
    {
        $carte = (new CardAnime())->setNom('Itachi')->setRarity(new Rarities());
        $this->forcerId($carte, 5);

        self::assertSame(0, (new Obtention(new User(), $carte, 1, SourceObtention::Roue, 0))->getDoublons());
        self::assertSame(2, (new Obtention(new User(), $carte, 2, SourceObtention::Manuel, 1))->getDoublons());
    }

    public function testSeulsLesEchangesNeSontPasDesDrops(): void
    {
        self::assertTrue(SourceObtention::Roue->estUnDrop());
        self::assertTrue(SourceObtention::Manuel->estUnDrop());
        self::assertTrue(SourceObtention::Mythique->estUnDrop());
        self::assertFalse(SourceObtention::Echange->estUnDrop());
    }

    public function testMouvementBadgeGardeLeNomDuBadge(): void
    {
        $badge = (new Badge())->setName('Collectionneur III');

        $mouvement = new MouvementBadge(new User(), $badge, true);

        self::assertSame($badge, $mouvement->getBadge());
        self::assertSame('Collectionneur III', $mouvement->getBadgeNom());
        self::assertTrue($mouvement->isGagne());
    }

    private function forcerId(object $entite, int $id): void
    {
        (new \ReflectionProperty($entite, 'id'))->setValue($entite, $id);
    }
}
