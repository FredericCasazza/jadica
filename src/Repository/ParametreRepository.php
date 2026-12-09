<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Parametre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Parametre>
 */
class ParametreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Parametre::class);
    }

    /**
     * La ligne unique des paramètres, créée par la migration.
     *
     * @throws \LogicException si elle manque (migrations non jouées)
     */
    public function obtenir(): Parametre
    {
        return $this->findOneBy([], ['id' => 'ASC'])
            ?? throw new \LogicException('La ligne des paramètres est absente : jouer les migrations.');
    }
}
