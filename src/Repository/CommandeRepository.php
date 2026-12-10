<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Commande;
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
     * Commandes en cours d'un repas, par statut, en une requête (F3.6 : confirmation avant de dépublier). Les commandes
     * annulées ne comptent pas.
     *
     * @return array{validees: int, brouillons: int}
     */
    public function compterEnCoursDuRepas(Repas $repas): array
    {
        /** @var array{validees: int|string|null, brouillons: int|string|null} $compte */
        $compte = $this->createQueryBuilder('commande')
            ->select('SUM(CASE WHEN commande.statut = :validee THEN 1 ELSE 0 END) AS validees')
            ->addSelect('SUM(CASE WHEN commande.statut = :brouillon THEN 1 ELSE 0 END) AS brouillons')
            ->where('commande.repas = :repas')
            ->setParameter('repas', $repas)
            ->setParameter('validee', StatutCommande::Validee)
            ->setParameter('brouillon', StatutCommande::Brouillon)
            ->getQuery()
            ->getSingleResult();

        return ['validees' => (int) $compte['validees'], 'brouillons' => (int) $compte['brouillons']];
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
