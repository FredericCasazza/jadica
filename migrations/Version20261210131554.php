<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F3.4 : intitulé de plat unique dans sa catégorie (décision du responsable du projet), sans tenir compte des
 * majuscules ni des accents (classement de la base, utf8mb4_0900_ai_ci).
 */
final class Version20261210131554 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F3.4 : intitulé de plat unique dans sa catégorie';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX plat_libelle_categorie ON plat (libelle, categorie_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX plat_libelle_categorie ON plat');
    }
}
