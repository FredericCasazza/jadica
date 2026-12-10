<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F3.2 : libellé de période unique (décision du responsable du projet), sans tenir compte des majuscules ni des accents
 * (classement de la base, utf8mb4_0900_ai_ci).
 */
final class Version20261210083827 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F3.2 : libellé de période unique';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_93C32DF3A4D60759 ON periode (libelle)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_93C32DF3A4D60759 ON periode');
    }
}
