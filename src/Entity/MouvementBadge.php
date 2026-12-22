<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Journal des badges : un badge gagné ou retiré, avec sa date (le lien joueur–badge n'en a
 * pas). Rempli automatiquement par App\EventListener\JournalBadgesListener, quel que soit
 * le code qui modifie les badges. Sert à l'« avancée des badges » du récap annuel.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_mouvement_badge_user_date', columns: ['user_id', 'le'])]
class MouvementBadge
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Badge supprimé depuis : le lien passe à null, le nom reste. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Badge $badge;

    #[ORM\Column(length: 255)]
    private string $badgeNom;

    /** true : gagné ; false : retiré (palier remplacé par le suivant, retrait admin). */
    #[ORM\Column]
    private bool $gagne;

    #[ORM\Column]
    private \DateTimeImmutable $le;

    public function __construct(User $user, Badge $badge, bool $gagne)
    {
        $this->user = $user;
        $this->badge = $badge;
        $this->badgeNom = (string) $badge->getName();
        $this->gagne = $gagne;
        $this->le = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getBadge(): ?Badge { return $this->badge; }
    public function getBadgeNom(): string { return $this->badgeNom; }
    public function isGagne(): bool { return $this->gagne; }
    public function getLe(): \DateTimeImmutable { return $this->le; }
}
