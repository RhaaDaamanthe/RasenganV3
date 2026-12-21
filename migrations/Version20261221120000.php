<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Remet à zéro l'historique des nouveautés : les dates d'ajout posées jusqu'ici (datation par
 * lot depuis l'ancienne page admin) sont effacées, la page « Nouveautés » repart des cartes
 * créées à partir de maintenant.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Efface les dates d'ajout existantes (remise à zéro des nouveautés)";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE card_anime SET created_at = NULL');
        $this->addSql('UPDATE card_film SET created_at = NULL');
        $this->addSql('UPDATE card_jeu SET created_at = NULL');
    }

    public function down(Schema $schema): void
    {
        // Les dates effacées ne sont pas récupérables.
    }
}
