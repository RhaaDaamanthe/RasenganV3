<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Journaux du récap annuel : obtentions de cartes (obtention) et badges gagnés / retirés
 * (mouvement_badge). Ils démarrent vides : l'historique antérieur n'existe pas en base.
 */
final class Version20261222120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal des obtentions de cartes et des mouvements de badges (récap annuel)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE obtention (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, rarete_id INT NOT NULL, famille VARCHAR(10) NOT NULL, carte_id INT NOT NULL, carte_nom VARCHAR(150) NOT NULL, oeuvre_id INT DEFAULT NULL, oeuvre_nom VARCHAR(255) DEFAULT NULL, carte_image VARCHAR(255) DEFAULT NULL, quantite INT NOT NULL, doublons INT NOT NULL, source VARCHAR(10) NOT NULL, obtenue_le DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_obtention_date (obtenue_le), INDEX idx_obtention_user_date (user_id, obtenue_le), INDEX IDX_7A35A2B3A76ED395 (user_id), INDEX IDX_7A35A2B39E795D2F (rarete_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE mouvement_badge (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, badge_id INT DEFAULT NULL, badge_nom VARCHAR(255) NOT NULL, gagne TINYINT(1) NOT NULL, le DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_mouvement_badge_user_date (user_id, le), INDEX IDX_D424D696A76ED395 (user_id), INDEX IDX_D424D696F7A2C2FC (badge_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE obtention ADD CONSTRAINT FK_7A35A2B3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE obtention ADD CONSTRAINT FK_7A35A2B39E795D2F FOREIGN KEY (rarete_id) REFERENCES rarities (id)');
        $this->addSql('ALTER TABLE mouvement_badge ADD CONSTRAINT FK_D424D696A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mouvement_badge ADD CONSTRAINT FK_D424D696F7A2C2FC FOREIGN KEY (badge_id) REFERENCES badge (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mouvement_badge');
        $this->addSql('DROP TABLE obtention');
    }
}
