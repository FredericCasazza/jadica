<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Service\Import\ImportAncienneApplication;
use App\Service\Import\RapportImport;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use App\Tests\Outillage\AncienneBase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Import des données de l'ancienne application (F6.5), le 13 décembre 2026 à 10 h, sur un jeu de données qui couvre
 * chaque règle de reprise et chaque raison d'ignorer une ligne.
 */
final class ImportAncienneApplicationTest extends KernelTestCase
{
    use AncienneBase;
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string MAINTENANT = '2026-12-13 10:00:00';

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable(self::MAINTENANT));
        self::preparerAncienneBase();
        $this->ancienJeuDeDonnees();
    }

    public function testChaqueLigneLueEstImporteeOuIgnoreeAvecSaRaison(): void
    {
        $rapport = $this->importer();

        $attendus = [
            'establishment' => [2, 1, ['établissement inactif' => 1]],
            'period' => [3, 2, ['période inactive' => 1]],
            'dish_category' => [3, 2, ['catégorie inactive' => 1]],
            'user' => [7, 7, []],
            'customer_request' => [5, 2, ['compte déjà client ou membre de l\'équipe' => 1, 'demande plus ancienne du même compte' => 1, 'établissement non importé' => 1]],
            'meal_establishment' => [7, 3, ['repas non importé' => 3, 'établissement non importé' => 1]],
            'meal' => [6, 3, ['repas d\'avant le 1er janvier 2026' => 1, 'période non importée' => 1, 'aucun établissement importé' => 1]],
            'dish' => [10, 5, ['plat masqué' => 1, 'catégorie non importée' => 1, 'même plat déjà proposé dans le repas' => 1, 'repas non importé' => 2]],
            'orders' => [5, 2, ['repas d\'avant le 1er septembre 2026' => 1, 'repas non importé' => 1, 'établissement non importé' => 1]],
            'order_dish' => [7, 2, ['même plat déjà choisi' => 1, 'plat d\'un autre repas (D-5)' => 1, 'plat non importé' => 2, 'commande non importée' => 1]],
            'notification' => [1, 0, ['notifications non reprises' => 1]],
            'configuration' => [1, 0, ['plus de paramètres en base (F6.1)' => 1]],
        ];
        self::assertSame(array_keys($attendus), $rapport->getTables());
        foreach ($attendus as $table => [$lues, $importees, $raisons]) {
            self::assertSame($lues, $rapport->getLues($table), $table);
            self::assertSame($importees, $rapport->getImportees($table), $table);
            self::assertEqualsCanonicalizing($raisons, $rapport->getRaisons($table), $table);
            self::assertTrue($rapport->estEquilibre($table), $table);
        }
        self::assertSame(3, $rapport->getPlatsCrees());
    }

    public function testLesReferentielsActifsSontRepris(): void
    {
        EtablissementFactory::createOne(['libelle' => 'Donnée de la nouvelle base']);

        $this->importer();

        self::assertSame([['id' => 1, 'libelle' => 'Caserne Magnan', 'actif' => 1]], $this->lignes('SELECT id, libelle, actif FROM etablissement'));
        self::assertSame([
            ['id' => 3, 'libelle' => 'Déjeuner', 'heure_debut' => '12:00:00', 'delai_reservation' => 3, 'position' => 1],
            ['id' => 2, 'libelle' => 'Dîner', 'heure_debut' => '19:00:00', 'delai_reservation' => 12, 'position' => 2],
        ], $this->lignes('SELECT id, libelle, heure_debut, delai_reservation, position FROM periode ORDER BY position'));
        self::assertSame([
            ['id' => 1, 'libelle' => 'Entrées', 'position' => 10, 'limite_choix' => 2, 'obligatoire' => 0],
            ['id' => 2, 'libelle' => 'Plats', 'position' => 20, 'limite_choix' => 1, 'obligatoire' => 1],
        ], $this->lignes('SELECT id, libelle, position, limite_choix, obligatoire FROM categorie_plat ORDER BY id'));
    }

    public function testTousLesComptesSontReprisAvecLeurDateDActivite(): void
    {
        UtilisateurFactory::new()->admin()->create(['email' => 'nouvelle-base@exemple.fr']);

        $this->importer();

        $comptes = $this->lignes('SELECT id, email, nom, prenom, roles, mot_de_passe, etablissement_id, actif, regime, date_creation, derniere_connexion FROM utilisateur ORDER BY id');
        self::assertSame(['admin@exemple.fr', 'client@exemple.fr', 'inscrit@exemple.fr', 'ancien-inscrit@exemple.fr', 'abandon@exemple.fr', 'chef@exemple.fr', 'ailleurs@exemple.fr'], array_column($comptes, 'email'), 'E-mails en minuscules ; les comptes de la nouvelle base sont remplacés.');
        self::assertSame(
            ['["ROLE_ADMIN"]', '["ROLE_CLIENT"]', '[]', '[]', '["ROLE_CLIENT"]', '["ROLE_CHEF"]', '["ROLE_CLIENT"]'],
            array_column($comptes, 'roles'),
            'ROLE_USER implicite, ROLE_CHIEF devient ROLE_CHEF.',
        );
        self::assertSame([null, 1, null, null, 1, null, null], array_column($comptes, 'etablissement_id'), 'Établissement inactif : compte sans établissement.');
        self::assertSame([
            null,                  // administrateur : jamais purgé avant 11 mois
            '2026-11-20 18:00:00', // dernière modification de sa commande la plus récente, tout l'historique
            null,                  // inscrit récent : demande de moins de 3 mois
            '2025-12-13 10:00:00', // sans activité connue : réputé inactif depuis 1 an
            '2025-12-13 10:00:00',
            null,                  // chef, malgré ses commandes
            '2026-09-09 08:00:00',
        ], array_column($comptes, 'derniere_connexion'));
        self::assertSame([self::MAINTENANT], array_values(array_unique(array_column($comptes, 'date_creation'))));
        self::assertSame(['Dupont'], array_values(array_unique(array_column(\array_slice($comptes, 1, 1), 'nom'))));
        self::assertSame([['actif' => 1, 'regime' => 'aucun']], array_values(array_unique(array_map(static fn (array $compte): array => ['actif' => $compte['actif'], 'regime' => $compte['regime']], $comptes), \SORT_REGULAR)));

        $client = $this->utilisateur('client@exemple.fr');
        self::assertTrue(password_verify('ancien-mot-de-passe', $client->getPassword()), 'Mot de passe haché repris tel quel.');
        self::assertSame(['ROLE_CLIENT', Utilisateur::ROLE_UTILISATEUR], $client->getRoles());
        self::assertTrue($client->isNotificationActivee(TypeNotification::CommandeValidee));
    }

    public function testSeulesLesDemandesEnAttenteSontReprises(): void
    {
        $this->importer();

        self::assertSame([
            ['id' => 402, 'statut' => 'en_attente', 'utilisateur_id' => 4, 'etablissement_id' => 1, 'date_creation' => '2025-06-01 09:00:00'],
            ['id' => 403, 'statut' => 'en_attente', 'utilisateur_id' => 3, 'etablissement_id' => 1, 'date_creation' => '2026-11-01 09:00:00'],
        ], $this->lignes('SELECT id, statut, utilisateur_id, etablissement_id, date_creation FROM demande_client ORDER BY id'));
    }

    public function testLesRepasDepuisLe1erJanvierEtLeursPlatsSansDoublon(): void
    {
        $rapport = $this->importer();

        self::assertSame([
            ['id' => 101, 'date' => '2026-01-05', 'periode_id' => 3, 'publie' => 1, 'date_limite' => '2026-01-05 09:00:00', 'date_creation' => '2025-12-15 10:00:00'],
            ['id' => 102, 'date' => '2026-09-10', 'periode_id' => 2, 'publie' => 0, 'date_limite' => '2026-09-10 07:00:00', 'date_creation' => '2026-08-20 10:00:00'],
            ['id' => 105, 'date' => '2026-09-10', 'periode_id' => 2, 'publie' => 1, 'date_limite' => '2026-09-10 07:00:00', 'date_creation' => '2026-08-20 10:00:00'],
        ], $this->lignes('SELECT id, date, periode_id, publie, date_limite, date_creation FROM repas ORDER BY id'));
        self::assertSame([[101, 1], [102, 1], [105, 1]], array_map(static fn (array $lien): array => array_values($lien), $this->lignes('SELECT repas_id, etablissement_id FROM repas_etablissement ORDER BY repas_id')));
        self::assertContains('Repas en double le 10/09/2026 (Dîner) : repas n° 102, 105, établissements « Caserne Magnan ».', $rapport->getSignalements());

        self::assertSame([
            ['libelle' => 'Salade verte', 'categorie_id' => 1, 'actif' => 1],
            ['libelle' => 'Poulet rôti', 'categorie_id' => 2, 'actif' => 1],
            ['libelle' => 'Poulet roti', 'categorie_id' => 1, 'actif' => 1],
        ], $this->lignes('SELECT libelle, categorie_id, actif FROM plat ORDER BY id'), 'Un plat par libellé et catégorie, sans tenir compte des espaces, majuscules et accents.');

        self::assertSame([
            ['id' => 200, 'repas_id' => 102, 'plat_id' => 1, 'position' => 0],
            ['id' => 201, 'repas_id' => 102, 'plat_id' => 2, 'position' => 0],
            ['id' => 205, 'repas_id' => 101, 'plat_id' => 1, 'position' => 0],
            ['id' => 206, 'repas_id' => 101, 'plat_id' => 3, 'position' => 1],
            ['id' => 208, 'repas_id' => 105, 'plat_id' => 1, 'position' => 0],
        ], $this->lignes('SELECT id, repas_id, plat_id, position FROM plat_repas ORDER BY id'));
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM plat_repas WHERE plat_du_jour OR suggestion_chef'));
    }

    public function testLesCommandesDepuisLe1erSeptembreEtLeursPlatsDuRepas(): void
    {
        $rapport = $this->importer();

        $commandes = $this->lignes('SELECT id, statut, utilisateur_id, repas_id, etablissement_id, remarque, date_creation, date_modification, date_validation, date_annulation FROM commande ORDER BY id');
        self::assertSame([300, 303], array_column($commandes, 'id'));
        self::assertSame(['validee', 'brouillon'], array_column($commandes, 'statut'));
        self::assertSame(['2026-09-09 21:00:00', null], array_column($commandes, 'date_validation'));
        self::assertSame([null, null], array_column($commandes, 'date_annulation'));
        self::assertSame(140, mb_strlen((string) $commandes[0]['remarque']));
        self::assertStringEndsWith('é…', (string) $commandes[0]['remarque'], 'Remarque tronquée à 140 caractères.');
        self::assertNull($commandes[1]['remarque'], 'Remarque vide : aucune.');

        self::assertSame([[300, 200], [300, 201]], array_map(static fn (array $lien): array => array_values($lien), $this->lignes('SELECT commande_id, plat_repas_id FROM commande_plat_repas ORDER BY plat_repas_id')));
        self::assertContains('Commandes importées telles quelles : 1 sans aucun plat, 0 avec trop de plats d\'une catégorie (RG-7), 0 validées sans plat d\'une catégorie obligatoire (RG-8) ; 1 remarque(s) tronquée(s) à 140 caractères.', $rapport->getSignalements());
    }

    public function testLesCommandesHorsDesReglesActuellesSontSignalees(): void
    {
        // Validée avec deux plats de la catégorie « Plats » (limite 1) ; une autre, validée, sans plat de « Plats ».
        self::ancienneLigne('dish', ['id' => 209, 'meal_id' => 102, 'category_id' => 2, 'label' => 'Poisson du jour', 'visible' => 1]);
        self::ancienneLigne('order_dish', ['order_id' => 300, 'dish_id' => 209]);
        self::ancienneLigne('orders', ['id' => 306, 'meal_id' => 102, 'user_id' => 1, 'establishment_id' => 1, 'comment' => null, 'creation_date' => '2026-09-09 09:00:00', 'modification_date' => '2026-09-09 09:00:00', 'validation_date' => '2026-09-09 09:00:00']);
        self::ancienneLigne('order_dish', ['order_id' => 306, 'dish_id' => 200]);

        $rapport = $this->importer();

        self::assertContains('Commandes importées telles quelles : 1 sans aucun plat, 1 avec trop de plats d\'une catégorie (RG-7), 1 validées sans plat d\'une catégorie obligatoire (RG-8) ; 1 remarque(s) tronquée(s) à 140 caractères.', $rapport->getSignalements());
    }

    public function testLesCommandesSansUtilisateurOuEnDoubleSontIgnorees(): void
    {
        // Revue de F6.5 : une commande dont le compte a été supprimé, une seconde commande du même compte pour un repas.
        self::ancienneLigne('orders', ['id' => 307, 'meal_id' => 102, 'user_id' => null, 'establishment_id' => 1, 'comment' => null, 'creation_date' => '2026-09-09 09:00:00', 'modification_date' => '2026-09-09 09:00:00', 'validation_date' => '2026-09-09 09:00:00']);
        self::ancienneLigne('orders', ['id' => 308, 'meal_id' => 102, 'user_id' => 2, 'establishment_id' => 1, 'comment' => null, 'creation_date' => '2026-09-09 09:00:00', 'modification_date' => '2026-09-09 09:00:00', 'validation_date' => null]);
        self::ancienneLigne('order_dish', ['order_id' => 308, 'dish_id' => 200]);

        $rapport = $this->importer();

        self::assertSame(2, $rapport->getImportees('orders'));
        self::assertSame(1, $rapport->getRaisons('orders')['commande sans utilisateur'] ?? 0);
        self::assertSame(1, $rapport->getRaisons('orders')['autre commande du même compte pour ce repas'] ?? 0);
        self::assertSame(2, $rapport->getRaisons('order_dish')['commande non importée'] ?? 0);
        self::assertTrue($rapport->estEquilibre('orders'));
        self::assertTrue($rapport->estEquilibre('order_dish'));
        self::assertSame([300, 303], array_column($this->lignes('SELECT id FROM commande ORDER BY id'), 'id'), 'La première commande du compte est gardée.');
    }

    public function testUneErreurPendantLImportLaisseLaNouvelleBaseIntacte(): void
    {
        // Revue de F6.5 : deux anciens comptes dont les e-mails ne diffèrent que par des espaces entrent en conflit.
        UtilisateurFactory::new()->admin()->create(['email' => 'nouvelle-base@exemple.fr']);
        EtablissementFactory::createOne(['libelle' => 'Donnée de la nouvelle base']);
        self::ancienneLigne('user', ['id' => 8, 'establishment_id' => null, 'email' => ' client@exemple.fr ', 'lastname' => 'Nom', 'firstname' => 'Prénom', 'roles' => '["ROLE_USER"]', 'password' => 'hash']);

        try {
            $this->importer();
            self::fail('L\'import aurait dû échouer.');
        } catch (UniqueConstraintViolationException) {
        }

        self::assertSame([['email' => 'nouvelle-base@exemple.fr']], $this->lignes('SELECT email FROM utilisateur'));
        self::assertSame([['libelle' => 'Donnée de la nouvelle base']], $this->lignes('SELECT libelle FROM etablissement'));
    }

    public function testLeRapportResumeLesDatesDActiviteDesComptes(): void
    {
        $rapport = $this->importer();

        self::assertContains('Comptes : 2 avec pour dernière connexion leur dernière commande ; 2 administrateurs ou chefs et 1 inscrits récents (demande de moins de 3 mois) sans dernière connexion ; 2 sans activité connue, réputés inactifs depuis le 13/12/2025 (avertis à la prochaine purge des comptes, F6.4).', $rapport->getSignalements());
        self::assertContains('1 compte(s) rattaché(s) à un établissement non importé, importé(s) sans établissement.', $rapport->getSignalements());
    }

    public function testRelanceLImportDonneLeMemeResultat(): void
    {
        $premier = $this->importer();
        $tables = ['utilisateur', 'etablissement', 'periode', 'categorie_plat', 'plat', 'repas', 'repas_etablissement', 'plat_repas', 'commande', 'commande_plat_repas', 'demande_client'];
        $avant = array_map(fn (string $table): array => $this->lignes('SELECT * FROM '.$table), $tables);

        $second = $this->importer();

        self::assertEquals($premier, $second);
        self::assertSame($avant, array_map(fn (string $table): array => $this->lignes('SELECT * FROM '.$table), $tables));
    }

    public function testLesInvitationsEtNotificationsDeLaNouvelleBaseSontEffacees(): void
    {
        UtilisateurFactory::new()->admin()->create();
        $this->connexion()->executeStatement("INSERT INTO invitation (email, prenom, nom, role, jeton, date_expiration, date_creation) VALUES ('x@exemple.fr', 'X', 'Y', 'ROLE_CLIENT', 'jeton', '2026-12-20 10:00:00', '2026-12-13 10:00:00')");

        $this->importer();

        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM invitation'));
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM notification'));
        self::assertSame(14, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM allergene'), 'Le référentiel des allergènes est conservé.');
    }

    /**
     * Ancienne base : un établissement actif (1) et un inactif (2) ; « Soir » inactif (1), « Soir » (2) et « Midi » (3) ;
     * « Entrées » (1), « Plats » (2) et « Menu » inactive (6) ; sept comptes ; des repas avant et depuis le
     * 1er janvier 2026, d'une période inactive, d'un établissement inactif, en double ; des commandes avant et depuis le
     * 1er septembre 2026, avec des plats d'un autre repas (D-5).
     */
    private function ancienJeuDeDonnees(): void
    {
        self::ancienneLigne('establishment', ['id' => 1, 'label' => ' Caserne Magnan ', 'enable' => 1]);
        self::ancienneLigne('establishment', ['id' => 2, 'label' => 'Ancienne caserne', 'enable' => 0]);
        self::ancienneLigne('period', ['id' => 1, 'label' => 'Soir', 'start_time' => '19:00:00', 'book_time_limit' => 6, 'position' => 3, 'enable' => 0]);
        self::ancienneLigne('period', ['id' => 2, 'label' => 'Soir', 'start_time' => '19:00:00', 'book_time_limit' => 12, 'position' => 1, 'enable' => 1]);
        self::ancienneLigne('period', ['id' => 3, 'label' => 'Midi', 'start_time' => '12:00:00', 'book_time_limit' => 3, 'position' => 3, 'enable' => 1]);
        self::ancienneLigne('dish_category', ['id' => 1, 'label' => 'Entrées', 'position' => 10, 'dish_limit' => 2, 'enable' => 1, 'dishes' => '{"a":"Salade composée"}']);
        self::ancienneLigne('dish_category', ['id' => 2, 'label' => 'Plats', 'position' => 20, 'dish_limit' => 1, 'enable' => 1, 'dishes' => '[]']);
        self::ancienneLigne('dish_category', ['id' => 6, 'label' => 'Menu', 'position' => 1, 'dish_limit' => 0, 'enable' => 0, 'dishes' => '[]']);

        $hash = password_hash('ancien-mot-de-passe', \PASSWORD_ARGON2I);
        foreach ([
            [1, null, 'Admin@Exemple.fr', '["ROLE_ADMIN","ROLE_USER"]'],
            [2, 1, 'client@exemple.fr', '["ROLE_CLIENT","ROLE_USER"]'],
            [3, null, 'inscrit@exemple.fr', '["ROLE_USER"]'],
            [4, null, 'ancien-inscrit@exemple.fr', '["ROLE_USER"]'],
            [5, 1, 'abandon@exemple.fr', '["ROLE_CLIENT","ROLE_USER"]'],
            [6, null, 'chef@exemple.fr', '["ROLE_CHIEF","ROLE_USER"]'],
            [7, 2, 'ailleurs@exemple.fr', '["ROLE_CLIENT","ROLE_USER"]'],
        ] as [$id, $etablissement, $email, $roles]) {
            self::ancienneLigne('user', ['id' => $id, 'establishment_id' => $etablissement, 'email' => $email, 'lastname' => 2 === $id ? ' Dupont ' : 'Nom', 'firstname' => 'Prénom', 'roles' => $roles, 'password' => $hash, 'reinit_token' => 'ignoré']);
        }

        self::ancienneLigne('customer_request', ['id' => 400, 'user_id' => 2, 'establishment_id' => 1, 'creation_date' => '2026-01-01 09:00:00']);
        self::ancienneLigne('customer_request', ['id' => 401, 'user_id' => 4, 'establishment_id' => 1, 'creation_date' => '2024-06-01 09:00:00']);
        self::ancienneLigne('customer_request', ['id' => 402, 'user_id' => 4, 'establishment_id' => 1, 'creation_date' => '2025-06-01 09:00:00']);
        self::ancienneLigne('customer_request', ['id' => 403, 'user_id' => 3, 'establishment_id' => 1, 'creation_date' => '2026-11-01 09:00:00']);
        self::ancienneLigne('customer_request', ['id' => 404, 'user_id' => 4, 'establishment_id' => 2, 'creation_date' => '2025-07-01 09:00:00']);

        foreach ([
            [100, 3, '2025-12-31', 1, [1]],
            [101, 3, '2026-01-05', 1, [1]],
            [102, 2, '2026-09-10', 0, [1, 2]],
            [103, 1, '2026-09-10', 1, [1]],
            [104, 3, '2026-09-11', 1, [2]],
            [105, 2, '2026-09-10', 1, [1]],
        ] as [$id, $periode, $date, $publie, $etablissements]) {
            $heure = 3 === $periode ? '09:00:00' : '07:00:00';
            self::ancienneLigne('meal', ['id' => $id, 'period_id' => $periode, 'date' => $date, 'book_date_limit' => $date.' '.$heure, 'published' => $publie, 'creation_date' => (new \DateTimeImmutable($date))->modify('-21 days')->format('Y-m-d').' 10:00:00', 'modification_date' => $date.' 06:00:00']);
            foreach ($etablissements as $etablissement) {
                self::ancienneLigne('meal_establishment', ['meal_id' => $id, 'establishement_id' => $etablissement]);
            }
        }

        foreach ([
            [200, 102, 1, 'Salade verte', 1],
            [201, 102, 2, 'Poulet rôti', 1],
            [202, 102, 2, ' POULET  RÔTI ', 1],
            [203, 102, 1, 'Plat masqué', 0],
            [204, 102, 6, 'Plateau repas', 1],
            [205, 101, 1, 'salade verte', 1],
            [206, 101, 1, 'Poulet roti', 1],
            [207, 100, 1, 'Salade verte', 1],
            [208, 105, 1, 'Salade Verte', 1],
            [210, 104, 1, 'Salade verte', 1],
        ] as [$id, $repas, $categorie, $libelle, $visible]) {
            self::ancienneLigne('dish', ['id' => $id, 'meal_id' => $repas, 'category_id' => $categorie, 'label' => $libelle, 'visible' => $visible]);
        }

        foreach ([
            [300, 102, 2, 1, str_repeat('Sans oignons, merci ', 6).str_repeat('!', 18).'é coupé', '2026-09-09 20:00:00', '2026-09-09 21:00:00', '2026-09-09 21:00:00'],
            [301, 101, 2, 1, null, '2026-01-04 10:00:00', '2026-11-20 18:00:00', '2026-01-04 10:00:00'],
            [302, 100, 6, 1, null, '2025-12-30 10:00:00', '2025-12-30 10:00:00', '2025-12-30 10:00:00'],
            [303, 105, 7, 1, '  ', '2026-09-09 08:00:00', '2026-09-09 08:00:00', null],
            [304, 102, 7, 2, null, '2026-09-09 08:00:00', '2026-09-09 08:00:00', null],
        ] as [$id, $repas, $utilisateur, $etablissement, $remarque, $creation, $modification, $validation]) {
            self::ancienneLigne('orders', ['id' => $id, 'meal_id' => $repas, 'user_id' => $utilisateur, 'establishment_id' => $etablissement, 'comment' => $remarque, 'creation_date' => $creation, 'modification_date' => $modification, 'validation_date' => $validation]);
        }
        foreach ([[300, 200], [300, 201], [300, 202], [300, 203], [300, 204], [300, 208], [301, 205]] as [$commande, $plat]) {
            self::ancienneLigne('order_dish', ['order_id' => $commande, 'dish_id' => $plat]);
        }

        self::ancienneLigne('notification', ['id' => 1, 'user' => 1, 'role' => null, 'type' => 'order', 'message' => 'Message', 'action' => 'action', 'url' => null, 'creation_date' => '2026-09-09 21:00:00', 'checked' => 0]);
        self::ancienneLigne('configuration', ['id' => 1, 'env' => 'prod', 'session_max_idle_time' => 1800, 'recaptcha_enable' => 0, 'orders_retention_days' => 30]);
    }

    private function importer(): RapportImport
    {
        $import = self::getContainer()->get(ImportAncienneApplication::class);

        return $import->importer();
    }

    private function utilisateur(string $email): Utilisateur
    {
        $utilisateur = UtilisateurFactory::find(['email' => $email]);
        self::assertInstanceOf(Utilisateur::class, $utilisateur);

        return $utilisateur;
    }

    /** @return list<array<string, mixed>> */
    private function lignes(string $sql): array
    {
        return array_map(static fn (array $ligne): array => array_map(static fn (mixed $valeur): mixed => is_numeric($valeur) && !str_contains((string) $valeur, '-') && !str_contains((string) $valeur, ':') ? (int) $valeur : $valeur, $ligne), $this->connexion()->fetchAllAssociative($sql));
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
