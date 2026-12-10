<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Periode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Periode>
 */
class PeriodeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Periode::class);
    }

    /**
     * RG-19 : périodes actives, dans l'ordre d'affichage (choix d'une période dans les formulaires, à partir de F3.5).
     */
    public function requeteActives(string $alias = 'periode'): QueryBuilder
    {
        return $this->createQueryBuilder($alias)
            ->where($alias.'.actif = true')
            ->orderBy($alias.'.position')
            ->addOrderBy($alias.'.libelle');
    }

    /** RG-19, plus la période actuelle d'un repas même désactivée (modification d'un repas, F3.7). */
    public function requeteActivesEt(?Periode $actuelle, string $alias = 'periode'): QueryBuilder
    {
        $requete = $this->requeteActives($alias);

        return null === $actuelle ? $requete : $requete->orWhere($alias.' = :actuelle')->setParameter('actuelle', $actuelle);
    }

    /**
     * Liste de la gestion des périodes (F3.2) : toutes, actives ou non, dans l'ordre d'affichage.
     *
     * @return list<Periode>
     */
    public function trouverToutes(): array
    {
        return $this->createQueryBuilder('periode')
            ->orderBy('periode.position')
            ->addOrderBy('periode.libelle')
            ->addOrderBy('periode.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Position proposée pour une nouvelle période : après la dernière (1 s'il n'y en a aucune), sans dépasser
     * Periode::POSITION_MAXIMUM (la valeur proposée doit rester acceptée).
     */
    public function positionSuivante(): int
    {
        return min(Periode::POSITION_MAXIMUM, 1 + (int) $this->createQueryBuilder('periode')
            ->select('MAX(periode.position)')
            ->getQuery()
            ->getSingleScalarResult());
    }
}
