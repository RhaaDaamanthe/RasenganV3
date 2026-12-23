<?php

namespace App\Service;

use App\Entity\CardAnime;
use App\Entity\CardFilm;
use App\Entity\CardJeu;
use App\Entity\Rarities;
use App\Enum\CardType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Génère l'image des cartes (animé, film, jeu vidéo) à partir d'un cadre (un PNG ou WebP par
 * famille et par rareté, fenêtre transparente), de l'image du perso et des textes (nom, œuvre,
 * numéro).
 *
 * Cadres : `public/images/cadres/<famille>/<rareté>.png|webp`, au format LARGEUR × HAUTEUR
 * (un cadre plus petit, de mêmes proportions, est agrandi). La fenêtre et l'emplacement des
 * textes dépendent de la famille (MISES_EN_PAGE), le reste est commun.
 *
 * La mise en page est décrite par les constantes ci-dessous ; `configurationEditeur()` les
 * transmet telles quelles à l'éditeur JS (`public/js/card_editor.js`), qui dessine son
 * aperçu avec les mêmes valeurs : l'aperçu et l'image générée correspondent.
 */
class CardComposer
{
    /** Taille de la carte générée. */
    public const LARGEUR = 1524;
    public const HAUTEUR = 2102;

    /**
     * Par famille : `fenetre` où apparaît le perso (elle déborde un peu sous le cadre, qui
     * recouvre les bords irréguliers de sa transparence) et emplacements des `textes` :
     * taille (points GD), centre (cx, cy) et largeur max. Un texte trop large est réduit par
     * pas de 2 points jusqu'à tenir.
     *
     * Animé / film : cadres dessinés en 742 × 1024, coordonnées ici à l'échelle LARGEUR × HAUTEUR.
     *
     * Optionnel : `remplissage` remplace la couleur des textes de RARETES pour toute la
     * famille, `couchesHalo` remplace COUCHES_HALO (`[]` = texte sans halo), `parRarete` (id de rareté => texte => valeurs) ajuste un texte pour une rareté.
     */
    public const MISES_EN_PAGE = [
        'jeu' => [
            // Transparence des cadres : de (97, 252) à (1426, 1848).
            'fenetre' => ['x' => 90, 'y' => 245, 'w' => 1345, 'h' => 1610],
            'textes' => [
                'nom' => ['taille' => 72, 'cx' => 750, 'cy' => 108, 'largeurMax' => 900],
                'titre' => ['taille' => 66, 'cx' => 665, 'cy' => 2000, 'largeurMax' => 820],
                'numero' => ['taille' => 64, 'cx' => 1325, 'cy' => 1910, 'largeurMax' => 160],
            ],
        ],
        'anime' => [
            // Transparence des cadres : de (80, 257) à (1440, 1850).
            'fenetre' => ['x' => 76, 'y' => 252, 'w' => 1368, 'h' => 1602],
            'textes' => [
                'nom' => ['taille' => 66, 'cx' => 758, 'cy' => 172, 'largeurMax' => 1150],
                'titre' => ['taille' => 58, 'cx' => 590, 'cy' => 1938, 'largeurMax' => 880],
                'numero' => ['taille' => 60, 'cx' => 1253, 'cy' => 1935, 'largeurMax' => 230],
            ],
            'remplissage' => [0, 0, 0],
            'couchesHalo' => [[4, 0.14, 'halo'], [1, 0.58, 'contour']],
            'parRarete' => [
                // Bandeau plus haut sur le cadre commun (de y 1805 à 2045).
                Rarities::COMMUNE => [
                    'titre' => ['cy' => 1913],
                    'numero' => ['cx' => 1253, 'cy' => 1935],
                ],
                Rarities::RARE => ['numero' => ['cx' => 1257, 'cy' => 1937]],
                Rarities::EPIQUE => ['numero' => ['cx' => 1262, 'cy' => 1940]],
                // Bandeau orange biseauté, de x 100 à 840 et de y 1860 à 2020.
                Rarities::LEGENDAIRE => [
                    'titre' => ['taille' => 54, 'cx' => 465, 'cy' => 1926, 'largeurMax' => 680],
                    'numero' => ['cx' => 1265, 'cy' => 1935],
                ],
                Rarities::MYTHIQUE => ['numero' => ['cx' => 1265, 'cy' => 1940]],
            ],
        ],
        'film' => [
            // Transparence des cadres : de (90, 267) à (1436, 1829).
            'fenetre' => ['x' => 86, 'y' => 262, 'w' => 1354, 'h' => 1572],
            'textes' => [
                'nom' => ['taille' => 66, 'cx' => 764, 'cy' => 172, 'largeurMax' => 1150],
                'titre' => ['taille' => 62, 'cx' => 565, 'cy' => 1952, 'largeurMax' => 940],
                'numero' => ['taille' => 64, 'cx' => 1270, 'cy' => 1954, 'largeurMax' => 245],
            ],
            'parRarete' => [
                // Corrections optiques mesurées sur les médaillons rares, épiques et légendaires.
                Rarities::EPIQUE => ['numero' => ['cx' => 1272]],
                Rarities::LEGENDAIRE => ['numero' => ['cx' => 1269]],
            ],
        ],
    ];

    /**
     * Halo des textes, du plus large au plus net : [rayon en px, opacité 0-1, couleur].
     * Chaque couche est le texte redessiné en cercle autour de sa position.
     */
    private const COUCHES_HALO = [
        [9, 0.09, 'halo'],
        [5, 0.25, 'halo'],
        [2, 0.80, 'contour'],
    ];

    /** Pas angulaire (en degrés) des couches de halo. */
    public const PAS_HALO = 20;

    /** Zoom maximal, relatif au zoom minimal qui remplit la fenêtre. */
    public const ZOOM_MAX = 4.0;

    /** Au-delà de cet agrandissement de l'image source, l'éditeur prévient qu'elle sera floue. */
    public const AGRANDISSEMENT_FLOU = 1.5;

    /** Nom de fichier du cadre (sans extension) et couleurs des textes, par rareté. */
    private const RARETES = [
        Rarities::COMMUNE => ['cadre' => 'commune', 'remplissage' => [245, 247, 240], 'halo' => [19, 52, 16], 'contour' => [56, 150, 43]],
        Rarities::RARE => ['cadre' => 'rare', 'remplissage' => [245, 247, 240], 'halo' => [5, 24, 40], 'contour' => [0, 145, 235]],
        Rarities::EPIQUE => ['cadre' => 'epique', 'remplissage' => [245, 247, 240], 'halo' => [29, 8, 43], 'contour' => [177, 71, 235]],
        Rarities::LEGENDAIRE => ['cadre' => 'legendaire', 'remplissage' => [255, 250, 238], 'halo' => [48, 25, 0], 'contour' => [230, 128, 0]],
        Rarities::MYTHIQUE => ['cadre' => 'mythique', 'remplissage' => [255, 244, 244], 'halo' => [43, 5, 8], 'contour' => [220, 42, 52]],
        Rarities::EVENT => ['cadre' => 'event', 'remplissage' => [255, 244, 252], 'halo' => [40, 8, 30], 'contour' => [220, 45, 165]],
    ];

    /** Contours des cadres anime/film ; la palette jeu vidéo reste indépendante. */
    private const CONTOURS_ANIME_FILM = [
        Rarities::COMMUNE => ['halo' => [19, 52, 16], 'contour' => [56, 150, 43]],
        Rarities::RARE => ['halo' => [5, 24, 40], 'contour' => [0, 145, 235]],
        Rarities::EPIQUE => ['halo' => [29, 8, 43], 'contour' => [177, 71, 235]],
        Rarities::LEGENDAIRE => ['halo' => [48, 25, 0], 'contour' => [230, 128, 0]],
        Rarities::MYTHIQUE => ['halo' => [23, 17, 28], 'contour' => [60, 48, 63]],
        Rarities::EVENT => ['halo' => [15, 10, 18], 'contour' => [15, 10, 18]],
    ];

    /** Police des textes, relative au dossier public. */
    public const POLICE = 'fonts/OPTICopperplate.otf';

    public function __construct(
        #[Autowire('%app.public_dir%')] private readonly string $publicDir,
    ) {
    }

    // ------------------------------------------------------------------ Cadres et raretés

    /** Dossier public des cadres d'une famille (`images/cadres/anime`...). */
    public static function dossierCadres(CardType $type): string
    {
        return 'images/cadres/' . $type->value;
    }

    /** Dossier public des images source envoyées dans l'éditeur (`images/sources_anime`...). */
    public static function dossierSources(CardType $type): string
    {
        return 'images/sources_' . $type->value;
    }

    /** Chemin public du cadre de la rareté, ou null si son image n'a pas encore été déposée. */
    public function cadrePourRarete(CardType $type, ?Rarities $rarete): ?string
    {
        return $rarete?->getId() !== null ? $this->cadrePourId($type, $rarete->getId()) : null;
    }

    /** @return int[] ids des raretés dont le cadre existe (les seules proposées dans l'éditeur) */
    public function raretesDisponibles(CardType $type): array
    {
        return array_values(array_filter(
            array_keys(self::RARETES),
            fn (int $id) => $this->cadrePourId($type, $id) !== null,
        ));
    }

    private function cadrePourId(CardType $type, int $rareteId): ?string
    {
        $nom = self::RARETES[$rareteId]['cadre'] ?? null;
        if ($nom === null) {
            return null;
        }
        foreach (['png', 'webp'] as $extension) {
            $chemin = self::dossierCadres($type) . '/' . $nom . '.' . $extension;
            if (is_file($this->publicDir . '/' . $chemin)) {
                return $chemin;
            }
        }

        return null;
    }

    /** Emplacements des textes de la famille, avec les ajustements de la rareté. */
    public static function textes(CardType $type, int $rareteId): array
    {
        $miseEnPage = self::MISES_EN_PAGE[$type->value];

        return array_replace_recursive($miseEnPage['textes'], $miseEnPage['parRarete'][$rareteId] ?? []);
    }

    /** Couleurs des textes de la rareté, avec la couleur de remplissage propre à la famille. */
    private static function couleurs(CardType $type, int $rareteId): array
    {
        $couleurs = array_replace(self::RARETES[$rareteId], array_intersect_key(self::MISES_EN_PAGE[$type->value], ['remplissage' => true]));
        if ($type !== CardType::Jeu) {
            $couleurs = array_replace($couleurs, self::CONTOURS_ANIME_FILM[$rareteId]);
        }

        return $couleurs;
    }

    private static function couchesHalo(CardType $type): array
    {
        return self::MISES_EN_PAGE[$type->value]['couchesHalo'] ?? self::COUCHES_HALO;
    }

    /** @return array{x: int, y: int, w: int, h: int} */
    public static function fenetre(CardType $type): array
    {
        return self::MISES_EN_PAGE[$type->value]['fenetre'];
    }

    /**
     * Mise en page transmise à l'éditeur JS. Les chemins (cadres, police) sont relatifs au
     * dossier public : le contrôleur les convertit en URL.
     */
    public function configurationEditeur(CardType $type): array
    {
        $raretes = [];
        foreach ($this->raretesDisponibles($type) as $id) {
            $def = self::couleurs($type, $id);
            $raretes[$id] = [
                'cadre' => $this->cadrePourId($type, $id),
                'remplissage' => $def['remplissage'],
                'halo' => $def['halo'],
                'contour' => $def['contour'],
                'textes' => self::textes($type, $id),
            ];
        }

        return [
            'largeur' => self::LARGEUR,
            'hauteur' => self::HAUTEUR,
            'fenetre' => self::fenetre($type),
            'couchesHalo' => self::couchesHalo($type),
            'pasHalo' => self::PAS_HALO,
            'zoomMax' => self::ZOOM_MAX,
            'agrandissementFlou' => self::AGRANDISSEMENT_FLOU,
            'police' => self::POLICE,
            'raretes' => $raretes,
        ];
    }

    // ------------------------------------------------------------------ Cadrage

    /** Plus petite échelle qui remplit entièrement la fenêtre (« cover »). */
    public static function echelleMin(CardType $type, int $largeurSource, int $hauteurSource): float
    {
        $f = self::fenetre($type);

        return max($f['w'] / $largeurSource, $f['h'] / $hauteurSource);
    }

    /** Cadrage par défaut : fenêtre remplie, image centrée horizontalement et calée en haut. */
    public static function cadrageParDefaut(CardType $type, int $largeurSource, int $hauteurSource): Cadrage
    {
        $scale = self::echelleMin($type, $largeurSource, $hauteurSource);
        $f = self::fenetre($type);

        return new Cadrage($f['x'] + ($f['w'] - $largeurSource * $scale) / 2, $f['y'], $scale);
    }

    /**
     * Ramène un cadrage dans les limites : zoom entre le minimum et ZOOM_MAX fois ce minimum,
     * et image positionnée de façon à ne jamais laisser de vide dans la fenêtre.
     */
    public static function borner(CardType $type, Cadrage $cadrage, int $largeurSource, int $hauteurSource): Cadrage
    {
        $min = self::echelleMin($type, $largeurSource, $hauteurSource);
        $scale = min(max($cadrage->scale, $min), $min * self::ZOOM_MAX);
        $f = self::fenetre($type);
        $largeur = $largeurSource * $scale;
        $hauteur = $hauteurSource * $scale;

        $x = min(max($cadrage->x, $f['x'] + $f['w'] - $largeur), $f['x']);
        $y = min(max($cadrage->y, $f['y'] + $f['h'] - $hauteur), $f['y']);

        return new Cadrage($x, $y, $scale);
    }

    // ------------------------------------------------------------------ Composition

    /**
     * Assemble la carte. Le cadrage est borné ici aussi : on ne fait jamais confiance aux
     * valeurs reçues du navigateur.
     *
     * @throws \RuntimeException image source ou cadre illisible
     */
    public function composer(CardType $type, string $sourceAbsolue, Cadrage $cadrage, string $nom, ?string $titre, ?int $numero, Rarities $rarete, bool $titreDeuxLignes = false): \GdImage
    {
        $cadreChemin = $this->cadrePourRarete($type, $rarete)
            ?? throw new \RuntimeException(sprintf('Aucun cadre pour la rareté « %s ».', $rarete->getLibelle()));
        $contenu = @file_get_contents($this->publicDir . '/' . $cadreChemin);
        $cadre = ($contenu !== false ? @imagecreatefromstring($contenu) : false)
            ?: throw new \RuntimeException('Cadre illisible : ' . $cadreChemin);
        if (imagesx($cadre) !== self::LARGEUR || imagesy($cadre) !== self::HAUTEUR) {
            $cadre = self::agrandir($cadre, self::LARGEUR, self::HAUTEUR);
        }
        $perso = $this->chargerImage($sourceAbsolue);

        $sw = imagesx($perso);
        $sh = imagesy($perso);
        $cadrage = self::borner($type, $cadrage, $sw, $sh);

        $carte = imagecreatetruecolor(self::LARGEUR, self::HAUTEUR);
        imagealphablending($carte, false);
        imagefill($carte, 0, 0, imagecolorallocatealpha($carte, 0, 0, 0, 127));
        imagesavealpha($carte, true);
        imagealphablending($carte, true);

        // 1. Perso, limité à la fenêtre : on copie la partie de l'image qui tombe dedans.
        $f = self::fenetre($type);
        imagecopyresampled(
            $carte, $perso,
            $f['x'], $f['y'],
            (int) round(($f['x'] - $cadrage->x) / $cadrage->scale),
            (int) round(($f['y'] - $cadrage->y) / $cadrage->scale),
            $f['w'], $f['h'],
            (int) round($f['w'] / $cadrage->scale),
            (int) round($f['h'] / $cadrage->scale),
        );

        // 2. Cadre par-dessus.
        imagecopy($carte, $cadre, 0, 0, 0, 0, self::LARGEUR, self::HAUTEUR);

        // 3. Textes.
        $couleurs = self::couleurs($type, $rarete->getId());
        $textes = self::textes($type, $rarete->getId());
        $halo = self::couchesHalo($type);
        $this->ecrire($carte, $nom, $textes['nom'], $couleurs, $halo);
        if ($titre !== null && $titre !== '') {
            $lignes = $titreDeuxLignes ? self::couperEnDeux($titre) : [$titre];
            if (count($lignes) === 1) {
                $this->ecrire($carte, $titre, $textes['titre'], $couleurs, $halo);
            } else {
                // Même taille pour les deux lignes : la plus grande où chacune tient.
                $zone = $textes['titre'];
                $police = $this->publicDir . '/' . self::POLICE;
                $largeur = function (string $ligne) use (&$zone, $police): int {
                    $b = imagettfbbox($zone['taille'], 0, $police, $ligne);

                    return $b[2] - $b[0];
                };
                while (max(array_map($largeur, $lignes)) > $zone['largeurMax'] && ($zone['taille'] -= 2) > 10);
                // Lignes espacées d'un em (taille en points à 96 dpi : 1 pt = 4/3 px).
                $demiEcart = $zone['taille'] * 2 / 3;
                $this->ecrire($carte, $lignes[0], ['cy' => $zone['cy'] - $demiEcart] + $zone, $couleurs, $halo);
                $this->ecrire($carte, $lignes[1], ['cy' => $zone['cy'] + $demiEcart] + $zone, $couleurs, $halo);
            }
        }
        if ($numero !== null) {
            $this->ecrire($carte, (string) $numero, $textes['numero'], $couleurs, $halo);
        }

        return $carte;
    }

    /**
     * Coupe un titre en deux lignes à l'espace le plus proche du milieu
     * (« Assassination Classroom » → [« Assassination », « Classroom »]). Sans espace : une ligne.
     *
     * @return string[]
     */
    public static function couperEnDeux(string $titre): array
    {
        $titre = trim($titre);
        $meilleure = null;
        $milieu = mb_strlen($titre) / 2;
        foreach (preg_split('//u', $titre, -1, PREG_SPLIT_NO_EMPTY) as $i => $c) {
            if ($c === ' ' && ($meilleure === null || abs($i - $milieu) < abs($meilleure - $milieu))) {
                $meilleure = $i;
            }
        }

        return $meilleure === null ? [$titre] : [rtrim(mb_substr($titre, 0, $meilleure)), ltrim(mb_substr($titre, $meilleure + 1))];
    }

    /**
     * Redimensionne une image en gardant sa transparence. imagecopyresampled() plutôt
     * qu'imagescale() : avec la libgd système (prod), imagescale(IMG_BICUBIC) décalait le cadre
     * d'une dizaine de pixels vers le bas et laissait un liseré clair au bord de la fenêtre.
     */
    private static function agrandir(\GdImage $image, int $largeur, int $hauteur): \GdImage
    {
        $resultat = imagecreatetruecolor($largeur, $hauteur);
        imagealphablending($resultat, false);
        imagefill($resultat, 0, 0, imagecolorallocatealpha($resultat, 0, 0, 0, 127));
        imagesavealpha($resultat, true);
        imagecopyresampled($resultat, $image, 0, 0, 0, 0, $largeur, $hauteur, imagesx($image), imagesy($image));
        imagealphablending($resultat, true);

        return $resultat;
    }

    /** Texte centré sur (cx, cy), réduit tant qu'il dépasse la largeur max, avec son halo. */
    private function ecrire(\GdImage $carte, string $texte, array $zone, array $couleurs, array $couchesHalo): void
    {
        $police = $this->publicDir . '/' . self::POLICE;
        $taille = $zone['taille'];
        do {
            $b = imagettfbbox($taille, 0, $police, $texte);
            $largeur = $b[2] - $b[0];
        } while ($largeur > $zone['largeurMax'] && ($taille -= 2) > 10);

        $x = (int) round($zone['cx'] - $largeur / 2 - $b[0]);
        [$haut, $bas] = self::encreVerticale($taille, $police, $texte, $b[2]);
        $y = (int) round($zone['cy'] - ($haut + $bas) / 2);

        foreach ($couchesHalo as [$rayon, $opacite, $cle]) {
            [$r, $g, $bl] = $couleurs[$cle];
            $couleur = imagecolorallocatealpha($carte, $r, $g, $bl, (int) round(127 * (1 - $opacite)));
            for ($angle = 0; $angle < 360; $angle += self::PAS_HALO) {
                $dx = (int) round($rayon * cos(deg2rad($angle)));
                $dy = (int) round($rayon * sin(deg2rad($angle)));
                imagettftext($carte, $taille, 0, $x + $dx, $y + $dy, $couleur, $police, $texte);
            }
        }
        [$r, $g, $bl] = $couleurs['remplissage'];
        imagettftext($carte, $taille, 0, $x, $y, imagecolorallocate($carte, $r, $g, $bl), $police, $texte);
    }

    /**
     * Haut et bas réels de l'encre, relatifs à la ligne de base (haut négatif), mesurés en
     * dessinant le texte : imagettfbbox() varie selon la libgd (la libgd système inclut la
     * descente de la police, le texte remontait en prod). Équivalent d'actualBoundingBox en JS.
     *
     * @return array{int, int}
     */
    private static function encreVerticale(int $taille, string $police, string $texte, int $largeur): array
    {
        $px = (int) ceil($taille * 4 / 3);
        $w = max(1, $largeur + 2 * $px);
        $h = 4 * $px;
        $base = 2 * $px;
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        // Couleur négative : sans anticrénelage, chaque pixel touché est noir.
        imagettftext($img, $taille, 0, $px, $base, -imagecolorallocate($img, 0, 0, 0), $police, $texte);

        $haut = $bas = null;
        for ($y = 0; $y < $h; ++$y) {
            for ($x = 0; $x < $w; ++$x) {
                if ((imagecolorat($img, $x, $y) & 0xFF) < 128) {
                    $haut ??= $y;
                    $bas = $y + 1;
                    break;
                }
            }
        }

        return $haut === null ? [0, 0] : [$haut - $base, $bas - $base];
    }

    private function chargerImage(string $chemin): \GdImage
    {
        $contenu = is_file($chemin) ? file_get_contents($chemin) : false;
        $image = $contenu !== false ? @imagecreatefromstring($contenu) : false;
        if (!$image) {
            throw new \RuntimeException('Image du perso illisible : ' . basename($chemin));
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    // ------------------------------------------------------------------ Fichiers

    /**
     * Range l'image du perso téléversée dans le dossier des sources.
     *
     * @return array{chemin: string, largeur: int, hauteur: int} chemin public et dimensions
     *
     * @throws \RuntimeException fichier qui n'est pas une image
     */
    public function enregistrerSource(CardType $type, UploadedFile $fichier): array
    {
        $dimensions = @getimagesize($fichier->getPathname());
        if ($dimensions === false) {
            throw new \RuntimeException('Le fichier envoyé n\'est pas une image lisible.');
        }

        $extension = $fichier->guessExtension() ?: 'png';
        $nom = bin2hex(random_bytes(8)) . '.' . $extension;
        $fichier->move($this->dossier(self::dossierSources($type)), $nom);

        return ['chemin' => self::dossierSources($type) . '/' . $nom, 'largeur' => $dimensions[0], 'hauteur' => $dimensions[1]];
    }

    /** @return array{0: int, 1: int} dimensions d'une image source déjà enregistrée */
    public function dimensionsSource(string $cheminPublic): array
    {
        $dimensions = @getimagesize($this->publicDir . '/' . $cheminPublic);
        if ($dimensions === false) {
            throw new \RuntimeException('Image source introuvable : ' . $cheminPublic);
        }

        return [$dimensions[0], $dimensions[1]];
    }

    /**
     * Génère (ou régénère) l'image d'une carte composée et met à jour son `imagePath`.
     * La carte doit déjà avoir un id (il entre dans le nom du fichier). L'ancienne image
     * générée est supprimée si son chemin change (renommage, changement de rareté).
     */
    public function generer(CardAnime|CardFilm|CardJeu $carte): string
    {
        $type = CardType::fromCard($carte);
        $composition = $carte->getComposition()
            ?? throw new \LogicException('Cette carte n\'a pas de composition.');
        $rarete = $carte->getRarity()
            ?? throw new \RuntimeException('La rareté de la carte est obligatoire.');
        if ($carte->getId() === null) {
            throw new \LogicException('La carte doit être enregistrée avant de générer son image.');
        }

        $image = $this->composer(
            $type,
            $this->publicDir . '/' . $composition['source'],
            new Cadrage($composition['x'], $composition['y'], $composition['scale']),
            (string) $carte->getNom(),
            $type->titleOf($carte)?->getNom(),
            $carte->getNumero(),
            $rarete,
            $composition['titreDeuxLignes'] ?? false,
        );

        $dossier = $type->imageFolder((string) $rarete->getLibelle());
        $chemin = $dossier . '/' . self::nomFichier((string) $carte->getNom(), $carte->getId());
        $destination = $this->dossier($dossier) . '/' . basename($chemin);

        if (!imagewebp($image, $destination, 90)) {
            throw new \RuntimeException('Impossible d\'écrire l\'image de la carte.');
        }

        $ancien = $carte->getImagePath();
        if ($ancien !== null && $ancien !== $chemin) {
            $this->supprimer($ancien);
        }
        $carte->setImagePath($chemin);

        return $chemin;
    }

    /**
     * Régénère les cartes composées d'une liste (les autres sont ignorées), par exemple
     * après le renommage de leur œuvre, dont le nom est imprimé sur la carte. Le flush
     * reste à la charge de l'appelant.
     *
     * @param iterable<CardAnime|CardFilm|CardJeu> $cartes
     *
     * @return int nombre d'échecs
     */
    public function regenererComposees(iterable $cartes): int
    {
        $echecs = 0;
        foreach ($cartes as $carte) {
            if (!$carte->isComposee()) {
                continue;
            }
            try {
                $this->generer($carte);
            } catch (\Throwable) {
                ++$echecs;
            }
        }

        return $echecs;
    }

    /** Supprime un fichier du dossier public (s'il existe). */
    public function supprimer(?string $cheminPublic): void
    {
        if ($cheminPublic === null || $cheminPublic === '' || str_contains($cheminPublic, '..')) {
            return;
        }
        $absolu = $this->publicDir . '/' . $cheminPublic;
        if (is_file($absolu)) {
            unlink($absolu);
        }
    }

    /** « Sophie Durand » + 12 → « Sophie_Durand_12.webp » (sans accents ni caractères spéciaux). */
    public static function nomFichier(string $nom, int $id): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT', $nom);
        $propre = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $ascii !== false ? $ascii : $nom), '_');

        return ($propre !== '' ? $propre : 'carte') . '_' . $id . '.webp';
    }

    private function dossier(string $cheminPublic): string
    {
        $absolu = $this->publicDir . '/' . $cheminPublic;
        if (!is_dir($absolu) && !mkdir($absolu, 0777, true) && !is_dir($absolu)) {
            throw new \RuntimeException(sprintf('Impossible de créer le dossier « %s ».', $cheminPublic));
        }

        return $absolu;
    }
}
