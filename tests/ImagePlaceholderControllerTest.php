<?php

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Carte de remplacement servie en dev quand une image de public/images/Cartes/ manque.
 */
final class ImagePlaceholderControllerTest extends TestCase
{
    private ?Kernel $kernel = null;

    // Kernel démarré à la main : KernelTestCase exige framework.test, absent en dev / prod.
    private function demarrer(string $env, bool $debug): Kernel
    {
        $this->kernel = new Kernel($env, $debug);
        $this->kernel->boot();

        return $this->kernel;
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
    }

    private function requete(string $url): \Symfony\Component\HttpFoundation\Response
    {
        $kernel = $this->demarrer('dev', true);

        return $kernel->handle(Request::create($url), HttpKernelInterface::MAIN_REQUEST, false);
    }

    public function testImageAbsenteDonneUneCarteDeRemplacement(): void
    {
        $reponse = $this->requete('/images/Cartes/%C3%89piques/999_Perso%20Inexistant.webp');

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('image/svg+xml', $reponse->headers->get('Content-Type'));
        self::assertStringContainsString('Perso Inexistant', $reponse->getContent());
        self::assertStringContainsString('#a855f7', $reponse->getContent()); // couleur épique
    }

    public function testLeNomEstEchappe(): void
    {
        $reponse = $this->requete('/images/Cartes/Rares/1_%3Cscript%3E.webp');

        self::assertStringNotContainsString('<script>', $reponse->getContent());
    }

    public function testLaRouteNExistePasEnProd(): void
    {
        $kernel = $this->demarrer('prod', false);

        self::assertNull($kernel->getContainer()->get('router')->getRouteCollection()->get('app_dev_image_carte'));
    }
}
