<?php

namespace App\Entity;

use App\Repository\CardFilmRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CardFilmRepository::class)]
class CardFilm
{
    use CompositionTrait;
    use DateAjoutTrait;
    use EvenementTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private ?string $nom = null;

    #[ORM\ManyToOne(inversedBy: 'cardFilms')]
    private ?Rarities $rarity = null;

    #[ORM\ManyToOne(inversedBy: 'cards')]
    private ?Film $film = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imagePath = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private ?int $quantity = null;

    /**
     * @var Collection<int, UserCardFilm>
     */
    #[ORM\OneToMany(targetEntity: UserCardFilm::class, mappedBy: 'cardFilm')]
    private Collection $userCardFilms;

    /**
     * @var Collection<int, CardFilmRequirement>
     */
    #[ORM\OneToMany(targetEntity: CardFilmRequirement::class, mappedBy: 'mythicCard', orphanRemoval: true)]
    private Collection $requirements;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'wishlistCardFilms')]
    private Collection $wishlistedByUsers;

    public function __construct()
    {
        $this->userCardFilms = new ArrayCollection();
        $this->requirements = new ArrayCollection();
        $this->wishlistedByUsers = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getRarity(): ?Rarities
    {
        return $this->rarity;
    }

    public function setRarity(?Rarities $rarity): static
    {
        $this->rarity = $rarity;

        return $this;
    }

    public function getFilm(): ?Film
    {
        return $this->film;
    }

    public function setFilm(?Film $film): static
    {
        $this->film = $film;

        return $this;
    }

    public function getImagePath(): ?string
    {
        return $this->imagePath;
    }

    public function setImagePath(?string $imagePath): static
    {
        $this->imagePath = $imagePath;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    /**
     * @return Collection<int, UserCardFilm>
     */
    public function getUserCardFilms(): Collection
    {
        return $this->userCardFilms;
    }

    public function addUserCardFilm(UserCardFilm $userCardFilm): static
    {
        if (!$this->userCardFilms->contains($userCardFilm)) {
            $this->userCardFilms->add($userCardFilm);
            $userCardFilm->setCardFilm($this);
        }

        return $this;
    }

    public function removeUserCardFilm(UserCardFilm $userCardFilm): static
    {
        if ($this->userCardFilms->removeElement($userCardFilm)) {
            // set the owning side to null (unless already changed)
            if ($userCardFilm->getCardFilm() === $this) {
                $userCardFilm->setCardFilm(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, CardFilmRequirement>
     */
    public function getRequirements(): Collection
    {
        return $this->requirements;
    }

    public function addRequirement(CardFilmRequirement $requirement): static
    {
        if (!$this->requirements->contains($requirement)) {
            $this->requirements->add($requirement);
            $requirement->setMythicCard($this);
        }

        return $this;
    }

    public function removeRequirement(CardFilmRequirement $requirement): static
    {
        if ($this->requirements->removeElement($requirement)) {
            if ($requirement->getMythicCard() === $this) {
                $requirement->setMythicCard(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getWishlistedByUsers(): Collection
    {
        return $this->wishlistedByUsers;
    }
}