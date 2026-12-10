<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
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
