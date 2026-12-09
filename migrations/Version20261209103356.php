<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F1.4 : commandes et plats choisis ; établissement de l'utilisateur (RG-6), avancé de F1.5.
 */
final class Version20261209103356 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F1.4 : tables commande et commande_plat_repas, colonne utilisateur.etablissement_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE commande (
                id INT AUTO_INCREMENT NOT NULL,
                statut VARCHAR(10) NOT NULL,
                remarque VARCHAR(140) DEFAULT NULL,
                date_creation DATETIME NOT NULL,
                date_modification DATETIME NOT NULL,
                date_validation DATETIME DEFAULT NULL,
                date_annulation DATETIME DEFAULT NULL,
                utilisateur_id INT NOT NULL,
                repas_id INT NOT NULL,
                etablissement_id INT NOT NULL,
                UNIQUE INDEX commande_utilisateur_repas (utilisateur_id, repas_id),
                INDEX IDX_6EEAA67DFB88E14F (utilisateur_id),
                INDEX IDX_6EEAA67D1D236AAA (repas_id),
                INDEX IDX_6EEAA67DFF631228 (etablissement_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE commande_plat_repas (
                commande_id INT NOT NULL,
                plat_repas_id INT NOT NULL,
                INDEX IDX_A019FB2982EA2E54 (commande_id),
                INDEX IDX_A019FB2923CA4CF1 (plat_repas_id),
                PRIMARY KEY (commande_id, plat_repas_id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                commande
            ADD
                CONSTRAINT FK_6EEAA67DFB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                commande
            ADD
                CONSTRAINT FK_6EEAA67D1D236AAA FOREIGN KEY (repas_id) REFERENCES repas (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                commande
            ADD
                CONSTRAINT FK_6EEAA67DFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                commande_plat_repas
            ADD
                CONSTRAINT FK_A019FB2982EA2E54 FOREIGN KEY (commande_id) REFERENCES commande (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                commande_plat_repas
            ADD
                CONSTRAINT FK_A019FB2923CA4CF1 FOREIGN KEY (plat_repas_id) REFERENCES plat_repas (id) ON DELETE CASCADE
        SQL);
        $this->addSql('ALTER TABLE utilisateur ADD etablissement_id INT DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
                utilisateur
            ADD
                CONSTRAINT FK_1D1C63B3FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)
        SQL);
        $this->addSql('CREATE INDEX IDX_1D1C63B3FF631228 ON utilisateur (etablissement_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67DFB88E14F');
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67D1D236AAA');
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67DFF631228');
        $this->addSql('ALTER TABLE commande_plat_repas DROP FOREIGN KEY FK_A019FB2982EA2E54');
        $this->addSql('ALTER TABLE commande_plat_repas DROP FOREIGN KEY FK_A019FB2923CA4CF1');
        $this->addSql('DROP TABLE commande');
        $this->addSql('DROP TABLE commande_plat_repas');
        $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B3FF631228');
        $this->addSql('DROP INDEX IDX_1D1C63B3FF631228 ON utilisateur');
        $this->addSql('ALTER TABLE utilisateur DROP etablissement_id');
    }
}
