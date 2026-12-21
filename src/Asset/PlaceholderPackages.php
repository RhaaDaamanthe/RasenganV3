<?php

namespace App\Asset;

use Symfony\Component\Asset\PackageInterface;
use Symfony\Component\Asset\Packages;

/**
 * Dev uniquement (config/services.yaml, `when@dev`) : décore `assets.packages` pour que
 * `asset('images/Cartes/...')` d'une image absente sur le disque renvoie directement la carte
 * de remplacement en data URI. Sans ça, une page de 100 cartes absentes déclenchait 100
 * requêtes Symfony simultanées, qui faisaient tomber le php-cgi du serveur Symfony CLI.
 */
final class PlaceholderPackages extends Packages
{
    private const PREFIXE = 'images/Cartes/';

    public function __construct(
        private readonly Packages $inner,
        private readonly string $publicDir,
    ) {
        parent::__construct();
    }

    public function getUrl(string $path, ?string $packageName = null): string
    {
        $chemin = ltrim($path, '/');
        if (str_starts_with($chemin, self::PREFIXE) && !str_contains($chemin, '..')
            && !is_file($this->publicDir . '/' . $chemin)) {
            return CartePlaceholder::dataUri(substr($chemin, strlen(self::PREFIXE)));
        }

        return $this->inner->getUrl($path, $packageName);
    }

    public function getVersion(string $path, ?string $packageName = null): string
    {
        return $this->inner->getVersion($path, $packageName);
    }

    public function getPackage(?string $name = null): PackageInterface
    {
        return $this->inner->getPackage($name);
    }

    public function setDefaultPackage(PackageInterface $defaultPackage): void
    {
        $this->inner->setDefaultPackage($defaultPackage);
    }

    public function addPackage(string $name, PackageInterface $package): void
    {
        $this->inner->addPackage($name, $package);
    }
}
