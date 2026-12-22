<?php

namespace App\Entity;

use App\Enum\CardType;
use App\Enum\SourceObtention;
use Doctrine\ORM\Mapping as ORM;

/**
 * Journal des obtentions : une ligne chaque fois qu'un joueur reçoit une carte (drop de la
 * roue, attribution manuelle, mythique débloquée, échange). Contrairement aux possessions
 * (UserCard*, une ligne par carte dont la date est écrasée), rien n'y est jamais modifié :
 * c'est la source du récap annuel.
 *
 * La carte et son œuvre sont recopiées (id + nom) plutôt que liées : supprimer ou renommer
 * une carte ne fausse pas l'historique.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_obtention_date', columns: ['obtenue_le'])]
#[ORM\Index(name: 'idx_obtention_user_date', columns: ['user_id', 'obtenue_le'])]
class Obtention
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Valeur de CardType : anime, film ou jeu. */
    #[ORM\Column(length: 10)]
    private string $famille;

    #[ORM\Column]
    private int $carteId;

    #[ORM\Column(length: 150)]
    private string $carteNom;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Rarities $rarete;

    #[ORM\Column(nullable: true)]
    private ?int $oeuvreId;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $oeuvreNom;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $carteImage;

    #[ORM\Column]
    private int $quantite;

    /**
     * Exemplaires de cette obtention que le joueur avait déjà : tous si la carte était
     * possédée avant, sinon tous sauf le premier. Impossible à retrouver après coup.
     */
    #[ORM\Column]
    private int $doublons;

    #[ORM\Column(length: 10, enumType: SourceObtention::class)]
    private SourceObtention $source;

    #[ORM\Column]
    private \DateTimeImmutable $obtenueLe;

    /**
     * @param int $possedeesAvant exemplaires que le joueur avait juste avant (0 si aucun)
     */
    public function __construct(User $user, CardAnime|CardFilm|CardJeu $carte, int $quantite, SourceObtention $source, int $possedeesAvant = 0)
    {
        $type = CardType::fromCard($carte);
        $oeuvre = $type->titleOf($carte);

        $this->user = $user;
        $this->famille = $type->value;
        $this->carteId = $carte->getId();
        $this->carteNom = (string) $carte->getNom();
        $this->rarete = $carte->getRarity();
        $this->oeuvreId = $oeuvre?->getId();
        $this->oeuvreNom = $oeuvre?->getNom();
        $this->carteImage = $carte->getImagePath();
        $this->quantite = $quantite;
        $this->doublons = $possedeesAvant > 0 ? $quantite : $quantite - 1;
        $this->source = $source;
        $this->obtenueLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getFamille(): CardType { return CardType::from($this->famille); }
    public function getCarteId(): int { return $this->carteId; }
    public function getCarteNom(): string { return $this->carteNom; }
    public function getRarete(): Rarities { return $this->rarete; }
    public function getOeuvreId(): ?int { return $this->oeuvreId; }
    public function getOeuvreNom(): ?string { return $this->oeuvreNom; }
    public function getCarteImage(): ?string { return $this->carteImage; }
    public function getQuantite(): int { return $this->quantite; }
    public function getDoublons(): int { return $this->doublons; }
    public function getSource(): SourceObtention { return $this->source; }
    public function getObtenueLe(): \DateTimeImmutable { return $this->obtenueLe; }
}
