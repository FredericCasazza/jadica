<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F6.4 : date de l'e-mail qui annonce la suppression d'un compte inactif (vidée à la connexion suivante).
 */
final class Version20261213105309 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F6.4 : avertissement des comptes inactifs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD date_avertissement_inactivite DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP date_avertissement_inactivite');
    }
}
