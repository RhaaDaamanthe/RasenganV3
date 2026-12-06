<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date d\'ajout des cartes (page « Nouveautés » du catalogue) ; null pour les cartes existantes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_anime ADD created_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE card_film ADD created_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE card_jeu ADD created_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_jeu DROP created_at');
        $this->addSql('ALTER TABLE card_film DROP created_at');
        $this->addSql('ALTER TABLE card_anime DROP created_at');
    }
}
