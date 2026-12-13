<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Enum\StatutCommande;
use App\Enum\StatutDemande;
use App\Enum\TypeNotification;
use App\Service\SuggestionIllustration;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function Symfony\Component\String\u;

/**
 * Import des données de l'ancienne application (F6.5, jadica:donnees:importer) : lit l'ancienne base (connexion
 * « ancienne ») et remplace toutes les données de la nouvelle, en DBAL et dans une seule transaction (les entités
 * remplaceraient les dates par l'heure courante et le workflow refuserait les transitions des repas passés). Les
 * identifiants d'origine sont conservés, sauf ceux des plats, créés sans doublon ; un plat proposé garde celui de
 * l'ancien plat de repas. Relancé, il redonne le même résultat.
 *
 * Décisions du responsable du projet à l'analyse de F6.5 :
 *
 *  - établissements, périodes et catégories actifs seulement ; « Midi » devient « Déjeuner », « Soir » « Dîner » ; seule
 *    la catégorie « Plats » est obligatoire ;
 *  - repas des périodes actives depuis le 1er janvier 2026, proposés à au moins un établissement actif ; repas en double
 *    (date, période, établissement) importés et signalés ; plats créés à partir des plats proposés dans ces repas, sans
 *    doublon (libellé sans tenir compte des espaces en trop, des majuscules ni des accents, par catégorie), actifs et
 *    illustrés d'après leur intitulé ; plats par défaut des catégories ignorés ;
 *  - commandes des repas importés depuis le 1er septembre 2026, remarque tronquée à 140 caractères ; commandes vides ou
 *    hors des règles RG-7 et RG-8 importées telles quelles et signalées ; plats choisis dans un autre repas ignorés (D-5) ;
 *  - demandes client en attente : la plus récente de chaque compte qui n'est ni client ni membre de l'équipe ;
 *  - tous les comptes, créés à la date de l'import ; dernière connexion (point de départ de la purge des comptes
 *    inactifs, F6.4) : dernière modification de la commande la plus récente ; sans commande, aucune pour les
 *    administrateurs, les chefs et les inscrits récents (dernière demande de moins de 3 mois), la date de l'import moins
 *    la durée d'inactivité pour les autres, réputés abandonnés.
 */
final readonly class ImportAncienneApplication
{
    public const string DEBUT_REPAS = '2026-01-01';
    public const string DEBUT_COMMANDES = '2026-09-01';

    /** Ancien libellé => nouveau libellé et position. */
    public const array PERIODES = ['Midi' => ['Déjeuner', 1], 'Soir' => ['Dîner', 2]];

    public const string CATEGORIE_OBLIGATOIRE = 'Plats';

    /** Un compte sans commande dont la dernière demande client est plus récente est épargné par la purge. */
    private const string INSCRIPTION_RECENTE = '-3 months';

    /** Ancien rôle => nouveau rôle ; null : rôle implicite (ROLE_UTILISATEUR, toujours ajouté). */
    private const array ROLES = [
        'ROLE_USER' => null,
        'ROLE_CLIENT' => Utilisateur::ROLE_CLIENT,
        'ROLE_CHIEF' => Utilisateur::ROLE_CHEF,
        'ROLE_ADMIN' => Utilisateur::ROLE_ADMIN,
    ];

    /** Tables vidées avant l'import, dans l'ordre des clés étrangères (le référentiel des allergènes est conservé). */
    private const array TABLES_VIDEES = [
        'commande_plat_repas', 'commande', 'plat_repas', 'repas_etablissement', 'repas', 'plat_allergene', 'plat',
        'notification', 'demande_client', 'invitation', 'utilisateur_allergene', 'utilisateur', 'categorie_plat',
        'periode', 'etablissement',
    ];

    /** Lignes par requête INSERT. */
    private const int LOT = 500;

    private const string FORMAT_DATE = 'Y-m-d H:i:s';

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.ancienne_connection')]
        private Connection $ancienne,
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $nouvelle,
        private SuggestionIllustration $suggestion,
        private ClockInterface $horloge,
        #[Autowire('%duree_inactivite_comptes%')]
        private int $dureeInactiviteComptes,
    ) {
    }

    public function importer(): RapportImport
    {
        $rapport = new RapportImport();
        $maintenant = $this->horloge->now();

        $this->nouvelle->transactional(function () use ($rapport, $maintenant): void {
            foreach (self::TABLES_VIDEES as $table) {
                $this->nouvelle->executeStatement('DELETE FROM '.$table);
            }

            $etablissements = $this->importerEtablissements($rapport);
            $periodes = $this->importerPeriodes($rapport);
            $categories = $this->importerCategories($rapport);
            $roles = $this->importerUtilisateurs($rapport, $etablissements, $maintenant);
            $this->importerDemandes($rapport, $roles, $etablissements);
            $repas = $this->importerRepas($rapport, $periodes, $etablissements);
            $platsProposes = $this->importerPlats($rapport, $repas, $categories);
            $this->importerCommandes($rapport, $repas, $etablissements, $categories, $platsProposes);
            $this->ignorerTable($rapport, 'notification', 'notifications non reprises');
            $this->ignorerTable($rapport, 'configuration', 'plus de paramètres en base (F6.1)');
        });

        return $rapport;
    }

    /** @return array<int, string> libellé des établissements importés, par identifiant */
    private function importerEtablissements(RapportImport $rapport): array
    {
        $importes = $lignes = [];
        foreach ($this->ancienne->iterateAssociative('SELECT id, label, enable FROM establishment ORDER BY id') as $ligne) {
            $rapport->lire('establishment');
            if (!$ligne['enable']) {
                $rapport->ignorer('establishment', 'établissement inactif');
                continue;
            }
            $id = (int) $ligne['id'];
            $importes[$id] = trim((string) $ligne['label']);
            $lignes[] = ['id' => $id, 'libelle' => $importes[$id], 'actif' => 1];
            $rapport->importer('establishment');
        }
        $this->inserer('etablissement', $lignes);

        return $importes;
    }

    /** @return array<int, string> libellé des périodes importées, par identifiant */
    private function importerPeriodes(RapportImport $rapport): array
    {
        $importees = $lignes = [];
        foreach ($this->ancienne->iterateAssociative('SELECT id, label, start_time, book_time_limit, position, enable FROM period ORDER BY id') as $ligne) {
            $rapport->lire('period');
            if (!$ligne['enable']) {
                $rapport->ignorer('period', 'période inactive');
                continue;
            }
            $id = (int) $ligne['id'];
            $libelle = trim((string) $ligne['label']);
            [$libelle, $position] = self::PERIODES[$libelle] ?? [$libelle, (int) $ligne['position']];
            $importees[$id] = $libelle;
            $lignes[] = [
                'id' => $id,
                'libelle' => $libelle,
                'heure_debut' => $ligne['start_time'],
                'delai_reservation' => (int) $ligne['book_time_limit'],
                'position' => $position,
                'actif' => 1,
            ];
            $rapport->importer('period');
        }
        $this->inserer('periode', $lignes);

        return $importees;
    }

    /** @return array<int, array{limite: int, obligatoire: bool}> catégories importées, par identifiant */
    private function importerCategories(RapportImport $rapport): array
    {
        $importees = $lignes = [];
        foreach ($this->ancienne->iterateAssociative('SELECT id, label, position, dish_limit, enable FROM dish_category ORDER BY id') as $ligne) {
            $rapport->lire('dish_category');
            if (!$ligne['enable']) {
                $rapport->ignorer('dish_category', 'catégorie inactive');
                continue;
            }
            $id = (int) $ligne['id'];
            $libelle = trim((string) $ligne['label']);
            $importees[$id] = ['limite' => (int) $ligne['dish_limit'], 'obligatoire' => self::CATEGORIE_OBLIGATOIRE === $libelle];
            $lignes[] = [
                'id' => $id,
                'libelle' => $libelle,
                'position' => (int) $ligne['position'],
                'limite_choix' => $importees[$id]['limite'],
                'obligatoire' => (int) $importees[$id]['obligatoire'],
                'actif' => 1,
            ];
            $rapport->importer('dish_category');
        }
        $this->inserer('categorie_plat', $lignes);

        return $importees;
    }

    /**
     * @param array<int, string> $etablissements
     *
     * @return array<int, list<string>> rôles enregistrés des comptes importés, par identifiant
     */
    private function importerUtilisateurs(RapportImport $rapport, array $etablissements, \DateTimeImmutable $maintenant): array
    {
        /** @var array<int|string, string> $dernieresCommandes */
        $dernieresCommandes = $this->ancienne->fetchAllKeyValue('SELECT user_id, MAX(modification_date) FROM orders WHERE user_id IS NOT NULL GROUP BY user_id');
        /** @var array<int|string, string> $dernieresDemandes */
        $dernieresDemandes = $this->ancienne->fetchAllKeyValue('SELECT user_id, MAX(creation_date) FROM customer_request GROUP BY user_id');
        $inscriptionRecente = $maintenant->modify(self::INSCRIPTION_RECENTE)->format(self::FORMAT_DATE);
        $reputeInactif = $maintenant->modify(\sprintf('-%d days', $this->dureeInactiviteComptes))->format(self::FORMAT_DATE);
        $notifications = json_encode(array_map(static fn (TypeNotification $type): string => $type->value, TypeNotification::cases()), \JSON_THROW_ON_ERROR);

        $importes = $lignes = [];
        $activite = ['commande' => 0, 'equipe' => 0, 'inscrit' => 0, 'abandonne' => 0];
        $sansEtablissement = 0;
        foreach ($this->ancienne->iterateAssociative('SELECT id, establishment_id, email, lastname, firstname, roles, password FROM `user` ORDER BY id') as $ligne) {
            $rapport->lire('user');
            $id = (int) $ligne['id'];
            $roles = $this->convertirRoles((string) $ligne['roles']);
            $etablissement = null === $ligne['establishment_id'] ? null : (int) $ligne['establishment_id'];
            if (null !== $etablissement && !isset($etablissements[$etablissement])) {
                $etablissement = null;
                ++$sansEtablissement;
            }

            if ([] !== array_intersect($roles, [Utilisateur::ROLE_ADMIN, Utilisateur::ROLE_CHEF])) {
                $derniereConnexion = null;
                ++$activite['equipe'];
            } elseif (isset($dernieresCommandes[$id])) {
                $derniereConnexion = $dernieresCommandes[$id];
                ++$activite['commande'];
            } elseif (($dernieresDemandes[$id] ?? '') >= $inscriptionRecente) {
                $derniereConnexion = null;
                ++$activite['inscrit'];
            } else {
                $derniereConnexion = $reputeInactif;
                ++$activite['abandonne'];
            }

            $importes[$id] = $roles;
            $lignes[] = [
                'id' => $id,
                'email' => mb_strtolower(trim((string) $ligne['email'])),
                'nom' => trim((string) $ligne['lastname']),
                'prenom' => trim((string) $ligne['firstname']),
                'roles' => json_encode($roles, \JSON_THROW_ON_ERROR),
                'mot_de_passe' => $ligne['password'],
                'etablissement_id' => $etablissement,
                'actif' => 1,
                'regime' => Regime::Aucun->value,
                'notifications_activees' => $notifications,
                'date_creation' => $maintenant->format(self::FORMAT_DATE),
                'derniere_connexion' => $derniereConnexion,
            ];
            $rapport->importer('user');
        }
        $this->inserer('utilisateur', $lignes);

        $rapport->signaler(\sprintf('Comptes : %d avec pour dernière connexion leur dernière commande ; %d administrateurs ou chefs et %d inscrits récents (demande de moins de 3 mois) sans dernière connexion ; %d sans activité connue, réputés inactifs depuis le %s (avertis à la prochaine purge des comptes, F6.4).', $activite['commande'], $activite['equipe'], $activite['inscrit'], $activite['abandonne'], $maintenant->modify(\sprintf('-%d days', $this->dureeInactiviteComptes))->format('d/m/Y')));
        if ($sansEtablissement > 0) {
            $rapport->signaler(\sprintf('%d compte(s) rattaché(s) à un établissement non importé, importé(s) sans établissement.', $sansEtablissement));
        }

        return $importes;
    }

    /** @return list<string> */
    private function convertirRoles(string $json): array
    {
        $roles = [];
        foreach ((array) json_decode($json, true, flags: \JSON_THROW_ON_ERROR) as $ancien) {
            $nouveau = self::ROLES[$ancien] ?? null;
            if (null !== $nouveau) {
                $roles[] = $nouveau;
            }
        }

        return array_values(array_unique($roles));
    }

    /**
     * @param array<int, list<string>> $roles
     * @param array<int, string>       $etablissements
     */
    private function importerDemandes(RapportImport $rapport, array $roles, array $etablissements): void
    {
        $lignes = $comptes = [];
        foreach ($this->ancienne->iterateAssociative('SELECT id, user_id, establishment_id, creation_date FROM customer_request ORDER BY creation_date DESC, id DESC') as $ligne) {
            $rapport->lire('customer_request');
            $utilisateur = (int) $ligne['user_id'];
            if ([] !== ($roles[$utilisateur] ?? [])) {
                $rapport->ignorer('customer_request', 'compte déjà client ou membre de l\'équipe');
                continue;
            }
            if (isset($comptes[$utilisateur])) {
                $rapport->ignorer('customer_request', 'demande plus ancienne du même compte');
                continue;
            }
            if (!isset($etablissements[(int) $ligne['establishment_id']])) {
                $rapport->ignorer('customer_request', 'établissement non importé');
                continue;
            }
            $comptes[$utilisateur] = true;
            $lignes[] = [
                'id' => (int) $ligne['id'],
                'statut' => StatutDemande::EnAttente->value,
                'date_creation' => $ligne['creation_date'],
                'utilisateur_id' => $utilisateur,
                'etablissement_id' => (int) $ligne['establishment_id'],
            ];
            $rapport->importer('customer_request');
        }
        $this->inserer('demande_client', $lignes);
    }

    /**
     * @param array<int, string> $periodes
     * @param array<int, string> $etablissements
     *
     * @return array<int, string> date des repas importés, par identifiant
     */
    private function importerRepas(RapportImport $rapport, array $periodes, array $etablissements): array
    {
        /** @var array<int, list<int>> $etablissementsDuRepas */
        $etablissementsDuRepas = [];
        foreach ($this->ancienne->iterateAssociative('SELECT meal_id, establishement_id FROM meal_establishment ORDER BY meal_id, establishement_id') as $ligne) {
            $rapport->lire('meal_establishment');
            $etablissementsDuRepas[(int) $ligne['meal_id']][] = (int) $ligne['establishement_id'];
        }

        $importes = $lignes = $liens = $creneaux = [];
        foreach ($this->ancienne->iterateAssociative('SELECT id, period_id, date, book_date_limit, published, creation_date, modification_date FROM meal ORDER BY id') as $ligne) {
            $rapport->lire('meal');
            $id = (int) $ligne['id'];
            $periode = null === $ligne['period_id'] ? null : (int) $ligne['period_id'];
            $tous = $etablissementsDuRepas[$id] ?? [];
            $retenus = array_values(array_filter($tous, static fn (int $etablissement): bool => isset($etablissements[$etablissement])));

            $raison = match (true) {
                (string) $ligne['date'] < self::DEBUT_REPAS => 'repas d\'avant le 1er janvier 2026',
                null === $periode || !isset($periodes[$periode]) => 'période non importée',
                [] === $retenus => 'aucun établissement importé',
                default => null,
            };
            if (null !== $raison) {
                $rapport->ignorer('meal', $raison);
                $rapport->ignorer('meal_establishment', 'repas non importé', \count($tous));
                continue;
            }

            $importes[$id] = (string) $ligne['date'];
            $lignes[] = [
                'id' => $id,
                'date' => $ligne['date'],
                'date_limite' => $ligne['book_date_limit'],
                'publie' => (int) (bool) $ligne['published'],
                'date_creation' => $ligne['creation_date'],
                'date_modification' => $ligne['modification_date'],
                'periode_id' => $periode,
            ];
            $rapport->importer('meal');
            foreach ($retenus as $etablissement) {
                $liens[] = ['repas_id' => $id, 'etablissement_id' => $etablissement];
                $creneaux[$importes[$id].'|'.$periode.'|'.$etablissement][] = $id;
            }
            $rapport->importer('meal_establishment', \count($retenus));
            $rapport->ignorer('meal_establishment', 'établissement non importé', \count($tous) - \count($retenus));
        }
        $this->inserer('repas', $lignes);
        $this->inserer('repas_etablissement', $liens);

        // Un signalement par groupe de repas en double, avec les établissements concernés.
        $doublons = [];
        foreach ($creneaux as $creneau => $repasDuCreneau) {
            if (\count($repasDuCreneau) > 1) {
                [$date, $periode, $etablissement] = explode('|', $creneau);
                $doublons[$date.'|'.$periode.'|'.implode(', ', $repasDuCreneau)][] = $etablissements[(int) $etablissement];
            }
        }
        foreach ($doublons as $groupe => $libelles) {
            [$date, $periode, $numeros] = explode('|', (string) $groupe);
            $rapport->signaler(\sprintf('Repas en double le %s (%s) : repas n° %s, établissements %s.', (new \DateTimeImmutable($date))->format('d/m/Y'), $periodes[(int) $periode], $numeros, implode(', ', array_map(static fn (string $libelle): string => '« '.$libelle.' »', $libelles))));
        }

        return $importes;
    }

    /**
     * Crée les plats, sans doublon, à partir des plats proposés dans les repas importés, puis les plats proposés.
     *
     * @param array<int, string>                                $repas
     * @param array<int, array{limite: int, obligatoire: bool}> $categories
     *
     * @return array{proposes: array<int, array{id: int, repas: int, categorie: int}>, repasDuPlat: array<int, int>} plat
     *                                                                                                               proposé de chaque ancien plat de repas importé (un doublon dans un même repas renvoie au premier) et repas de
     *                                                                                                               chaque ancien plat de repas
     */
    private function importerPlats(RapportImport $rapport, array $repas, array $categories): array
    {
        $plats = $lignesPlats = $lignesProposes = $proposes = $repasDuPlat = $dejaProposes = $positions = [];
        foreach ($this->ancienne->iterateAssociative('SELECT id, meal_id, category_id, label, visible FROM dish ORDER BY id') as $ligne) {
            $rapport->lire('dish');
            $id = (int) $ligne['id'];
            $idRepas = (int) $ligne['meal_id'];
            $categorie = null === $ligne['category_id'] ? null : (int) $ligne['category_id'];
            $repasDuPlat[$id] = $idRepas;

            $raison = match (true) {
                !isset($repas[$idRepas]) => 'repas non importé',
                !$ligne['visible'] => 'plat masqué',
                null === $categorie || !isset($categories[$categorie]) => 'catégorie non importée',
                default => null,
            };
            if (null !== $raison) {
                $rapport->ignorer('dish', $raison);
                continue;
            }

            $libelle = trim((string) $ligne['label']);
            $cle = $categorie.'|'.u($libelle)->ascii()->lower()->collapseWhitespace()->toString();
            if (!isset($plats[$cle])) {
                $plats[$cle] = \count($plats) + 1;
                $forme = $this->suggestion->proposer($libelle);
                $lignesPlats[] = [
                    'id' => $plats[$cle],
                    'libelle' => $libelle,
                    'labels' => '[]',
                    'forme' => $forme?->value,
                    'couleurs' => null === $forme ? null : json_encode($forme->couleurs(), \JSON_THROW_ON_ERROR),
                    'actif' => 1,
                    'categorie_id' => $categorie,
                ];
            }

            $plat = $plats[$cle];
            if (isset($dejaProposes[$idRepas][$plat])) {
                $proposes[$id] = $proposes[$dejaProposes[$idRepas][$plat]];
                $rapport->ignorer('dish', 'même plat déjà proposé dans le repas');
                continue;
            }
            $dejaProposes[$idRepas][$plat] = $id;
            $positions[$idRepas][$categorie] = ($positions[$idRepas][$categorie] ?? -1) + 1;
            $proposes[$id] = ['id' => $id, 'repas' => $idRepas, 'categorie' => $categorie];
            $lignesProposes[] = [
                'id' => $id,
                'position' => $positions[$idRepas][$categorie],
                'plat_du_jour' => 0,
                'suggestion_chef' => 0,
                'repas_id' => $idRepas,
                'plat_id' => $plat,
            ];
            $rapport->importer('dish');
        }
        $this->inserer('plat', $lignesPlats);
        $this->inserer('plat_repas', $lignesProposes);
        $rapport->creerPlats(\count($lignesPlats));

        return ['proposes' => $proposes, 'repasDuPlat' => $repasDuPlat];
    }

    /**
     * @param array<int, string>                                                                                    $repas
     * @param array<int, string>                                                                                    $etablissements
     * @param array<int, array{limite: int, obligatoire: bool}>                                                     $categories
     * @param array{proposes: array<int, array{id: int, repas: int, categorie: int}>, repasDuPlat: array<int, int>} $platsProposes
     */
    private function importerCommandes(RapportImport $rapport, array $repas, array $etablissements, array $categories, array $platsProposes): void
    {
        $importees = $lignes = $comptesParRepas = [];
        $remarquesTronquees = 0;
        foreach ($this->ancienne->iterateAssociative('SELECT id, meal_id, user_id, establishment_id, comment, creation_date, modification_date, validation_date FROM orders ORDER BY id') as $ligne) {
            $rapport->lire('orders');
            $id = (int) $ligne['id'];
            $idRepas = (int) $ligne['meal_id'];
            $utilisateur = null === $ligne['user_id'] ? null : (int) $ligne['user_id'];

            $raison = match (true) {
                !isset($repas[$idRepas]) => 'repas non importé',
                $repas[$idRepas] < self::DEBUT_COMMANDES => 'repas d\'avant le 1er septembre 2026',
                null === $utilisateur => 'commande sans utilisateur',
                !isset($etablissements[(int) $ligne['establishment_id']]) => 'établissement non importé',
                isset($comptesParRepas[$idRepas][$utilisateur]) => 'autre commande du même compte pour ce repas',
                default => null,
            };
            if (null !== $raison) {
                $rapport->ignorer('orders', $raison);
                continue;
            }

            $remarque = trim((string) $ligne['comment']);
            if (mb_strlen($remarque) > Commande::LONGUEUR_REMARQUE) {
                $remarque = mb_substr($remarque, 0, Commande::LONGUEUR_REMARQUE - 1).'…';
                ++$remarquesTronquees;
            }
            $comptesParRepas[$idRepas][$utilisateur] = true;
            $importees[$id] = ['repas' => $idRepas, 'validee' => null !== $ligne['validation_date']];
            $lignes[] = [
                'id' => $id,
                'statut' => (null === $ligne['validation_date'] ? StatutCommande::Brouillon : StatutCommande::Validee)->value,
                'remarque' => '' === $remarque ? null : $remarque,
                'date_creation' => $ligne['creation_date'],
                'date_modification' => $ligne['modification_date'],
                'date_validation' => $ligne['validation_date'],
                'utilisateur_id' => $utilisateur,
                'repas_id' => $idRepas,
                'etablissement_id' => (int) $ligne['establishment_id'],
            ];
            $rapport->importer('orders');
        }
        $this->inserer('commande', $lignes);

        $liens = $choisis = [];
        foreach ($this->ancienne->iterateAssociative('SELECT order_id, dish_id FROM order_dish ORDER BY order_id, dish_id') as $ligne) {
            $rapport->lire('order_dish');
            $commande = (int) $ligne['order_id'];
            $ancienPlat = (int) $ligne['dish_id'];
            $propose = $platsProposes['proposes'][$ancienPlat] ?? null;

            $raison = match (true) {
                !isset($importees[$commande]) => 'commande non importée',
                ($platsProposes['repasDuPlat'][$ancienPlat] ?? null) !== $importees[$commande]['repas'] => 'plat d\'un autre repas (D-5)',
                null === $propose => 'plat non importé',
                isset($choisis[$commande][$propose['id']]) => 'même plat déjà choisi',
                default => null,
            };
            if (null === $raison) {
                $choisis[$commande][$propose['id']] = $propose['categorie'];
                $liens[] = ['commande_id' => $commande, 'plat_repas_id' => $propose['id']];
                $rapport->importer('order_dish');
                continue;
            }
            $rapport->ignorer('order_dish', $raison);
        }
        $this->inserer('commande_plat_repas', $liens);

        $this->signalerCommandes($rapport, $importees, $choisis, $categories, $platsProposes['proposes'], $remarquesTronquees);
    }

    /**
     * Commandes importées telles quelles alors qu'elles sortent des règles actuelles.
     *
     * @param array<int, array{repas: int, validee: bool}>           $commandes
     * @param array<int, array<int, int>>                            $choisis    catégorie de chaque plat choisi, par commande
     * @param array<int, array{limite: int, obligatoire: bool}>      $categories
     * @param array<int, array{id: int, repas: int, categorie: int}> $proposes
     */
    private function signalerCommandes(RapportImport $rapport, array $commandes, array $choisis, array $categories, array $proposes, int $remarquesTronquees): void
    {
        $obligatoiresDuRepas = [];
        foreach ($proposes as $propose) {
            if ($categories[$propose['categorie']]['obligatoire']) {
                $obligatoiresDuRepas[$propose['repas']][$propose['categorie']] = true;
            }
        }

        $vides = $horsLimite = $sansObligatoire = 0;
        foreach ($commandes as $id => $commande) {
            $parCategorie = array_count_values($choisis[$id] ?? []);
            if ([] === $parCategorie) {
                ++$vides;
                continue;
            }
            foreach ($parCategorie as $categorie => $nombre) {
                if ($categories[$categorie]['limite'] > 0 && $nombre > $categories[$categorie]['limite']) {
                    ++$horsLimite;
                    break;
                }
            }
            if ($commande['validee'] && [] !== array_diff_key($obligatoiresDuRepas[$commande['repas']] ?? [], $parCategorie)) {
                ++$sansObligatoire;
            }
        }

        $rapport->signaler(\sprintf('Commandes importées telles quelles : %d sans aucun plat, %d avec trop de plats d\'une catégorie (RG-7), %d validées sans plat d\'une catégorie obligatoire (RG-8) ; %d remarque(s) tronquée(s) à %d caractères.', $vides, $horsLimite, $sansObligatoire, $remarquesTronquees, Commande::LONGUEUR_REMARQUE));
    }

    private function ignorerTable(RapportImport $rapport, string $table, string $raison): void
    {
        $nombre = (int) $this->ancienne->fetchOne('SELECT COUNT(*) FROM '.$table);
        $rapport->lire($table, $nombre);
        $rapport->ignorer($table, $raison, $nombre);
    }

    /** @param list<array<string, mixed>> $lignes */
    private function inserer(string $table, array $lignes): void
    {
        foreach (array_chunk($lignes, self::LOT) as $lot) {
            $colonnes = array_map($this->nouvelle->quoteSingleIdentifier(...), array_keys($lot[0]));
            $marques = '('.implode(', ', array_fill(0, \count($colonnes), '?')).')';
            $this->nouvelle->executeStatement(
                \sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $colonnes), implode(', ', array_fill(0, \count($lot), $marques))),
                array_merge(...array_map(array_values(...), $lot)),
            );
        }
    }
}
