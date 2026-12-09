<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Allergene;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Allergene>
 */
class AllergeneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Allergene::class);
    }

    /** Les 14 allergènes réglementaires, par ordre alphabétique (cases à cocher des formulaires). */
    public function requeteParLibelle(): QueryBuilder
    {
        return $this->createQueryBuilder('allergene')->orderBy('allergene.libelle');
    }
}
