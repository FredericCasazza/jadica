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

    /**
     * Demandes en attente, à traiter (F2.6) : les plus anciennes d'abord, utilisateur et établissement chargés dans la
     * même requête.
     *
     * @return list<DemandeClient>
     */
    public function trouverATraiter(): array
    {
        return $this->createQueryBuilder('demande')
            ->addSelect('utilisateur', 'etablissement')
            ->join('demande.utilisateur', 'utilisateur')
            ->join('demande.etablissement', 'etablissement')
            ->where('demande.statut = :statut')
            ->setParameter('statut', StatutDemande::EnAttente)
            ->orderBy('demande.dateCreation', 'ASC')
            ->addOrderBy('demande.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** Nombre de demandes en attente (barre latérale de la gestion, F2.6). */
    public function compterEnAttente(): int
    {
        return $this->count(['statut' => StatutDemande::EnAttente]);
    }

    public function compterTraitees(): int
    {
        return (int) $this->createQueryBuilder('demande')
            ->select('COUNT(demande.id)')
            ->where('demande.statut <> :statut')
            ->setParameter('statut', StatutDemande::EnAttente)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Historique des demandes traitées (F2.6), une page : les plus récemment traitées d'abord ; utilisateur,
     * établissement et administrateur chargés dans la même requête.
     *
     * @return list<DemandeClient>
     */
    public function trouverTraitees(int $limite, int $decalage): array
    {
        return $this->createQueryBuilder('demande')
            ->addSelect('utilisateur', 'etablissement', 'administrateur')
            ->join('demande.utilisateur', 'utilisateur')
            ->join('demande.etablissement', 'etablissement')
            ->leftJoin('demande.traiteePar', 'administrateur')
            ->where('demande.statut <> :statut')
            ->setParameter('statut', StatutDemande::EnAttente)
            ->orderBy('demande.dateTraitement', 'DESC')
            ->addOrderBy('demande.id', 'DESC')
            ->setMaxResults($limite)
            ->setFirstResult($decalage)
            ->getQuery()
            ->getResult();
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
