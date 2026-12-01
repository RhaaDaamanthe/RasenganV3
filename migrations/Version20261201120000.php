<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Éditeur de cartes animé et film : numéro de carte et paramètres de composition (image source + cadrage)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_anime ADD numero INT DEFAULT NULL');
        $this->addSql('ALTER TABLE card_anime ADD composition JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE card_film ADD numero INT DEFAULT NULL');
        $this->addSql('ALTER TABLE card_film ADD composition JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_film DROP composition');
        $this->addSql('ALTER TABLE card_film DROP numero');
        $this->addSql('ALTER TABLE card_anime DROP composition');
        $this->addSql('ALTER TABLE card_anime DROP numero');
    }
}
