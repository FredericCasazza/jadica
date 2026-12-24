<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Kernel;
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

    /**
     * Planning (F3.8) : repas du lundi au dimanche (trouverEntre()).
     *
     * @return list<Repas>
     */
    public function trouverSemaine(\DateTimeImmutable $lundi, ?Etablissement $etablissement = null, bool $publies = false): array
    {
        return $this->trouverEntre($lundi, $lundi->modify('+6 days'), $etablissement, $publies);
    }

    /**
     * Repas entre deux dates incluses (semaine du planning, duplication F3.8 et F3.10), par date puis dans l'ordre des
     * périodes, avec leur période, leurs établissements, leurs plats proposés, les fiches et leurs catégories, en une
     * requête. Filtré, seulement les repas servis à cet établissement (tous leurs établissements restent chargés).
     * $publies : seulement les repas publiés (accueil et menus du client, F4.1 et F4.2).
     *
     * @return list<Repas>
     */
    public function trouverEntre(\DateTimeImmutable $du, \DateTimeImmutable $au, ?Etablissement $etablissement = null, bool $publies = false): array
    {
        $requete = $this->createQueryBuilder('repas')
            ->addSelect('periode', 'servi', 'propose', 'plat', 'categorie')
            ->join('repas.periode', 'periode')
            ->leftJoin('repas.etablissements', 'servi')
            ->leftJoin('repas.platsProposes', 'propose')
            ->leftJoin('propose.plat', 'plat')
            ->leftJoin('plat.categorie', 'categorie')
            ->where('repas.date BETWEEN :du AND :au')
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->orderBy('repas.date')
            ->addOrderBy('periode.position')
            ->addOrderBy('periode.id')
            ->addOrderBy('repas.id')
            ->addOrderBy('servi.libelle');
        if (null !== $etablissement) {
            $requete->andWhere(':etablissement MEMBER OF repas.etablissements')->setParameter('etablissement', $etablissement);
        }
        if ($publies) {
            $requete->andWhere('repas.publie = true');
        }

        /** @var list<Repas> $repas */
        $repas = $requete->getQuery()->getResult();

        return $repas;
    }

    /**
     * Duplication d'une semaine ou d'une plage (F3.8, F3.10) : établissements déjà servis entre deux dates incluses, par
     * date et période, en une requête.
     *
     * @return array<string, list<int>> identifiants d'établissements, par clé « Y-m-d|identifiant de période »
     */
    public function trouverOccupationsEntre(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        /** @var list<array{date: \DateTimeImmutable, periode: int|string, etablissement: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('repas')
            ->select('repas.date AS date', 'IDENTITY(repas.periode) AS periode', 'servi.id AS etablissement')
            ->join('repas.etablissements', 'servi')
            ->where('repas.date BETWEEN :du AND :au')
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        $occupations = [];
        foreach ($lignes as $ligne) {
            $occupations[self::cleCase($ligne['date'], (int) $ligne['periode'])][] = (int) $ligne['etablissement'];
        }

        return $occupations;
    }

    /** Clé d'une case du planning (date et période), commune à trouverOccupationsEntre() et à ses utilisateurs. */
    public static function cleCase(\DateTimeInterface $date, int $periode): string
    {
        return $date->format('Y-m-d').'|'.$periode;
    }

    /**
     * Accueil client (F4.1, « Prochaine clôture ») : le repas réservable (RG-3 : publié, date limite non atteinte,
     * proposé à cet établissement) dont la date limite tombe le plus tôt, et pour lequel l'utilisateur n'a pas de
     * commande en cours (une commande annulée ne compte pas). Un repas d'une période suspendue n'est pas montré au client
     * (RG-19, revue de F4.1). L'appelant vérifie que l'utilisateur est un client validé
     * (RepasVoter::CONSULTER).
     */
    public function trouverProchainACommander(Utilisateur $utilisateur, Etablissement $etablissement, \DateTimeImmutable $maintenant): ?Repas
    {
        /** @var Repas|null $repas */
        $repas = $this->createQueryBuilder('repas')
            ->addSelect('periode')
            ->join('repas.periode', 'periode')
            ->where('repas.publie = true')
            ->andWhere('periode.actif = true')
            ->andWhere('repas.dateLimite > :maintenant')
            ->andWhere(':etablissement MEMBER OF repas.etablissements')
            ->andWhere('NOT EXISTS (SELECT commande.id FROM '.Commande::class.' commande WHERE commande.repas = repas AND commande.utilisateur = :utilisateur AND commande.statut <> :annulee)')
            ->setParameter('maintenant', $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU)), Types::DATETIME_IMMUTABLE)
            ->setParameter('etablissement', $etablissement)
            ->setParameter('utilisateur', $utilisateur)
            ->setParameter('annulee', StatutCommande::Annulee)
            ->orderBy('repas.dateLimite')
            ->addOrderBy('repas.date')
            ->addOrderBy('periode.heureDebut')
            ->addOrderBy('repas.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $repas;
    }

    /**
     * Tableau de bord (F5.4, « Prochaines échéances ») : les repas publiés d'une période active (RG-19) dont la date
     * limite tombe après maintenant et au plus tard à cette échéance, avec leur période et leurs établissements, par date
     * limite. La fenêtre est courte (48 h) : la liste est bornée par les dates, sans limite SQL qui couperait les
     * établissements joints.
     *
     * @return list<Repas>
     */
    public function trouverCloturesEntre(\DateTimeImmutable $maintenant, \DateTimeImmutable $jusqua): array
    {
        $fuseau = new \DateTimeZone(Kernel::FUSEAU);

        /** @var list<Repas> $repas */
        $repas = $this->createQueryBuilder('repas')
            ->addSelect('periode', 'etablissement')
            ->join('repas.periode', 'periode')
            ->leftJoin('repas.etablissements', 'etablissement')
            ->where('repas.publie = true')
            ->andWhere('periode.actif = true')
            ->andWhere('repas.dateLimite > :maintenant')
            ->andWhere('repas.dateLimite <= :jusqua')
            ->setParameter('maintenant', $maintenant->setTimezone($fuseau), Types::DATETIME_IMMUTABLE)
            ->setParameter('jusqua', $jusqua->setTimezone($fuseau), Types::DATETIME_IMMUTABLE)
            ->orderBy('repas.dateLimite')
            ->addOrderBy('repas.date')
            ->addOrderBy('periode.heureDebut')
            ->addOrderBy('repas.id')
            ->addOrderBy('etablissement.libelle')
            ->getQuery()
            ->getResult();

        return $repas;
    }

    /**
     * Menus du client (F4.2, décision : « Semaine suivante » tant qu'il reste un menu plus loin) : un repas publié d'une
     * période active (RG-19), proposé à cet établissement, a-t-il lieu après cette date ?
     */
    public function existePublieApres(Etablissement $etablissement, \DateTimeImmutable $date): bool
    {
        return null !== $this->createQueryBuilder('repas')
            ->select('repas.id')
            ->join('repas.periode', 'periode')
            ->where('repas.publie = true')
            ->andWhere('periode.actif = true')
            ->andWhere('repas.date > :date')
            ->andWhere(':etablissement MEMBER OF repas.etablissements')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->setParameter('etablissement', $etablissement)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Planning (F3.8) : nombre de repas entre deux dates incluses, tous établissements confondus (la semaine précédente
     * a-t-elle des repas à dupliquer ? combien de brouillons « Publier la semaine » publiera-t-il ?) ; $publie : tous
     * les repas (nul), les publiés ou les brouillons.
     */
    public function compterEntre(\DateTimeImmutable $du, \DateTimeImmutable $au, ?bool $publie = null): int
    {
        $requete = $this->createQueryBuilder('repas')
            ->select('COUNT(repas.id)')
            ->where('repas.date BETWEEN :du AND :au')
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE);
        if (null !== $publie) {
            $requete->andWhere('repas.publie = :publie')->setParameter('publie', $publie);
        }

        return (int) $requete->getQuery()->getSingleScalarResult();
    }
}
