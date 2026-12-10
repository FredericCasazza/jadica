<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Repas>
 */
class RepasRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Repas::class);
    }

    /**
     * Unicité (F3.5, F3.7) : parmi les établissements donnés, ceux qui ont déjà un repas à cette date et pour cette
     * période, par ordre alphabétique. Le repas exclu (celui qu'on modifie) n'est pas compté.
     *
     * @param iterable<Etablissement> $etablissements
     *
     * @return list<Etablissement>
     */
    public function trouverEtablissementsEnConflit(\DateTimeImmutable $date, Periode $periode, iterable $etablissements, ?Repas $exclu = null): array
    {
        $etablissements = [...$etablissements];
        if ([] === $etablissements) {
            return [];
        }

        $existants = $this->getEntityManager()->createQueryBuilder()
            ->select('autre.id')
            ->from(Repas::class, 'existant')
            ->join('existant.etablissements', 'autre')
            ->where('existant.date = :date')
            ->andWhere('existant.periode = :periode');
        if (null !== $exclu) {
            $existants->andWhere('existant <> :exclu');
        }

        $requete = $this->getEntityManager()->createQueryBuilder()
            ->select('etablissement')
            ->from(Etablissement::class, 'etablissement')
            ->where('etablissement IN (:etablissements)')
            ->andWhere('etablissement.id IN ('.$existants->getDQL().')')
            ->setParameter('etablissements', $etablissements)
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->setParameter('periode', $periode)
            ->orderBy('etablissement.libelle');
        if (null !== $exclu) {
            $requete->setParameter('exclu', $exclu);
        }

        /** @var list<Etablissement> $enConflit */
        $enConflit = $requete->getQuery()->getResult();

        return $enConflit;
    }

    /**
     * Fiche d'un repas (F3.5) : période, établissements, plats proposés, leurs fiches, catégories et allergènes, en une
     * requête.
     */
    public function trouverFiche(int $id): ?Repas
    {
        /** @var Repas|null $repas */
        $repas = $this->createQueryBuilder('repas')
            ->addSelect('periode', 'etablissement', 'propose', 'plat', 'categorie', 'allergene')
            ->join('repas.periode', 'periode')
            ->leftJoin('repas.etablissements', 'etablissement')
            ->leftJoin('repas.platsProposes', 'propose')
            ->leftJoin('propose.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie')
            ->leftJoin('plat.allergenes', 'allergene')
            ->where('repas.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $repas;
    }

    /**
     * Liste des repas à venir (F3.5, en attendant le planning de F3.8) : par date, puis dans l'ordre des périodes, avec
     * la période, les établissements, le nombre de plats proposés et le plat du jour. Trois requêtes, quelle que soit la
     * taille de la page (pas de N+1).
     *
     * @return list<array{repas: Repas, plats: int, platDuJour: Plat|null}>
     */
    public function rechercherAVenir(\DateTimeImmutable $depuis, int $limite, int $decalage = 0): array
    {
        /** @var list<array{0: Repas, plats: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('repas')
            ->addSelect('periode')
            ->addSelect('(SELECT COUNT(compte.id) FROM '.PlatRepas::class.' compte WHERE compte.repas = repas) AS plats')
            ->join('repas.periode', 'periode')
            ->where('repas.date >= :depuis')
            ->setParameter('depuis', $depuis, Types::DATE_IMMUTABLE)
            ->orderBy('repas.date')
            ->addOrderBy('periode.position')
            ->addOrderBy('periode.id')
            ->addOrderBy('repas.id')
            ->setMaxResults($limite)
            ->setFirstResult($decalage)
            ->getQuery()
            ->getResult();
        if ([] === $lignes) {
            return [];
        }

        $repas = array_map(static fn (array $ligne): Repas => $ligne[0], $lignes);

        // Établissements : une jointure de collection ne se pagine pas avec la liste, d'où une seconde requête.
        $this->createQueryBuilder('repas')
            ->select('repas', 'etablissement')
            ->leftJoin('repas.etablissements', 'etablissement')
            ->where('repas IN (:repas)')
            ->setParameter('repas', $repas)
            ->orderBy('etablissement.libelle')
            ->getQuery()
            ->getResult();

        /** @var list<PlatRepas> $platsDuJour */
        $platsDuJour = $this->getEntityManager()->createQueryBuilder()
            ->select('propose', 'plat')
            ->from(PlatRepas::class, 'propose')
            ->join('propose.plat', 'plat')
            ->where('propose.repas IN (:repas)')
            ->andWhere('propose.platDuJour = true')
            ->setParameter('repas', $repas)
            ->getQuery()
            ->getResult();
        $platDuJourParRepas = [];
        foreach ($platsDuJour as $propose) {
            $platDuJourParRepas[spl_object_id($propose->getRepas())] = $propose->getPlat();
        }

        return array_map(static fn (array $ligne): array => [
            'repas' => $ligne[0],
            'plats' => (int) $ligne['plats'],
            'platDuJour' => $platDuJourParRepas[spl_object_id($ligne[0])] ?? null,
        ], $lignes);
    }

    /**
     * Repas non publiés entre deux dates incluses (F3.6, « Publier la semaine » : du lundi, ou d'aujourd'hui pour la
     * semaine en cours, au dimanche), avec leurs plats proposés, en une requête.
     *
     * @return list<Repas>
     */
    public function trouverNonPubliesEntre(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        /** @var list<Repas> $repas */
        $repas = $this->createQueryBuilder('repas')
            ->addSelect('propose')
            ->leftJoin('repas.platsProposes', 'propose')
            ->where('repas.date BETWEEN :du AND :au')
            ->andWhere('repas.publie = false')
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->orderBy('repas.date')
            ->addOrderBy('repas.id')
            ->getQuery()
            ->getResult();

        return $repas;
    }

    public function compterAVenir(\DateTimeImmutable $depuis): int
    {
        return (int) $this->createQueryBuilder('repas')
            ->select('COUNT(repas.id)')
            ->where('repas.date >= :depuis')
            ->setParameter('depuis', $depuis, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
