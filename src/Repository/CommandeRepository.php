<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\Utilisateur;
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
