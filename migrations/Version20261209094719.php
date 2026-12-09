<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F1.2 : allergènes (référentiel fixe des 14 allergènes réglementaires) et plats.
 */
final class Version20261209094719 extends AbstractMigration
{
    /**
     * Les 14 allergènes à déclaration obligatoire, dans l'ordre réglementaire. Recopiés ici (et non lus dans
     * le code de l'application) pour que la migration reste identique quoi qu'il arrive au code ensuite.
     */
    private const array ALLERGENES = [
        'gluten' => 'Gluten',
        'crustaces' => 'Crustacés',
        'oeufs' => 'Œufs',
        'poisson' => 'Poisson',
        'arachides' => 'Arachides',
        'soja' => 'Soja',
        'lait' => 'Lait',
        'fruits_coque' => 'Fruits à coque',
        'celeri' => 'Céleri',
        'moutarde' => 'Moutarde',
        'sesame' => 'Sésame',
        'sulfites' => 'Sulfites',
        'lupin' => 'Lupin',
        'mollusques' => 'Mollusques',
    ];

    public function getDescription(): string
    {
        return 'F1.2 : tables allergene (14 allergènes insérés), plat et plat_allergene';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE allergene (
                id INT AUTO_INCREMENT NOT NULL,
                code VARCHAR(20) NOT NULL,
                libelle VARCHAR(40) NOT NULL,
                UNIQUE INDEX UNIQ_93232AE577153098 (code),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE plat (
                id INT AUTO_INCREMENT NOT NULL,
                libelle VARCHAR(255) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                labels JSON NOT NULL,
                calories INT DEFAULT NULL,
                proteines INT DEFAULT NULL,
                glucides INT DEFAULT NULL,
                lipides INT DEFAULT NULL,
                sel NUMERIC(4, 2) DEFAULT NULL,
                photo VARCHAR(255) DEFAULT NULL,
                forme VARCHAR(20) DEFAULT NULL,
                couleurs JSON DEFAULT NULL,
                actif TINYINT NOT NULL,
                categorie_id INT NOT NULL,
                INDEX IDX_2038A207BCF5E72D (categorie_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE plat_allergene (
                plat_id INT NOT NULL,
                allergene_id INT NOT NULL,
                INDEX IDX_6FA44BBFD73DB560 (plat_id),
                INDEX IDX_6FA44BBF4646AB2 (allergene_id),
                PRIMARY KEY (plat_id, allergene_id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                plat
            ADD
                CONSTRAINT FK_2038A207BCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie_plat (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                plat_allergene
            ADD
                CONSTRAINT FK_6FA44BBFD73DB560 FOREIGN KEY (plat_id) REFERENCES plat (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                plat_allergene
            ADD
                CONSTRAINT FK_6FA44BBF4646AB2 FOREIGN KEY (allergene_id) REFERENCES allergene (id) ON DELETE CASCADE
        SQL);
        foreach (self::ALLERGENES as $code => $libelle) {
            $this->addSql('INSERT INTO allergene (code, libelle) VALUES (:code, :libelle)', ['code' => $code, 'libelle' => $libelle]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE plat DROP FOREIGN KEY FK_2038A207BCF5E72D');
        $this->addSql('ALTER TABLE plat_allergene DROP FOREIGN KEY FK_6FA44BBFD73DB560');
        $this->addSql('ALTER TABLE plat_allergene DROP FOREIGN KEY FK_6FA44BBF4646AB2');
        $this->addSql('DROP TABLE allergene');
        $this->addSql('DROP TABLE plat');
        $this->addSql('DROP TABLE plat_allergene');
    }
}
