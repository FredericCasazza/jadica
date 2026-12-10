<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Form\Donnees\FiltreEtablissements;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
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
        return $this->requeteActifsOu(null === $actuel ? [] : [$actuel]);
    }

    /**
     * RG-19, plus ces établissements même désactivés (modification d'un repas, F3.7 : ceux qui le servent déjà restent
     * cochables, pour ne pas les retirer sans le vouloir).
     *
     * @param iterable<Etablissement> $actuels
     */
    public function requeteActifsOu(iterable $actuels): QueryBuilder
    {
        $requete = $this->requeteActifs();
        $actuels = [...$actuels];

        return [] === $actuels ? $requete : $requete->orWhere('etablissement IN (:actuels)')->setParameter('actuels', $actuels);
    }

    /**
     * Tous les établissements, actifs puis désactivés, chacun par ordre alphabétique (filtre de la liste des
     * utilisateurs : c'est une consultation, pas un choix de rattachement, RG-19 ne s'y applique pas).
     *
     * @return list<Etablissement>
     */
    public function trouverTous(): array
    {
        return $this->createQueryBuilder('etablissement')
            ->orderBy('etablissement.actif', 'DESC')
            ->addOrderBy('etablissement.libelle')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste de la gestion des établissements (F3.1), par libellé, avec le nombre de comptes rattachés (désactivés
     * compris), en une requête.
     *
     * @return list<array{etablissement: Etablissement, utilisateurs: int}>
     */
    public function rechercher(FiltreEtablissements $filtre, int $limite, int $decalage = 0): array
    {
        /** @var list<array{0: Etablissement, utilisateurs: int|string}> $lignes */
        $lignes = $this->requeteFiltree($filtre)
            ->leftJoin(Utilisateur::class, 'utilisateur', Join::WITH, 'utilisateur.etablissement = etablissement')
            ->addSelect('COUNT(utilisateur.id) AS utilisateurs')
            ->groupBy('etablissement.id')
            ->orderBy('etablissement.libelle')
            ->addOrderBy('etablissement.id')
            ->setMaxResults($limite)
            ->setFirstResult($decalage)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $ligne): array => ['etablissement' => $ligne[0], 'utilisateurs' => (int) $ligne['utilisateurs']], $lignes);
    }

    public function compterRecherche(FiltreEtablissements $filtre): int
    {
        return (int) $this->requeteFiltree($filtre)
            ->select('COUNT(etablissement.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterActifs(): int
    {
        return (int) $this->createQueryBuilder('etablissement')
            ->select('COUNT(etablissement.id)')
            ->where('etablissement.actif = true')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function requeteFiltree(FiltreEtablissements $filtre): QueryBuilder
    {
        $requete = $this->createQueryBuilder('etablissement');

        $texte = $filtre->getTexteRecherche();
        if (null !== $texte) {
            $requete->andWhere('etablissement.libelle LIKE :texte')->setParameter('texte', '%'.addcslashes($texte, '%_\\').'%');
        }
        if (null !== $filtre->statut) {
            $requete->andWhere('etablissement.actif = :actif')->setParameter('actif', FiltreEtablissements::ACTIFS === $filtre->statut);
        }

        return $requete;
    }
}
