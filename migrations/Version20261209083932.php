<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F1.1 : établissements, périodes et catégories de plats.
 */
final class Version20261209083932 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F1.1 : tables etablissement, periode et categorie_plat';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE categorie_plat (
                id INT AUTO_INCREMENT NOT NULL,
                libelle VARCHAR(35) NOT NULL,
                position INT NOT NULL,
                limite_choix INT NOT NULL,
                obligatoire TINYINT NOT NULL,
                actif TINYINT NOT NULL,
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE etablissement (
                id INT AUTO_INCREMENT NOT NULL,
                libelle VARCHAR(255) NOT NULL,
                actif TINYINT NOT NULL,
                UNIQUE INDEX UNIQ_20FD592CA4D60759 (libelle),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE periode (
                id INT AUTO_INCREMENT NOT NULL,
                libelle VARCHAR(25) NOT NULL,
                heure_debut TIME NOT NULL,
                delai_reservation INT NOT NULL,
                position INT NOT NULL,
                actif TINYINT NOT NULL,
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE categorie_plat');
        $this->addSql('DROP TABLE etablissement');
        $this->addSql('DROP TABLE periode');
    }
}
