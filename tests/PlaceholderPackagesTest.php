<?php

namespace App\Tests;

use App\Asset\PlaceholderPackages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Package;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;

/**
 * En dev, asset() d'une image de carte absente renvoie la carte de remplacement intégrée.
 */
final class PlaceholderPackagesTest extends TestCase
{
    private string $publicDir;
    private PlaceholderPackages $packages;

    protected function setUp(): void
    {
        $this->publicDir = sys_get_temp_dir() . '/placeholder_' . uniqid();
        mkdir($this->publicDir . '/images/Cartes/Rares', 0777, true);
        file_put_contents($this->publicDir . '/images/Cartes/Rares/1_Present.webp', 'x');

        $this->packages = new PlaceholderPackages(new Packages(new Package(new EmptyVersionStrategy())), $this->publicDir);
    }

    protected function tearDown(): void
    {
        unlink($this->publicDir . '/images/Cartes/Rares/1_Present.webp');
        rmdir($this->publicDir . '/images/Cartes/Rares');
        rmdir($this->publicDir . '/images/Cartes');
        rmdir($this->publicDir . '/images');
        rmdir($this->publicDir);
    }

    public function testImagePresenteGardeSonUrl(): void
    {
        self::assertSame('images/Cartes/Rares/1_Present.webp', $this->packages->getUrl('images/Cartes/Rares/1_Present.webp'));
    }

    public function testImageAbsenteDevientUneCarteIntegree(): void
    {
        $url = $this->packages->getUrl('images/Cartes/Épiques/999_Perso Absent.webp');

        self::assertStringStartsWith('data:image/svg+xml;base64,', $url);
        $svg = base64_decode(substr($url, strlen('data:image/svg+xml;base64,')));
        self::assertStringContainsString('Perso Absent', $svg);
        self::assertStringContainsString('#a855f7', $svg); // couleur épique
    }

    public function testLesAutresImagesNeSontPasTouchees(): void
    {
        self::assertSame('images/absente.png', $this->packages->getUrl('images/absente.png'));
    }
}
