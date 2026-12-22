<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rattache à l'événement « Pirate 2026 » les cartes Event qui n'en ont pas encore : au
 * moment de cette migration, ce sont toutes les cartes de l'event pirate. Les cartes Event
 * créées ensuite reçoivent leur événement depuis le formulaire.
 */
final class Version20261222130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cartes Event sans événement → « Pirate 2026 »';
    }

    public function up(Schema $schema): void
    {
        foreach (['card_anime', 'card_film', 'card_jeu'] as $table) {
            $this->addSql("UPDATE $table SET evenement = 'Pirate 2026' WHERE rarity_id = 6 AND (evenement IS NULL OR evenement = '')");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['card_anime', 'card_film', 'card_jeu'] as $table) {
            $this->addSql("UPDATE $table SET evenement = NULL WHERE evenement = 'Pirate 2026'");
        }
    }
}
