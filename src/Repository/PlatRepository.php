<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Form\Donnees\FiltrePlats;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Plat>
 */
class PlatRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Plat::class);
    }

    /**
     * Liste des fiches plats (F3.4), par libellé, avec la catégorie, les allergènes et le nombre de repas où le plat est
     * proposé : deux requêtes, quelle que soit la taille de la page (pas de N+1).
     *
     * @return list<array{plat: Plat, menus: int}>
     */
    public function rechercher(FiltrePlats $filtre, int $limite, int $decalage = 0): array
    {
        /** @var list<array{0: Plat, menus: int|string}> $lignes */
        $lignes = $this->requeteFiltree($filtre)
            ->addSelect('categorie')
            ->leftJoin(PlatRepas::class, 'propose', Join::WITH, 'propose.plat = plat')
            ->addSelect('COUNT(propose.id) AS menus')
            ->groupBy('plat.id')
            ->orderBy('plat.libelle')
            ->addOrderBy('plat.id')
            ->setMaxResults($limite)
            ->setFirstResult($decalage)
            ->getQuery()
            ->getResult();

        $plats = array_map(static fn (array $ligne): Plat => $ligne[0], $lignes);
        $this->chargerAllergenes($plats);

        return array_map(static fn (array $ligne): array => ['plat' => $ligne[0], 'menus' => (int) $ligne['menus']], $lignes);
    }

    public function compterRecherche(FiltrePlats $filtre): int
    {
        return (int) $this->requeteFiltree($filtre)
            ->select('COUNT(plat.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterActifs(): int
    {
        return $this->count(['actif' => true]);
    }

    /**
     * Plats qu'un administrateur peut proposer dans un nouveau repas (F3.5) : les actifs, par libellé. Un plat désactivé
     * n'y figure plus, mais reste dans les repas qui le proposent déjà (critère de F3.4).
     */
    public function requeteProposables(string $alias = 'plat'): QueryBuilder
    {
        return $this->createQueryBuilder($alias)
            ->where($alias.'.actif = true')
            ->orderBy($alias.'.libelle')
            ->addOrderBy($alias.'.id');
    }

    /**
     * Recherche d'un plat à proposer dans un repas (F3.5) : fiches actives de la catégorie, dont l'intitulé contient le
     * texte (sans tenir compte des majuscules ni des accents), pas encore proposées dans ce repas ; par intitulé.
     *
     * @return list<Plat>
     */
    public function rechercherProposables(Repas $repas, CategoriePlat $categorie, string $texte, int $limite): array
    {
        $requete = $this->requeteProposables()
            ->addSelect('allergene')
            ->leftJoin('plat.allergenes', 'allergene')
            ->andWhere('plat.categorie = :categorie')
            ->andWhere('NOT EXISTS (SELECT deja.id FROM '.PlatRepas::class.' deja WHERE deja.repas = :repas AND deja.plat = plat)')
            ->setParameter('categorie', $categorie)
            ->setParameter('repas', $repas);
        if ('' !== trim($texte)) {
            $requete->andWhere('plat.libelle LIKE :texte')->setParameter('texte', '%'.addcslashes(trim($texte), '%_\\').'%');
        }

        // Les allergènes sont joints : la limite porte sur les plats, d'où la sélection des identifiants d'abord.
        $identifiants = (clone $requete)->select('plat.id')->resetDQLPart('join')->setMaxResults($limite)->getQuery()->getSingleColumnResult();
        if ([] === $identifiants) {
            return [];
        }

        /** @var list<Plat> $plats */
        $plats = $requete->andWhere('plat.id IN (:identifiants)')->setParameter('identifiants', $identifiants)->getQuery()->getResult();

        return $plats;
    }

    /**
     * Plats par défaut d'une catégorie (F3.9), suspendus compris, par intitulé : panneau de la fiche catégorie.
     *
     * @return list<Plat>
     */
    public function trouverParDefaut(CategoriePlat $categorie): array
    {
        return $this->createQueryBuilder('plat')
            ->where('plat.categorie = :categorie')
            ->andWhere('plat.parDefaut = true')
            ->setParameter('categorie', $categorie)
            ->orderBy('plat.libelle')
            ->addOrderBy('plat.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche d'un plat à ajouter aux plats par défaut d'une catégorie (F3.9) : fiches actives de la catégorie, pas
     * encore par défaut, dont l'intitulé contient le texte (sans tenir compte des majuscules ni des accents).
     *
     * @return list<Plat>
     */
    public function rechercherParDefautPossibles(CategoriePlat $categorie, string $texte, int $limite): array
    {
        $requete = $this->requeteProposables()
            ->andWhere('plat.categorie = :categorie')
            ->andWhere('plat.parDefaut = false')
            ->setParameter('categorie', $categorie)
            ->setMaxResults($limite);
        if ('' !== trim($texte)) {
            $requete->andWhere('plat.libelle LIKE :texte')->setParameter('texte', '%'.addcslashes(trim($texte), '%_\\').'%');
        }

        return $requete->getQuery()->getResult();
    }

    /**
     * Plats proposés d'office dans un nouveau repas (F3.9) : les plats par défaut actifs des catégories actives
     * (RG-19), dans l'ordre de la composition puis par intitulé.
     *
     * @return list<Plat>
     */
    public function trouverParDefautProposables(): array
    {
        return $this->requeteProposables()
            ->join('plat.categorie', 'categorie')
            ->andWhere('categorie.actif = true')
            ->andWhere('plat.parDefaut = true')
            ->orderBy('categorie.position')
            ->addOrderBy('categorie.id')
            ->addOrderBy('plat.libelle')
            ->addOrderBy('plat.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Menus du client (F4.2, D-2) : ce plat, d'une catégorie active, est-il proposé dans un repas publié d'une période
     * active (RG-19, revue de F4.2), servi à cet établissement ? Sinon, sa fiche n'est pas montrée au client.
     */
    public function estProposeA(Plat $plat, Etablissement $etablissement): bool
    {
        return null !== $this->getEntityManager()->createQueryBuilder()
            ->select('propose.id')
            ->from(PlatRepas::class, 'propose')
            ->join('propose.repas', 'repas')
            ->join('repas.periode', 'periode')
            ->join('propose.plat', 'plat')
            ->join('plat.categorie', 'categorie')
            ->where('propose.plat = :plat')
            ->andWhere('repas.publie = true')
            ->andWhere('periode.actif = true')
            ->andWhere('categorie.actif = true')
            ->andWhere(':etablissement MEMBER OF repas.etablissements')
            ->setParameter('plat', $plat)
            ->setParameter('etablissement', $etablissement)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Charge en une requête les allergènes des plats donnés (une jointure de collection ne se pagine pas avec la liste ;
     * menus du client, F4.2 : elle multiplierait les lignes de la semaine).
     *
     * @param array<Plat> $plats
     */
    public function chargerAllergenes(array $plats): void
    {
        if ([] === $plats) {
            return;
        }

        $this->createQueryBuilder('plat')
            ->select('plat', 'allergene')
            ->leftJoin('plat.allergenes', 'allergene')
            ->where('plat IN (:plats)')
            ->setParameter('plats', $plats)
            ->getQuery()
            ->getResult();
    }

    private function requeteFiltree(FiltrePlats $filtre): QueryBuilder
    {
        $requete = $this->createQueryBuilder('plat')->join('plat.categorie', 'categorie');

        $texte = $filtre->getTexteRecherche();
        if (null !== $texte) {
            $requete->andWhere('plat.libelle LIKE :texte')->setParameter('texte', '%'.addcslashes($texte, '%_\\').'%');
        }
        if (null !== $filtre->categorie) {
            $requete->andWhere('categorie.id = :categorie')->setParameter('categorie', (int) $filtre->categorie);
        }
        if (null !== $filtre->label) {
            // Labels en JSON (["bio", "local"]) : on cherche la valeur entre guillemets.
            $requete->andWhere('plat.labels LIKE :label')->setParameter('label', '%"'.addcslashes($filtre->label->value, '%_\\').'"%');
        }
        if (null !== $filtre->allergene) {
            $requete->andWhere(':allergene MEMBER OF plat.allergenes')->setParameter('allergene', (int) $filtre->allergene);
        }
        if (null !== $filtre->statut) {
            $requete->andWhere('plat.actif = :actif')->setParameter('actif', FiltrePlats::ACTIFS === $filtre->statut);
        }

        return $requete;
    }
}
