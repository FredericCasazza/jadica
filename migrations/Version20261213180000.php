<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Plus de forme ni de couleurs d'illustration : un plat sans photo est illustré par l'assiette 2CA, la même pour tous.
 * Le retour arrière recrée les colonnes vides (les formes et couleurs supprimées ne reviennent pas).
 */
final class Version20261213180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plats : suppression de la forme et des couleurs d\'illustration';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plat DROP forme, DROP couleurs');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plat ADD forme VARCHAR(20) DEFAULT NULL, ADD couleurs JSON DEFAULT NULL');
    }
}
