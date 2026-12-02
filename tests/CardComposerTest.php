<?php

namespace App\Tests;

use App\Entity\Rarities;
use App\Enum\CardType;
use App\Service\Cadrage;
use App\Service\CardComposer;
use PHPUnit\Framework\TestCase;

/**
 * Éditeur de cartes : bornes du cadrage et assemblage réel avec le cadre et la
 * police installés dans public/ (GD requis).
 */
class CardComposerTest extends TestCase
{
    private const F = CardComposer::MISES_EN_PAGE['jeu']['fenetre'];

    private CardComposer $composer;
    private ?string $source = null;

    protected function setUp(): void
    {
        $this->composer = new CardComposer(dirname(__DIR__) . '/public');
    }

    protected function tearDown(): void
    {
        if ($this->source !== null && is_file($this->source)) {
            unlink($this->source);
        }
    }

    public function testCadrageParDefautRemplitLaFenetreEtCaleEnHaut(): void
    {
        // Image très large : c'est la hauteur qui impose l'échelle, l'image est centrée.
        $c = CardComposer::cadrageParDefaut(CardType::Jeu, 4000, 1610);

        self::assertEqualsWithDelta(1.0, $c->scale, 1e-9);
        self::assertSame((float) self::F['y'], (float) $c->y);
        self::assertEqualsWithDelta(self::F['x'] + (self::F['w'] - 4000) / 2, $c->x, 1e-9);
    }

    public function testBornerImposeLeZoomMinimumEtMaximum(): void
    {
        $min = CardComposer::echelleMin(CardType::Jeu, 1345, 1610);
        self::assertEqualsWithDelta(1.0, $min, 1e-9);

        self::assertEqualsWithDelta(1.0, CardComposer::borner(CardType::Jeu, new Cadrage(0, 0, 0.2), 1345, 1610)->scale, 1e-9);
        self::assertEqualsWithDelta(
            CardComposer::ZOOM_MAX,
            CardComposer::borner(CardType::Jeu, new Cadrage(0, 0, 50), 1345, 1610)->scale,
            1e-9,
        );
    }

    public function testBornerNeLaissePasDeVideDansLaFenetre(): void
    {
        // Image deux fois plus grande que la fenêtre, poussée trop loin dans les deux sens.
        $trop = CardComposer::borner(CardType::Jeu, new Cadrage(5000, 5000, 2), 1345, 1610);
        self::assertSame((float) self::F['x'], $trop->x);
        self::assertSame((float) self::F['y'], $trop->y);

        $pasAssez = CardComposer::borner(CardType::Jeu, new Cadrage(-9000, -9000, 2), 1345, 1610);
        self::assertSame((float) (self::F['x'] + self::F['w'] - 2690), $pasAssez->x);
        self::assertSame((float) (self::F['y'] + self::F['h'] - 3220), $pasAssez->y);
    }

    public function testCadrageDepuisSaisieRefuseLesValeursNonNumeriques(): void
    {
        self::assertNull(Cadrage::depuisSaisie('12', '', '1.5'));
        self::assertNull(Cadrage::depuisSaisie('abc', '1', '1'));

        $c = Cadrage::depuisSaisie('12.5', '-3', '1.25');
        self::assertSame([12.5, -3.0, 1.25], [$c->x, $c->y, $c->scale]);
    }

    public function testNomFichierSansAccentsNiCaracteresSpeciaux(): void
    {
        self::assertSame('Sophie_12.webp', CardComposer::nomFichier('Sophie', 12));
        self::assertSame('Gustave_l_Ecrivain_3.webp', CardComposer::nomFichier("Gustave l'Écrivain", 3));
        self::assertSame('carte_7.webp', CardComposer::nomFichier('???', 7));
    }

    public function testSeulesLesRaretesAvecCadreSontDisponibles(): void
    {
        self::assertContains(Rarities::COMMUNE, $this->composer->raretesDisponibles(CardType::Jeu));
        self::assertNull($this->composer->cadrePourRarete(CardType::Jeu, $this->rarete(999, 'Inconnue')));
    }

    public function testChaqueFamilleASesPropresDossiers(): void
    {
        self::assertSame('images/cadres/anime', CardComposer::dossierCadres(CardType::Anime));
        self::assertSame('images/sources_film', CardComposer::dossierSources(CardType::Film));
        self::assertSame('images/Cartes/Communes', CardType::Anime->imageFolder('Communes'));
        self::assertSame('images/Cartes/Films_Rares', CardType::Film->imageFolder('Rares'));
        self::assertSame('images/Cartes/Jeux_Epiques', CardType::Jeu->imageFolder('Epiques'));
    }

    public function testToutesLesRaretesUtilisentLeStyleDeTexteAdapte(): void
    {
        $configuration = $this->composer->configurationEditeur(CardType::Jeu);
        $attendues = [
            Rarities::COMMUNE => [[245, 247, 240], [19, 52, 16], [56, 150, 43]],
            Rarities::RARE => [[245, 247, 240], [5, 24, 40], [0, 145, 235]],
            Rarities::EPIQUE => [[245, 247, 240], [29, 8, 43], [177, 71, 235]],
            Rarities::LEGENDAIRE => [[255, 250, 238], [48, 25, 0], [230, 128, 0]],
            Rarities::MYTHIQUE => [[255, 244, 244], [43, 5, 8], [220, 42, 52]],
            Rarities::EVENT => [[255, 244, 252], [40, 8, 30], [220, 45, 165]],
        ];

        foreach ($attendues as $id => [$remplissage, $halo, $contour]) {
            if (!isset($configuration['raretes'][$id])) {
                continue;
            }

            self::assertSame($remplissage, $configuration['raretes'][$id]['remplissage']);
            self::assertSame($halo, $configuration['raretes'][$id]['halo']);
            self::assertSame($contour, $configuration['raretes'][$id]['contour']);
        }
    }

    public function testMiseEnPageFilmAgranditEtRepositionneLesTextes(): void
    {
        $textes = CardComposer::textes(CardType::Film, Rarities::COMMUNE);

        self::assertSame(172, $textes['nom']['cy']);
        self::assertSame(62, $textes['titre']['taille']);
        self::assertSame(940, $textes['titre']['largeurMax']);
        self::assertSame(64, $textes['numero']['taille']);
        self::assertSame(1270, $textes['numero']['cx']);
        self::assertSame(1954, $textes['numero']['cy']);
        self::assertSame(245, $textes['numero']['largeurMax']);

        self::assertSame(1270, CardComposer::textes(CardType::Film, Rarities::RARE)['numero']['cx']);
        self::assertSame(1272, CardComposer::textes(CardType::Film, Rarities::EPIQUE)['numero']['cx']);
        self::assertSame(1269, CardComposer::textes(CardType::Film, Rarities::LEGENDAIRE)['numero']['cx']);
    }

    public function testContoursColoresSontUtilisesPourAnimeEtFilm(): void
    {
        $contours = [
            Rarities::COMMUNE => [56, 150, 43],
            Rarities::RARE => [0, 145, 235],
            Rarities::EPIQUE => [177, 71, 235],
            Rarities::LEGENDAIRE => [230, 128, 0],
            Rarities::MYTHIQUE => [60, 48, 63],
            Rarities::EVENT => [15, 10, 18],
        ];

        foreach ([CardType::Anime, CardType::Film] as $type) {
            $configuration = $this->composer->configurationEditeur($type);
            self::assertNotEmpty($configuration['couchesHalo']);

            foreach ($contours as $id => $couleur) {
                if (!isset($configuration['raretes'][$id])) {
                    continue;
                }

                self::assertSame($couleur, $configuration['raretes'][$id]['contour']);
            }
        }
    }

    public function testNumerosAnimeSontCentresSelonLeCadreEtLeContourResteFin(): void
    {
        $positions = [
            Rarities::COMMUNE => [1253, 1935],
            Rarities::RARE => [1257, 1937],
            Rarities::EPIQUE => [1262, 1940],
            Rarities::LEGENDAIRE => [1265, 1935],
            Rarities::MYTHIQUE => [1265, 1940],
        ];

        foreach ($positions as $id => [$cx, $cy]) {
            $numero = CardComposer::textes(CardType::Anime, $id)['numero'];
            self::assertSame($cx, $numero['cx']);
            self::assertSame($cy, $numero['cy']);
        }

        $configurationAnime = $this->composer->configurationEditeur(CardType::Anime);
        $configurationFilm = $this->composer->configurationEditeur(CardType::Film);

        self::assertSame([[4, 0.14, 'halo'], [1, 0.58, 'contour']], $configurationAnime['couchesHalo']);
        self::assertCount(3, $configurationFilm['couchesHalo']);
    }

    public function testTitreAnimeLegendaireEstRemontePourUneOuDeuxLignes(): void
    {
        $titre = CardComposer::textes(CardType::Anime, Rarities::LEGENDAIRE)['titre'];

        self::assertSame(1926, $titre['cy']);
        self::assertSame(54, $titre['taille']);
        self::assertSame(680, $titre['largeurMax']);
    }

    /** @return iterable<array{CardType}> */
    public static function familles(): iterable
    {
        foreach (CardType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('familles')]
    public function testComposerPlaceLePersoSousLeCadre(CardType $type): void
    {
        // Image source unie, rouge : la fenêtre doit être rouge, le haut du cadre non.
        $source = imagecreatetruecolor(700, 800);
        imagefill($source, 0, 0, imagecolorallocate($source, 220, 20, 20));
        $this->source = tempnam(sys_get_temp_dir(), 'perso') . '.png';
        imagepng($source, $this->source);

        $carte = $this->composer->composer(
            $type,
            $this->source,
            CardComposer::cadrageParDefaut($type, 700, 800),
            'Sophie',
            'Clair Obscur',
            12,
            $this->rarete(Rarities::COMMUNE, 'Communes'),
        );

        self::assertSame(CardComposer::LARGEUR, imagesx($carte));
        self::assertSame(CardComposer::HAUTEUR, imagesy($carte));

        $centre = imagecolorsforindex($carte, imagecolorat($carte, 760, 1000));
        self::assertSame([220, 20, 20], [$centre['red'], $centre['green'], $centre['blue']]);

        // Bord gauche du cadre, hors fenêtre : le perso ne doit pas y déborder.
        $bord = imagecolorsforindex($carte, imagecolorat($carte, 30, 1000));
        self::assertNotSame([220, 20, 20], [$bord['red'], $bord['green'], $bord['blue']]);
    }

    public function testComposerRefuseUneRareteSansCadre(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->composer->composer(CardType::Jeu, __FILE__, new Cadrage(0, 0, 1), 'X', null, null, $this->rarete(999, 'Inconnue'));
    }

    public function testCouperEnDeuxCoupeAuMilieu(): void
    {
        self::assertSame(['Assassination', 'Classroom'], CardComposer::couperEnDeux('Assassination Classroom'));
        self::assertSame(['L\'Attaque', 'des Titans'], CardComposer::couperEnDeux('L\'Attaque des Titans'));
        self::assertSame(['Naruto'], CardComposer::couperEnDeux('Naruto'));
    }

    public function testComposerSurDeuxLignes(): void
    {
        $this->source = tempnam(sys_get_temp_dir(), 'perso') . '.png';
        imagepng(imagecreatetruecolor(10, 10), $this->source);

        $carte = $this->composer->composer(CardType::Anime, $this->source, new Cadrage(0, 0, 1), 'X', 'Assassination Classroom', 1, $this->rarete(Rarities::COMMUNE, 'Communes'), true);

        self::assertSame(CardComposer::LARGEUR, imagesx($carte));
    }

    private function rarete(int $id, string $libelle): Rarities
    {
        $rarete = (new Rarities())->setLibelle($libelle);
        (new \ReflectionProperty(Rarities::class, 'id'))->setValue($rarete, $id);

        return $rarete;
    }
}
