<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\OngletCommandes;
use App\Enum\StatutCommande;
use App\Form\Donnees\FiltreCommandes;
use App\Kernel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    /**
     * Le repas n'a pas encore commencé (date et heure de début de la période, heure de Paris). Paramètres : aujourdhui
     * (Types::DATE_IMMUTABLE) et heure (Types::TIME_IMMUTABLE), tirés du même instant.
     */
    private const string REPAS_A_VENIR = 'repas.date > :aujourdhui OR (repas.date = :aujourdhui AND periode.heureDebut > :heure)';

    /**
     * Le repas de la commande est publié et toujours proposé à l'établissement de la commande. Historique du tableau de
     * bord (F5.4, décision 6) : suspendre une période après coup n'efface pas ses repas servis. Alias : commande, repas.
     */
    private const string MENU_PROPOSE = 'repas.publie = true AND commande.etablissement MEMBER OF repas.etablissements';

    /**
     * Le menu de la commande est en place : MENU_PROPOSE et période active (contraire de MesCommandes::menuRetire() ;
     * décision de F5.2 : une commande d'un menu retiré n'est pas comptée dans la production). Alias : commande, repas,
     * periode.
     */
    private const string MENU_EN_PLACE = self::MENU_PROPOSE.' AND periode.actif = true';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /**
     * Tableau de bord (F5.4) : nombre de commandes validées (RG-11) d'un repas publié et proposé à leur établissement
     * (MENU_PROPOSE, périodes suspendues comprises), par jour et par période, pour les repas entre deux dates incluses,
     * en une requête. Sert au titre (semaine en cours), au sous-titre (semaine dernière) et au graphique.
     *
     * @return list<array{date: string, periode: int, nombre: int}> date au format AAAA-MM-JJ
     */
    public function compterValideesParJourEtPeriode(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        /** @var list<array{date: \DateTimeInterface|string, idPeriode: int|string, nombre: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('commande')
            ->select('repas.date AS date', 'IDENTITY(repas.periode) AS idPeriode', 'COUNT(commande.id) AS nombre')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->where('commande.statut = :validee')
            ->andWhere('repas.date BETWEEN :du AND :au')
            ->andWhere(self::MENU_PROPOSE)
            ->groupBy('repas.date', 'repas.periode')
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $ligne): array => [
            'date' => $ligne['date'] instanceof \DateTimeInterface ? $ligne['date']->format('Y-m-d') : substr($ligne['date'], 0, 10),
            'periode' => (int) $ligne['idPeriode'],
            'nombre' => (int) $ligne['nombre'],
        ], $lignes);
    }

    /**
     * Tableau de bord (F5.4) : brouillons d'un menu en place dont la date limite tombe après maintenant et au plus tard à
     * cette échéance (ils seront perdus s'ils ne sont pas validés, RG-11), et la date du premier de leurs repas (lien
     * vers la semaine de la liste des commandes), en une requête.
     *
     * @return array{nombre: int, premier: \DateTimeImmutable|null}
     */
    public function compterBrouillonsAvantCloture(\DateTimeImmutable $maintenant, \DateTimeImmutable $jusqua): array
    {
        $fuseau = new \DateTimeZone(Kernel::FUSEAU);

        /** @var array{nombre: int|string, premier: string|null} $ligne */
        $ligne = $this->createQueryBuilder('commande')
            ->select('COUNT(commande.id) AS nombre', 'MIN(repas.date) AS premier')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->where('commande.statut = :brouillon')
            ->andWhere('repas.dateLimite > :maintenant')
            ->andWhere('repas.dateLimite <= :jusqua')
            ->andWhere(self::MENU_EN_PLACE)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->setParameter('maintenant', $maintenant->setTimezone($fuseau), Types::DATETIME_IMMUTABLE)
            ->setParameter('jusqua', $jusqua->setTimezone($fuseau), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleResult();

        return [
            'nombre' => (int) $ligne['nombre'],
            'premier' => null === $ligne['premier'] ? null : new \DateTimeImmutable(substr($ligne['premier'], 0, 10), $fuseau),
        ];
    }

    /**
     * Tableau de bord (F5.4, « Prochaines échéances ») : commandes validées et brouillons de chacun de ces repas, en une
     * requête.
     *
     * @param list<Repas> $repas
     *
     * @return array<int, array{validees: int, brouillons: int}> par identifiant de repas (ceux qui ont des commandes)
     */
    public function compterParRepas(array $repas): array
    {
        if ([] === $repas) {
            return [];
        }

        /** @var list<array{repas: int|string, validees: int|string, brouillons: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('commande')
            ->select('IDENTITY(commande.repas) AS repas')
            ->addSelect('SUM(CASE WHEN commande.statut = :validee THEN 1 ELSE 0 END) AS validees')
            ->addSelect('SUM(CASE WHEN commande.statut = :brouillon THEN 1 ELSE 0 END) AS brouillons')
            ->where('commande.repas IN (:repas)')
            ->groupBy('commande.repas')
            ->setParameter('repas', $repas)
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->getQuery()
            ->getArrayResult();

        $comptes = [];
        foreach ($lignes as $ligne) {
            $comptes[(int) $ligne['repas']] = ['validees' => (int) $ligne['validees'], 'brouillons' => (int) $ligne['brouillons']];
        }

        return $comptes;
    }

    /**
     * Commandes d'un repas, par statut, en une requête (F3.6 : confirmation avant de dépublier ; F3.7 : avant de
     * supprimer).
     *
     * @return array{validees: int, brouillons: int, annulees: int}
     */
    public function compterDuRepasParStatut(Repas $repas): array
    {
        /** @var array{validees: int|string|null, brouillons: int|string|null, annulees: int|string|null} $compte */
        $compte = $this->createQueryBuilder('commande')
            ->select('SUM(CASE WHEN commande.statut = :validee THEN 1 ELSE 0 END) AS validees')
            ->addSelect('SUM(CASE WHEN commande.statut = :brouillon THEN 1 ELSE 0 END) AS brouillons')
            ->addSelect('SUM(CASE WHEN commande.statut = :annulee THEN 1 ELSE 0 END) AS annulees')
            ->where('commande.repas = :repas')
            ->setParameter('repas', $repas)
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->setParameter('annulee', StatutCommande::Annulee)
            ->getQuery()
            ->getSingleResult();

        return ['validees' => (int) $compte['validees'], 'brouillons' => (int) $compte['brouillons'], 'annulees' => (int) $compte['annulees']];
    }

    /**
     * Commandes validées d'un repas par établissement de la commande (RG-6), en une requête (F3.7 : un établissement
     * qui en a ne peut pas être retiré du repas).
     *
     * @return array<int, int> nombre de commandes validées, par identifiant d'établissement (ceux qui en ont)
     */
    public function compterValideesParEtablissement(Repas $repas): array
    {
        /** @var list<array{etablissement: int|string, nombre: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('commande')
            ->select('IDENTITY(commande.etablissement) AS etablissement', 'COUNT(commande.id) AS nombre')
            ->where('commande.repas = :repas')
            ->andWhere('commande.statut = :validee')
            ->groupBy('commande.etablissement')
            ->setParameter('repas', $repas)
            ->setParameter('validee', StatutCommande::Validee)
            ->getQuery()
            ->getArrayResult();

        return array_combine(array_map(static fn (array $l): int => (int) $l['etablissement'], $lignes), array_map(static fn (array $l): int => (int) $l['nombre'], $lignes));
    }

    /**
     * Commandes validées d'un repas par plat proposé choisi, en une requête (RG-13, F3.7 : un plat choisi dans une
     * commande validée ne peut pas être retiré du repas).
     *
     * @return array<int, int> nombre de commandes validées, par identifiant de plat proposé (ceux qui en ont)
     */
    public function compterValideesParPlatPropose(Repas $repas): array
    {
        /** @var list<array{identifiant: int|string, nombre: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('commande')
            ->select('propose.id AS identifiant', 'COUNT(commande.id) AS nombre')
            ->join('commande.platsChoisis', 'propose')
            ->where('commande.repas = :repas')
            ->andWhere('commande.statut = :validee')
            ->groupBy('propose.id')
            ->setParameter('repas', $repas)
            ->setParameter('validee', StatutCommande::Validee)
            ->getQuery()
            ->getArrayResult();

        return array_combine(array_map(static fn (array $l): int => (int) $l['identifiant'], $lignes), array_map(static fn (array $l): int => (int) $l['nombre'], $lignes));
    }

    /**
     * Supprime les brouillons d'un repas passés par ces établissements, en une requête (F3.7 : l'établissement est
     * retiré du repas ; ses brouillons ne pourraient plus être validés). Les plats choisis suivent par ON DELETE CASCADE.
     *
     * @param list<Etablissement> $etablissements
     *
     * @return int nombre de brouillons supprimés
     */
    public function supprimerBrouillonsDesEtablissements(Repas $repas, array $etablissements): int
    {
        if ([] === $etablissements) {
            return 0;
        }

        /** @var int $nombre */
        $nombre = $this->createQueryBuilder('commande')
            ->delete()
            ->where('commande.repas = :repas')
            ->andWhere('commande.statut = :brouillon')
            ->andWhere('commande.etablissement IN (:etablissements)')
            ->setParameter('repas', $repas)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->setParameter('etablissements', $etablissements)
            ->getQuery()
            ->execute();

        return $nombre;
    }

    /**
     * Supprime les commandes non validées d'un repas (brouillons et annulées), en une requête (F3.7 : suppression d'un
     * repas sans commande validée, RG-13). Une commande validée n'est jamais supprimée ici : si l'une l'est devenue après
     * le contrôle, la clé étrangère commande.repas_id empêche de supprimer le repas (revue de F3.7). Les plats choisis
     * suivent par ON DELETE CASCADE.
     *
     * @return int nombre de commandes supprimées
     */
    public function supprimerNonValideesDuRepas(Repas $repas): int
    {
        /** @var int $nombre */
        $nombre = $this->createQueryBuilder('commande')
            ->delete()
            ->where('commande.repas = :repas')
            ->andWhere('commande.statut <> :validee')
            ->setParameter('repas', $repas)
            ->setParameter('validee', StatutCommande::Validee)
            ->getQuery()
            ->execute();

        return $nombre;
    }

    /**
     * Purge (F6.2, RG-18) : nombre de commandes, tous statuts, dont le repas a lieu avant ce jour (exclu).
     */
    public function compterDontLeRepasEstAvant(\DateTimeImmutable $jour): int
    {
        /** @var int|string $nombre */
        $nombre = $this->createQueryBuilder('commande')
            ->select('COUNT(commande.id)')
            ->innerJoin('commande.repas', 'repas')
            ->where('repas.date < :jour')
            ->setParameter('jour', $jour, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $nombre;
    }

    /**
     * Purge (F6.2, RG-18) : supprime en une requête, sans les charger (D-8), les commandes, tous statuts, dont le repas
     * a lieu avant ce jour (exclu). Les plats choisis suivent par ON DELETE CASCADE ; les repas sont conservés.
     *
     * @return int nombre de commandes supprimées
     */
    public function supprimerDontLeRepasEstAvant(\DateTimeImmutable $jour): int
    {
        $repasAnciens = $this->getEntityManager()->createQueryBuilder()
            ->select('repas.id')
            ->from(Repas::class, 'repas')
            ->where('repas.date < :jour');

        /** @var int $nombre */
        $nombre = $this->createQueryBuilder('commande')
            ->delete()
            ->where('commande.repas IN ('.$repasAnciens->getDQL().')')
            ->setParameter('jour', $jour, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->execute();

        return $nombre;
    }

    /**
     * Accueil client (F4.1, « Votre prochain repas ») : la première commande non annulée de l'utilisateur pour un repas
     * publié (décision de F4.1) qui n'a pas encore commencé (date et heure de début de la période, heure de Paris), avec
     * le repas et sa période. Un brouillon dont la date limite est atteinte n'est pas servi (RG-11) : il ne compte pas. Un
     * repas d'une période suspendue n'est pas montré au client (RG-19, revue de F4.1).
     */
    public function trouverProchaineDe(Utilisateur $utilisateur, \DateTimeImmutable $maintenant): ?Commande
    {
        $maintenant = $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU));

        /** @var Commande|null $commande */
        $commande = $this->createQueryBuilder('commande')
            ->addSelect('repas', 'periode')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->where('commande.utilisateur = :utilisateur')
            ->andWhere('commande.statut <> :annulee')
            ->andWhere('repas.publie = true')
            ->andWhere('periode.actif = true')
            ->andWhere(self::REPAS_A_VENIR)
            ->andWhere('commande.statut = :validee OR repas.dateLimite > :maintenant')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('annulee', StatutCommande::Annulee)
            ->setParameter('aujourdhui', $maintenant, Types::DATE_IMMUTABLE)
            ->setParameter('heure', $maintenant, Types::TIME_IMMUTABLE)
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('maintenant', $maintenant, Types::DATETIME_IMMUTABLE)
            ->orderBy('repas.date')
            ->addOrderBy('periode.heureDebut')
            ->addOrderBy('periode.position')
            ->addOrderBy('repas.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $commande;
    }

    /**
     * Composition d'un repas (F4.3) : la commande de l'utilisateur pour ce repas, quel que soit son statut (RG-5 : une
     * au plus), avec ses plats choisis, en une requête.
     */
    public function trouverDeLUtilisateurPour(Utilisateur $utilisateur, Repas $repas): ?Commande
    {
        /** @var Commande|null $commande */
        $commande = $this->createQueryBuilder('commande')
            ->addSelect('choisi')
            ->leftJoin('commande.platsChoisis', 'choisi')
            ->where('commande.utilisateur = :utilisateur')
            ->andWhere('commande.repas = :repas')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('repas', $repas)
            ->getQuery()
            ->getOneOrNullResult();

        return $commande;
    }

    /**
     * Panier (F4.4) : les brouillons de l'utilisateur dont le repas n'a pas encore commencé (date et heure de début de la
     * période, heure de Paris), avec le repas, sa période, ses établissements, les plats choisis et proposés, leurs fiches
     * et catégories (deux requêtes, sans N+1), dans l'ordre des repas.
     *
     * @return list<Commande>
     */
    public function trouverBrouillonsDe(Utilisateur $utilisateur, \DateTimeImmutable $maintenant): array
    {
        $maintenant = $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU));

        /** @var list<Commande> $brouillons */
        $brouillons = $this->createQueryBuilder('commande')
            ->addSelect('repas', 'periode', 'choisi', 'plat', 'categorie')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->leftJoin('commande.platsChoisis', 'choisi')
            ->leftJoin('choisi.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie')
            ->where('commande.utilisateur = :utilisateur')
            ->andWhere('commande.statut = :brouillon')
            ->andWhere(self::REPAS_A_VENIR)
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->setParameter('aujourdhui', $maintenant, Types::DATE_IMMUTABLE)
            ->setParameter('heure', $maintenant, Types::TIME_IMMUTABLE)
            ->orderBy('repas.date')
            ->addOrderBy('periode.heureDebut')
            ->addOrderBy('periode.position')
            ->addOrderBy('repas.id')
            ->getQuery()
            ->getResult();

        if ([] !== $brouillons) {
            // Plats proposés (catégories obligatoires de RG-8) et établissements (RG-3) des repas, en une requête.
            $this->getEntityManager()->createQueryBuilder()
                ->select('repas', 'propose', 'platPropose', 'categoriePropose', 'etablissement')
                ->from(Repas::class, 'repas')
                ->leftJoin('repas.platsProposes', 'propose')
                ->leftJoin('propose.plat', 'platPropose')
                ->leftJoin('platPropose.categorie', 'categoriePropose')
                ->leftJoin('repas.etablissements', 'etablissement')
                ->where('repas IN (:repas)')
                ->setParameter('repas', array_map(static fn (Commande $c): Repas => $c->getRepas(), $brouillons))
                ->getQuery()
                ->getResult();
        }

        return $brouillons;
    }

    /**
     * Confirmation du panier (F4.4) : les commandes validées de l'utilisateur parmi ces identifiants, avec le repas, sa
     * période et les plats choisis, en une requête, dans l'ordre des repas.
     *
     * @param list<int> $identifiants
     *
     * @return list<Commande>
     */
    public function trouverValideesDe(Utilisateur $utilisateur, array $identifiants): array
    {
        if ([] === $identifiants) {
            return [];
        }

        /** @var list<Commande> $commandes */
        $commandes = $this->createQueryBuilder('commande')
            ->addSelect('repas', 'periode', 'choisi', 'plat', 'categorie')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->leftJoin('commande.platsChoisis', 'choisi')
            ->leftJoin('choisi.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie')
            ->where('commande.utilisateur = :utilisateur')
            ->andWhere('commande.statut = :validee')
            ->andWhere('commande.id IN (:identifiants)')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('identifiants', $identifiants)
            ->orderBy('repas.date')
            ->addOrderBy('periode.heureDebut')
            ->addOrderBy('periode.position')
            ->addOrderBy('repas.id')
            ->getQuery()
            ->getResult();

        return $commandes;
    }

    /**
     * En-tête client (F4.4, « Ma commande ») : nombre de brouillons de l'utilisateur encore validables (RG-3 : repas
     * publié, proposé à son établissement, date limite non atteinte ; période active, RG-19), en une requête.
     */
    public function compterBrouillonsValidablesDe(Utilisateur $utilisateur, \DateTimeImmutable $maintenant): int
    {
        if (null === $utilisateur->getEtablissement()) {
            return 0;
        }

        return (int) $this->createQueryBuilder('commande')
            ->select('COUNT(commande.id)')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->where('commande.utilisateur = :utilisateur')
            ->andWhere('commande.statut = :brouillon')
            ->andWhere('repas.publie = true')
            ->andWhere('periode.actif = true')
            ->andWhere('repas.dateLimite > :maintenant')
            ->andWhere(':etablissement MEMBER OF repas.etablissements')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->setParameter('maintenant', $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU)), Types::DATETIME_IMMUTABLE)
            ->setParameter('etablissement', $utilisateur->getEtablissement())
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Accueil client (F4.1) : charge en une requête les plats choisis d'une commande, avec leurs fiches et catégories. */
    public function chargerPlatsChoisis(Commande $commande): void
    {
        $this->createQueryBuilder('commande')
            ->addSelect('choisi', 'plat', 'categorie')
            ->leftJoin('commande.platsChoisis', 'choisi')
            ->leftJoin('choisi.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie')
            ->where('commande = :commande')
            ->setParameter('commande', $commande)
            ->getQuery()
            ->getResult();
    }

    /**
     * Accueil client (F4.1, bandeau « Cette semaine ») : commandes non annulées de l'utilisateur pour des repas entre
     * deux dates incluses, en une requête.
     *
     * @return list<Commande>
     */
    public function trouverDeLUtilisateurEntre(Utilisateur $utilisateur, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        /** @var list<Commande> $commandes */
        $commandes = $this->createQueryBuilder('commande')
            ->join('commande.repas', 'repas')
            ->where('commande.utilisateur = :utilisateur')
            ->andWhere('commande.statut <> :annulee')
            ->andWhere('repas.date BETWEEN :du AND :au')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('annulee', StatutCommande::Annulee)
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $commandes;
    }

    /**
     * « Mes commandes » (F4.5) : le nombre de commandes de chaque onglet, et le nombre de repas servis (commandes
     * validées dont le repas a commencé) depuis cette date, en une requête. Un repas a commencé à sa date et à l'heure de
     * début de sa période (heure de Paris).
     *
     * @return array{a-venir: int, passees: int, annulees: int, servis: int}
     */
    public function compterParOngletDe(Utilisateur $utilisateur, \DateTimeImmutable $maintenant, \DateTimeImmutable $servisDepuis): array
    {
        $maintenant = $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $aVenir = self::REPAS_A_VENIR;

        /** @var array{a_venir: string|int|null, passees: string|int|null, annulees: string|int|null, servis: string|int|null} $ligne */
        $ligne = $this->createQueryBuilder('commande')
            ->select(
                "SUM(CASE WHEN commande.statut <> :annulee AND ($aVenir) THEN 1 ELSE 0 END) AS a_venir",
                "SUM(CASE WHEN commande.statut <> :annulee AND NOT ($aVenir) THEN 1 ELSE 0 END) AS passees",
                'SUM(CASE WHEN commande.statut = :annulee THEN 1 ELSE 0 END) AS annulees',
                "SUM(CASE WHEN commande.statut = :validee AND NOT ($aVenir) AND repas.date >= :depuis THEN 1 ELSE 0 END) AS servis",
            )
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->where('commande.utilisateur = :utilisateur')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('annulee', StatutCommande::Annulee)
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('aujourdhui', $maintenant, Types::DATE_IMMUTABLE)
            ->setParameter('heure', $maintenant, Types::TIME_IMMUTABLE)
            ->setParameter('depuis', $servisDepuis, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleResult();

        return [
            OngletCommandes::AVenir->value => (int) $ligne['a_venir'],
            OngletCommandes::Passees->value => (int) $ligne['passees'],
            OngletCommandes::Annulees->value => (int) $ligne['annulees'],
            'servis' => (int) $ligne['servis'],
        ];
    }

    /**
     * « Mes commandes » (F4.5) : les commandes d'un onglet, avec le repas, sa période, ses établissements, les plats
     * choisis, leurs fiches et catégories (sans N+1). « À venir » dans l'ordre des repas, les autres onglets du plus
     * récent au plus ancien. Sans nombre, toutes les commandes de l'onglet.
     *
     * @return list<Commande>
     */
    public function trouverParOngletDe(Utilisateur $utilisateur, OngletCommandes $onglet, \DateTimeImmutable $maintenant, ?int $nombre = null, int $decalage = 0): array
    {
        $maintenant = $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $sens = OngletCommandes::AVenir === $onglet ? 'ASC' : 'DESC';

        $requete = $this->createQueryBuilder('commande')
            ->addSelect('repas', 'periode', 'etablissement', 'choisi', 'plat', 'categorie')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->leftJoin('repas.etablissements', 'etablissement')
            ->leftJoin('commande.platsChoisis', 'choisi')
            ->leftJoin('choisi.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie')
            ->where('commande.utilisateur = :utilisateur')
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('annulee', StatutCommande::Annulee)
            ->orderBy('repas.date', $sens)
            ->addOrderBy('periode.heureDebut', $sens)
            ->addOrderBy('periode.position', $sens)
            ->addOrderBy('commande.id', $sens);

        if (OngletCommandes::Annulees === $onglet) {
            $requete->andWhere('commande.statut = :annulee');
        } else {
            $requete->andWhere('commande.statut <> :annulee')
                ->andWhere(OngletCommandes::AVenir === $onglet ? self::REPAS_A_VENIR : 'NOT ('.self::REPAS_A_VENIR.')')
                ->setParameter('aujourdhui', $maintenant, Types::DATE_IMMUTABLE)
                ->setParameter('heure', $maintenant, Types::TIME_IMMUTABLE);
        }

        if (null === $nombre) {
            /** @var list<Commande> $commandes */
            $commandes = $requete->getQuery()->getResult();

            return $commandes;
        }

        // Les collections jointes faussent une limite SQL : le Paginator choisit d'abord les commandes de la page.
        $requete->setFirstResult($decalage)->setMaxResults($nombre);

        return array_values(iterator_to_array(new Paginator($requete->getQuery(), fetchJoinCollection: true)));
    }

    /**
     * « Mes commandes » (F4.5, détail) : une commande de l'utilisateur, avec le repas, sa période, ses établissements,
     * les plats choisis, leurs fiches et catégories, en une requête ; null si elle n'existe pas ou n'est pas à lui
     * (RG-10).
     */
    public function trouverUneDe(Utilisateur $utilisateur, int $id): ?Commande
    {
        /** @var Commande|null $commande */
        $commande = $this->requeteDetaillee()
            ->where('commande.id = :id')
            ->andWhere('commande.utilisateur = :utilisateur')
            ->setParameter('id', $id)
            ->setParameter('utilisateur', $utilisateur)
            ->getQuery()
            ->getOneOrNullResult();

        return $commande;
    }

    /**
     * Liste des commandes de la gestion (F5.1, détail) : une commande, quel qu'en soit le convive, avec lui, le repas, sa
     * période, ses établissements, les plats choisis, leurs fiches et catégories, en une requête ; null si elle n'existe
     * pas.
     */
    public function trouverPourLaGestion(int $id): ?Commande
    {
        /** @var Commande|null $commande */
        $commande = $this->requeteDetaillee()
            ->addSelect('utilisateur')
            ->join('commande.utilisateur', 'utilisateur')
            ->where('commande.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $commande;
    }

    /**
     * Synthèse de production (F5.2) : les commandes **validées** (RG-11) des repas de ce jour, d'une période ou de toutes,
     * d'un établissement de commande (RG-6) ou de tous, avec le convive, l'établissement de la commande, le repas, sa
     * période, ses établissements, les plats choisis, leurs fiches et catégories (sans N+1). Triées par période (heure,
     * position), puis par convive (nom, prénom).
     *
     * @return list<Commande>
     */
    public function trouverValideesPourLaProduction(\DateTimeImmutable $jour, ?int $periode = null, ?int $etablissement = null): array
    {
        $requete = $this->requeteDetaillee()
            ->addSelect('utilisateur', 'etablissementCommande')
            ->join('commande.utilisateur', 'utilisateur')
            ->join('commande.etablissement', 'etablissementCommande')
            ->where('commande.statut = :validee')
            ->andWhere('repas.date = :jour')
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('jour', $jour->setTimezone(new \DateTimeZone(Kernel::FUSEAU)), Types::DATE_IMMUTABLE)
            ->orderBy('periode.heureDebut')
            ->addOrderBy('periode.position')
            ->addOrderBy('periode.id')
            ->addOrderBy('utilisateur.nom')
            ->addOrderBy('utilisateur.prenom')
            ->addOrderBy('commande.id');
        if (null !== $periode) {
            $requete->andWhere('repas.periode = :periode')->setParameter('periode', $periode);
        }
        if (null !== $etablissement) {
            $requete->andWhere('commande.etablissement = :etablissementFiltre')->setParameter('etablissementFiltre', $etablissement);
        }

        /** @var list<Commande> $commandes */
        $commandes = $requete->getQuery()->getResult();

        return $commandes;
    }

    /**
     * Liste des commandes de la gestion (F5.1) : une page des commandes des repas de la semaine qui commence à ce lundi,
     * selon les filtres, avec le convive, l'établissement de la commande, le repas, sa période, ses établissements, les
     * plats choisis, leurs fiches et catégories (sans N+1). Triées par repas (date, période), puis par convive (nom,
     * prénom).
     *
     * @return list<Commande>
     */
    public function rechercherPourLaGestion(FiltreCommandes $filtre, \DateTimeImmutable $lundi, int $nombre, int $decalage = 0): array
    {
        $requete = $this->requeteListeGestion($filtre, $lundi)
            ->setFirstResult($decalage)
            ->setMaxResults($nombre);

        // Les collections jointes faussent une limite SQL : le Paginator choisit d'abord les commandes de la page.
        return array_values(iterator_to_array(new Paginator($requete->getQuery(), fetchJoinCollection: true)));
    }

    /**
     * Export CSV de la liste des commandes (F5.3) : toutes les commandes de la semaine selon les filtres, statut compris
     * (décision de F5.3), sans pagination, dans l'ordre et avec les associations de rechercherPourLaGestion(), en une
     * requête.
     *
     * @return list<Commande>
     */
    public function rechercherToutesPourLaGestion(FiltreCommandes $filtre, \DateTimeImmutable $lundi): array
    {
        /** @var list<Commande> $commandes */
        $commandes = $this->requeteListeGestion($filtre, $lundi)->getQuery()->getResult();

        return $commandes;
    }

    /** Commandes de la semaine selon les filtres de la liste de la gestion (F5.1), détaillées et triées. */
    private function requeteListeGestion(FiltreCommandes $filtre, \DateTimeImmutable $lundi): QueryBuilder
    {
        $requete = $this->requeteDetaillee()
            ->addSelect('utilisateur', 'etablissementCommande')
            ->join('commande.utilisateur', 'utilisateur')
            ->join('commande.etablissement', 'etablissementCommande')
            ->orderBy('repas.date')
            ->addOrderBy('periode.heureDebut')
            ->addOrderBy('periode.position')
            ->addOrderBy('utilisateur.nom')
            ->addOrderBy('utilisateur.prenom')
            ->addOrderBy('commande.id');
        $this->filtrerPourLaGestion($requete, $filtre, $lundi);
        if (null !== $filtre->statut) {
            $requete->andWhere('commande.statut = :statut')->setParameter('statut', $filtre->statut);
        }

        return $requete;
    }

    /**
     * Liste des commandes de la gestion (F5.1) : nombre de commandes de la semaine selon les filtres, par statut (onglets
     * et pagination), en une requête. Le filtre de statut n'y est pas appliqué.
     *
     * @return array{brouillon: int, validee: int, annulee: int}
     */
    public function compterParStatutPourLaGestion(FiltreCommandes $filtre, \DateTimeImmutable $lundi): array
    {
        $requete = $this->createQueryBuilder('commande')
            ->select('commande.statut AS statut', 'COUNT(commande.id) AS nombre')
            ->join('commande.repas', 'repas')
            ->join('commande.utilisateur', 'utilisateur')
            ->groupBy('commande.statut');
        $this->filtrerPourLaGestion($requete, $filtre, $lundi);

        $compteurs = [StatutCommande::Brouillon->value => 0, StatutCommande::Validee->value => 0, StatutCommande::Annulee->value => 0];
        /** @var list<array{statut: StatutCommande, nombre: int|string}> $lignes */
        $lignes = $requete->getQuery()->getResult();
        foreach ($lignes as $ligne) {
            $compteurs[$ligne['statut']->value] = (int) $ligne['nombre'];
        }

        return $compteurs;
    }

    /**
     * Filtres de la liste de la gestion (F5.1) : repas de la semaine qui commence à ce lundi ; période ; établissement
     * de la commande (RG-6) ; numéro de commande, ou bien convive (« prénom nom » ou « nom prénom ») ou intitulé d'un plat
     * choisi.
     * Alias attendus : commande, repas, utilisateur.
     */
    private function filtrerPourLaGestion(QueryBuilder $requete, FiltreCommandes $filtre, \DateTimeImmutable $lundi): void
    {
        $lundi = $lundi->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $requete->andWhere('repas.date BETWEEN :lundi AND :dimanche')
            ->setParameter('lundi', $lundi, Types::DATE_IMMUTABLE)
            ->setParameter('dimanche', $lundi->modify('+6 days'), Types::DATE_IMMUTABLE);

        if (null !== $filtre->periode) {
            $requete->andWhere('repas.periode = :periode')->setParameter('periode', (int) $filtre->periode);
        }
        if (null !== $filtre->etablissement) {
            $requete->andWhere('commande.etablissement = :etablissementFiltre')->setParameter('etablissementFiltre', (int) $filtre->etablissement);
        }

        $texte = $filtre->getTexteRecherche();
        $numero = $filtre->getNumeroRecherche();
        if (null !== $numero) {
            // Un numéro cherche la commande de ce numéro seulement (pas les plats ou les noms qui contiennent ces chiffres).
            $requete->andWhere('commande.id = :numero')->setParameter('numero', $numero);
        } elseif (null !== $texte) {
            // Plats cherchés par sous-requête : une condition sur la jointure ne chargerait que les plats trouvés.
            $requete->andWhere(
                "CONCAT(utilisateur.prenom, ' ', utilisateur.nom) LIKE :texte"
                ." OR CONCAT(utilisateur.nom, ' ', utilisateur.prenom) LIKE :texte"
                .' OR commande.id IN (SELECT commandeAvecPlat.id FROM '.Commande::class.' commandeAvecPlat'
                .' JOIN commandeAvecPlat.platsChoisis proposeCherche JOIN proposeCherche.plat platCherche'
                .' WHERE platCherche.libelle LIKE :texte)',
            )->setParameter('texte', '%'.addcslashes($texte, '%_\\').'%');
        }
    }

    /**
     * Commande avec le repas, sa période, ses établissements, les plats choisis, leurs fiches et catégories (détail et
     * listes, sans N+1).
     */
    private function requeteDetaillee(): QueryBuilder
    {
        return $this->createQueryBuilder('commande')
            ->addSelect('repas', 'periode', 'etablissement', 'choisi', 'plat', 'categorie')
            ->join('commande.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->leftJoin('repas.etablissements', 'etablissement')
            ->leftJoin('commande.platsChoisis', 'choisi')
            ->leftJoin('choisi.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie');
    }

    /**
     * Supprime toutes les commandes de cet utilisateur, en une requête (suppression du compte, F2.7) : la clé étrangère
     * commande.utilisateur_id empêche sinon de supprimer le compte. Les plats choisis (commande_plat_repas) suivent par
     * ON DELETE CASCADE.
     *
     * @return int nombre de commandes supprimées
     */
    public function supprimerDeLUtilisateur(Utilisateur $utilisateur): int
    {
        /** @var int $nombre */
        $nombre = $this->createQueryBuilder('commande')
            ->delete()
            ->where('commande.utilisateur = :utilisateur')
            ->setParameter('utilisateur', $utilisateur)
            ->getQuery()
            ->execute();

        return $nombre;
    }
}
