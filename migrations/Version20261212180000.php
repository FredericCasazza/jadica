<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F6.1 (décision du responsable du projet) : plus de paramètres modifiables. La session expire après 30 minutes
 * d'inactivité (ExpirationSessionSubscriber) et la durée de conservation des commandes sera fixée dans la configuration (F6.2).
 */
final class Version20261212180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F6.1 : suppression de la table parametre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE parametre');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE parametre (
                id INT AUTO_INCREMENT NOT NULL,
                duree_inactivite_session INT NOT NULL,
                duree_conservation_commandes INT NOT NULL,
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql('INSERT INTO parametre (duree_inactivite_session, duree_conservation_commandes) VALUES (0, 0)');
    }
}
