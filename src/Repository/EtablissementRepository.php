<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Etablissement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Etablissement>
 */
class EtablissementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Etablissement::class);
    }

    /** RG-19 : établissements actifs, par ordre alphabétique (listes des formulaires). */
    public function requeteActifs(): QueryBuilder
    {
        return $this->createQueryBuilder('etablissement')
            ->where('etablissement.actif = true')
            ->orderBy('etablissement.libelle');
    }

    /**
     * RG-19, plus l'établissement actuel d'un compte même désactivé (fiche utilisateur, F2.8) : l'enregistrer sans
     * le changer ne doit pas lui retirer son rattachement.
     */
    public function requeteActifsEt(?Etablissement $actuel): QueryBuilder
    {
        $requete = $this->requeteActifs();

        return null === $actuel ? $requete : $requete->orWhere('etablissement = :actuel')->setParameter('actuel', $actuel);
    }

    /**
     * RG-19 : établissements actifs, par ordre alphabétique (filtres de listes).
     *
     * @return list<Etablissement>
     */
    public function trouverActifs(): array
    {
        return $this->requeteActifs()->getQuery()->getResult();
    }
}
