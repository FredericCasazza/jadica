<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DemandeClient;
use App\Entity\Utilisateur;
use App\Enum\StatutDemande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DemandeClient>
 */
class DemandeClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DemandeClient::class);
    }

    /** RG-14 : la demande en attente de cet utilisateur, s'il en a une. */
    public function trouverEnAttente(Utilisateur $utilisateur): ?DemandeClient
    {
        return $this->findOneBy(['utilisateur' => $utilisateur, 'statut' => StatutDemande::EnAttente]);
    }

    /** La demande la plus récente de cet utilisateur, quel que soit son statut (« Mon compte »). */
    public function trouverDerniere(Utilisateur $utilisateur): ?DemandeClient
    {
        return $this->createQueryBuilder('demande')
            ->addSelect('etablissement')
            ->join('demande.etablissement', 'etablissement')
            ->where('demande.utilisateur = :utilisateur')
            ->setParameter('utilisateur', $utilisateur)
            ->orderBy('demande.dateCreation', 'DESC')
            ->addOrderBy('demande.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
