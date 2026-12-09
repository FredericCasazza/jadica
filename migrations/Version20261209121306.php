<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F1.5 : utilisateur complet, demandes client, invitations, notifications, paramètres.
 */
final class Version20261209121306 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F1.5 : tables demande_client, invitation, notification, parametre (avec sa ligne), utilisateur_allergene ; colonnes de utilisateur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE demande_client (
                id INT AUTO_INCREMENT NOT NULL,
                statut VARCHAR(10) NOT NULL,
                motif_refus LONGTEXT DEFAULT NULL,
                date_creation DATETIME NOT NULL,
                date_traitement DATETIME DEFAULT NULL,
                utilisateur_id INT NOT NULL,
                etablissement_id INT NOT NULL,
                traitee_par_id INT DEFAULT NULL,
                INDEX demande_client_statut (statut),
                INDEX IDX_850042BAFB88E14F (utilisateur_id),
                INDEX IDX_850042BAFF631228 (etablissement_id),
                INDEX IDX_850042BA3338F50D (traitee_par_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE invitation (
                id INT AUTO_INCREMENT NOT NULL,
                email VARCHAR(180) NOT NULL,
                prenom VARCHAR(60) NOT NULL,
                nom VARCHAR(60) NOT NULL,
                role VARCHAR(20) NOT NULL,
                jeton VARCHAR(64) NOT NULL,
                date_expiration DATETIME NOT NULL,
                date_utilisation DATETIME DEFAULT NULL,
                date_creation DATETIME NOT NULL,
                etablissement_id INT DEFAULT NULL,
                cree_par_id INT DEFAULT NULL,
                UNIQUE INDEX UNIQ_F11D61A22CF647B (jeton),
                INDEX IDX_F11D61A2FF631228 (etablissement_id),
                INDEX IDX_F11D61A2FC29C013 (cree_par_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE notification (
                id INT AUTO_INCREMENT NOT NULL,
                type VARCHAR(25) NOT NULL,
                message VARCHAR(255) NOT NULL,
                lien VARCHAR(255) DEFAULT NULL,
                date_creation DATETIME NOT NULL,
                lue TINYINT NOT NULL,
                destinataire_id INT NOT NULL,
                INDEX notification_destinataire_lue (destinataire_id, lue),
                INDEX IDX_BF5476CAA4F84F6E (destinataire_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE parametre (
                id INT AUTO_INCREMENT NOT NULL,
                duree_inactivite_session INT NOT NULL,
                duree_conservation_commandes INT NOT NULL,
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE utilisateur_allergene (
                utilisateur_id INT NOT NULL,
                allergene_id INT NOT NULL,
                INDEX IDX_F38DDFC9FB88E14F (utilisateur_id),
                INDEX IDX_F38DDFC94646AB2 (allergene_id),
                PRIMARY KEY (utilisateur_id, allergene_id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                demande_client
            ADD
                CONSTRAINT FK_850042BAFB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                demande_client
            ADD
                CONSTRAINT FK_850042BAFF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                demande_client
            ADD
                CONSTRAINT FK_850042BA3338F50D FOREIGN KEY (traitee_par_id) REFERENCES utilisateur (id) ON DELETE
            SET
                NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                invitation
            ADD
                CONSTRAINT FK_F11D61A2FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                invitation
            ADD
                CONSTRAINT FK_F11D61A2FC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id) ON DELETE
            SET
                NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                notification
            ADD
                CONSTRAINT FK_BF5476CAA4F84F6E FOREIGN KEY (destinataire_id) REFERENCES utilisateur (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                utilisateur_allergene
            ADD
                CONSTRAINT FK_F38DDFC9FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                utilisateur_allergene
            ADD
                CONSTRAINT FK_F38DDFC94646AB2 FOREIGN KEY (allergene_id) REFERENCES allergene (id) ON DELETE CASCADE
        SQL);
        // Les comptes existants : actifs, sans régime, tous les types de notification, créés à la date de la migration.
        $this->addSql(<<<'SQL'
            ALTER TABLE
                utilisateur
            ADD
                actif TINYINT DEFAULT 1 NOT NULL,
            ADD
                regime VARCHAR(15) DEFAULT 'aucun' NOT NULL,
            ADD
                notifications_activees JSON DEFAULT NULL,
            ADD
                jeton_reinitialisation VARCHAR(64) DEFAULT NULL,
            ADD
                date_expiration_jeton DATETIME DEFAULT NULL,
            ADD
                date_creation DATETIME DEFAULT NULL,
            ADD
                derniere_connexion DATETIME DEFAULT NULL
        SQL);
        $this->addSql(
            <<<'SQL'
                UPDATE
                    utilisateur
                SET
                    notifications_activees = JSON_ARRAY('nouvelle_inscription', 'nouvelle_demande', 'commande_validee', 'commande_annulee'),
                    date_creation = :maintenant
            SQL,
            ['maintenant' => new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i:s')],
        );
        $this->addSql(<<<'SQL'
            ALTER TABLE
                utilisateur
            MODIFY
                actif TINYINT NOT NULL,
            MODIFY
                regime VARCHAR(15) NOT NULL,
            MODIFY
                notifications_activees JSON NOT NULL,
            MODIFY
                date_creation DATETIME NOT NULL
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1D1C63B3711FCE5D ON utilisateur (jeton_reinitialisation)');

        // La ligne unique des paramètres, avec les valeurs par défaut (§6).
        $this->addSql('INSERT INTO parametre (duree_inactivite_session, duree_conservation_commandes) VALUES (0, 0)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande_client DROP FOREIGN KEY FK_850042BAFB88E14F');
        $this->addSql('ALTER TABLE demande_client DROP FOREIGN KEY FK_850042BAFF631228');
        $this->addSql('ALTER TABLE demande_client DROP FOREIGN KEY FK_850042BA3338F50D');
        $this->addSql('ALTER TABLE invitation DROP FOREIGN KEY FK_F11D61A2FF631228');
        $this->addSql('ALTER TABLE invitation DROP FOREIGN KEY FK_F11D61A2FC29C013');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA4F84F6E');
        $this->addSql('ALTER TABLE utilisateur_allergene DROP FOREIGN KEY FK_F38DDFC9FB88E14F');
        $this->addSql('ALTER TABLE utilisateur_allergene DROP FOREIGN KEY FK_F38DDFC94646AB2');
        $this->addSql('DROP TABLE demande_client');
        $this->addSql('DROP TABLE invitation');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE parametre');
        $this->addSql('DROP TABLE utilisateur_allergene');
        $this->addSql('DROP INDEX UNIQ_1D1C63B3711FCE5D ON utilisateur');
        $this->addSql(<<<'SQL'
            ALTER TABLE
                utilisateur
            DROP
                actif,
            DROP
                regime,
            DROP
                notifications_activees,
            DROP
                jeton_reinitialisation,
            DROP
                date_expiration_jeton,
            DROP
                date_creation,
            DROP
                derniere_connexion
        SQL);
    }
}
