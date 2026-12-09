<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PlatRepas;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PlatRepas>
 */
class PlatRepasRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, PlatRepas::class);
    }
}
