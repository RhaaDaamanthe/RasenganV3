<?php

namespace App\Entity;

use App\Repository\RaritiesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RaritiesRepository::class)]
class Rarities
{
    /**
     * Ids des raretés en base. Ils sont figés par les données (roue, statistiques,
     * templates) : ne jamais renuméroter la table.
     */
    public const COMMUNE = 1;
    public const RARE = 2;
    public const EPIQUE = 3;
    public const LEGENDAIRE = 4;
    public const MYTHIQUE = 5;
    public const EVENT = 6;

    /** Points rapportés par une carte, selon le libellé de sa rareté. */
    private const POINTS_PAR_LIBELLE = [
        'Communes' => 1,
        'Rares' => 2,
        'Épiques' => 3,
        'Legendaires' => 4,
        'Mythiques' => 5,
        'Events' => 6,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    private ?string $libelle = null;

    #[ORM\Column]
    private ?int $quantiteParDefaut = 1;

    /**
     * @var Collection<int, CardAnime>
     */
    #[ORM\OneToMany(targetEntity: CardAnime::class, mappedBy: 'rarity')]
    private Collection $cards;

    /**
     * @var Collection<int, CardFilm>
     */
    #[ORM\OneToMany(targetEntity: CardFilm::class, mappedBy: 'rarity')]
    private Collection $cardFilms;

    /**
     * @var Collection<int, CardJeu>
     */
    #[ORM\OneToMany(targetEntity: CardJeu::class, mappedBy: 'rarity')]
    private Collection $cardJeus;

    public function __construct()
    {
        $this->cards = new ArrayCollection();
        $this->cardFilms = new ArrayCollection();
        $this->cardJeus = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function isMythique(): bool
    {
        return $this->id === self::MYTHIQUE;
    }

    public function isEvent(): bool
    {
        return $this->id === self::EVENT;
    }

    /**
     * Légendaire, Mythique ou Event : les cartes dont on affiche le propriétaire dans le catalogue.
     */
    public function isAuMoinsLegendaire(): bool
    {
        return in_array($this->id, [self::LEGENDAIRE, self::MYTHIQUE, self::EVENT], true);
    }

    public function getPoints(): int
    {
        return self::POINTS_PAR_LIBELLE[$this->libelle] ?? 0;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getQuantiteParDefaut(): ?int
    {
        return $this->quantiteParDefaut;
    }

    public function setQuantiteParDefaut(int $quantiteParDefaut): static
    {
        $this->quantiteParDefaut = $quantiteParDefaut;

        return $this;
    }

    /**
     * @return Collection<int, CardAnime>
     */
    public function getCards(): Collection
    {
        return $this->cards;
    }

    public function addCard(CardAnime $card): static
    {
        if (!$this->cards->contains($card)) {
            $this->cards->add($card);
            $card->setRarity($this);
        }

        return $this;
    }

    public function removeCard(CardAnime $card): static
    {
        if ($this->cards->removeElement($card)) {
            // set the owning side to null (unless already changed)
            if ($card->getRarity() === $this) {
                $card->setRarity(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, CardFilm>
     */
    public function getCardFilms(): Collection
    {
        return $this->cardFilms;
    }

    public function addCardFilm(CardFilm $cardFilm): static
    {
        if (!$this->cardFilms->contains($cardFilm)) {
            $this->cardFilms->add($cardFilm);
            $cardFilm->setRarity($this);
        }

        return $this;
    }

    public function removeCardFilm(CardFilm $cardFilm): static
    {
        if ($this->cardFilms->removeElement($cardFilm)) {
            // set the owning side to null (unless already changed)
            if ($cardFilm->getRarity() === $this) {
                $cardFilm->setRarity(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, CardJeu>
     */
    public function getCardJeus(): Collection
    {
        return $this->cardJeus;
    }

    public function addCardJeu(CardJeu $cardJeu): static
    {
        if (!$this->cardJeus->contains($cardJeu)) {
            $this->cardJeus->add($cardJeu);
            $cardJeu->setRarity($this);
        }

        return $this;
    }

    public function removeCardJeu(CardJeu $cardJeu): static
    {
        if ($this->cardJeus->removeElement($cardJeu)) {
            // set the owning side to null (unless already changed)
            if ($cardJeu->getRarity() === $this) {
                $cardJeu->setRarity(null);
            }
        }

        return $this;
    }
}