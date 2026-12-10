<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CategoriePlat;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Les catégories sont toujours rendues dans l'ordre de la composition : par position, puis par ordre de création
 * (CategoriePlat::comparerOrdre()).
 *
 * @extends ServiceEntityRepository<CategoriePlat>
 */
class CategoriePlatRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, CategoriePlat::class);
    }

    /**
     * RG-19 : catégories actives, dans l'ordre de la composition. Les fiches plats (F3.4) et la composition d'une
     * commande côté client (F4.3) les proposent dans cet ordre.
     */
    public function requeteActives(string $alias = 'categorie'): QueryBuilder
    {
        return $this->ordonner($this->createQueryBuilder($alias)->where($alias.'.actif = true'), $alias);
    }

    /**
     * RG-19, à la modification d'une fiche plat (F3.4) : les catégories actives, plus la catégorie actuelle du plat si
     * elle a été désactivée, pour qu'enregistrer la fiche ne l'en retire pas.
     */
    public function requeteActivesEt(?CategoriePlat $actuelle, string $alias = 'categorie'): QueryBuilder
    {
        $requete = $this->requeteActives($alias);

        return null === $actuelle ? $requete : $requete->orWhere($alias.' = :actuelle')->setParameter('actuelle', $actuelle);
    }

    /**
     * Liste de la gestion des catégories (F3.3) : toutes, actives ou non, dans l'ordre de la composition.
     *
     * @return list<CategoriePlat>
     */
    public function trouverToutes(): array
    {
        return $this->ordonner($this->createQueryBuilder('categorie'), 'categorie')->getQuery()->getResult();
    }

    /**
     * Position proposée pour une nouvelle catégorie : après la dernière (1 s'il n'y en a aucune), sans dépasser
     * CategoriePlat::POSITION_MAXIMUM (la valeur proposée doit rester acceptée).
     */
    public function positionSuivante(): int
    {
        return min(CategoriePlat::POSITION_MAXIMUM, 1 + (int) $this->createQueryBuilder('categorie')
            ->select('MAX(categorie.position)')
            ->getQuery()
            ->getSingleScalarResult());
    }

    private function ordonner(QueryBuilder $requete, string $alias): QueryBuilder
    {
        return $requete->orderBy($alias.'.position')->addOrderBy($alias.'.id');
    }
}
