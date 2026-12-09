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
}
