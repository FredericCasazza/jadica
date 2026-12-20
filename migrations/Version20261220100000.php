<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F3.9 : plats par défaut d'une catégorie, proposés d'office dans chaque nouveau repas. Aucun plat existant ne l'est.
 */
final class Version20261220100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plats : plat par défaut de sa catégorie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plat ADD par_defaut TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plat DROP par_defaut');
    }
}
