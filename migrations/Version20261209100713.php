<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F1.3 : repas et plats proposés.
 */
final class Version20261209100713 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F1.3 : tables repas, repas_etablissement et plat_repas';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE plat_repas (
                id INT AUTO_INCREMENT NOT NULL,
                position INT NOT NULL,
                plat_du_jour TINYINT NOT NULL,
                suggestion_chef TINYINT NOT NULL,
                repas_id INT NOT NULL,
                plat_id INT NOT NULL,
                UNIQUE INDEX plat_repas_unique (repas_id, plat_id),
                INDEX IDX_38DBD7CF1D236AAA (repas_id),
                INDEX IDX_38DBD7CFD73DB560 (plat_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE repas (
                id INT AUTO_INCREMENT NOT NULL,
                date DATE NOT NULL,
                date_limite DATETIME NOT NULL,
                publie TINYINT NOT NULL,
                date_creation DATETIME NOT NULL,
                date_modification DATETIME NOT NULL,
                periode_id INT NOT NULL,
                INDEX repas_date (date),
                INDEX IDX_A8D351B3F384C1CF (periode_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE repas_etablissement (
                repas_id INT NOT NULL,
                etablissement_id INT NOT NULL,
                INDEX IDX_6FE9C56A1D236AAA (repas_id),
                INDEX IDX_6FE9C56AFF631228 (etablissement_id),
                PRIMARY KEY (repas_id, etablissement_id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                plat_repas
            ADD
                CONSTRAINT FK_38DBD7CF1D236AAA FOREIGN KEY (repas_id) REFERENCES repas (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                plat_repas
            ADD
                CONSTRAINT FK_38DBD7CFD73DB560 FOREIGN KEY (plat_id) REFERENCES plat (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                repas
            ADD
                CONSTRAINT FK_A8D351B3F384C1CF FOREIGN KEY (periode_id) REFERENCES periode (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                repas_etablissement
            ADD
                CONSTRAINT FK_6FE9C56A1D236AAA FOREIGN KEY (repas_id) REFERENCES repas (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                repas_etablissement
            ADD
                CONSTRAINT FK_6FE9C56AFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id) ON DELETE CASCADE
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plat_repas DROP FOREIGN KEY FK_38DBD7CF1D236AAA');
        $this->addSql('ALTER TABLE plat_repas DROP FOREIGN KEY FK_38DBD7CFD73DB560');
        $this->addSql('ALTER TABLE repas DROP FOREIGN KEY FK_A8D351B3F384C1CF');
        $this->addSql('ALTER TABLE repas_etablissement DROP FOREIGN KEY FK_6FE9C56A1D236AAA');
        $this->addSql('ALTER TABLE repas_etablissement DROP FOREIGN KEY FK_6FE9C56AFF631228');
        $this->addSql('DROP TABLE plat_repas');
        $this->addSql('DROP TABLE repas');
        $this->addSql('DROP TABLE repas_etablissement');
    }
}
