<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Événement des cartes Event (colonne texte sur les trois familles), et rattachement des
 * événements existants d'après les ids de la prod. Un id absent (base locale incomplète)
 * est simplement ignoré.
 */
final class Version20261221130000 extends AbstractMigration
{
    private const EVENEMENTS = [
        'Noël 2024' => [1, 23],
        'Saint-Valentin 2025' => [24, 43],
        'Été 2025' => [668, 699],
        'Halloween 2025' => [831, 855],
    ];

    public function getDescription(): string
    {
        return 'Ajoute l\'événement des cartes Event et rattache Noël 2024, Saint-Valentin 2025, Été 2025, Halloween 2025';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_anime ADD evenement VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE card_film ADD evenement VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE card_jeu ADD evenement VARCHAR(100) DEFAULT NULL');

        foreach (self::EVENEMENTS as $nom => [$debut, $fin]) {
            $this->addSql(
                'UPDATE card_anime SET evenement = :nom WHERE id BETWEEN :debut AND :fin AND rarity_id = 6',
                ['nom' => $nom, 'debut' => $debut, 'fin' => $fin],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_jeu DROP evenement');
        $this->addSql('ALTER TABLE card_film DROP evenement');
        $this->addSql('ALTER TABLE card_anime DROP evenement');
    }
}
