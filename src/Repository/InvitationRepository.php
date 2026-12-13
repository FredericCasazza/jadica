<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Invitation;
use App\Entity\Utilisateur;
use App\Security\EmpreinteJeton;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invitation>
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    /** RG-17 : l'invitation dont le jeton a cette empreinte (seule l'empreinte est en base), qu'elle soit valable ou non. */
    public function trouverParJeton(string $jeton): ?Invitation
    {
        return $this->findOneBy(['jeton' => EmpreinteJeton::calculer($jeton)]);
    }

    /**
     * Invitations de cette adresse qui n'ont pas servi, à remplacer par une nouvelle (F2.5).
     *
     * @return list<Invitation>
     */
    public function trouverNonUtilisees(string $email): array
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.email = :email')
            ->andWhere('i.dateUtilisation IS NULL')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getResult();
    }

    /**
     * Invitations en attente, à afficher avec un bouton « Renvoyer » (F2.5) : la plus récente de chaque adresse, si elle
     * n'a pas servi et qu'aucun compte n'existe avec cette adresse ; valables ou expirées. Plus récentes d'abord,
     * établissement chargé dans la même requête.
     *
     * @return list<Invitation>
     */
    public function trouverEnAttente(): array
    {
        $plusRecente = $this->getEntityManager()->createQueryBuilder()
            ->select('i2.id')
            ->from(Invitation::class, 'i2')
            ->where('i2.email = i.email')
            ->andWhere('i2.id > i.id');
        $compte = $this->getEntityManager()->createQueryBuilder()
            ->select('u.id')
            ->from(Utilisateur::class, 'u')
            ->where('u.email = i.email');

        return $this->createQueryBuilder('i')
            ->addSelect('e')
            ->leftJoin('i.etablissement', 'e')
            ->andWhere('i.dateUtilisation IS NULL')
            ->andWhere('NOT EXISTS ('.$plusRecente->getDQL().')')
            ->andWhere('NOT EXISTS ('.$compte->getDQL().')')
            ->orderBy('i.dateCreation', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** Nombre d'invitations, utilisées ou non, expirées avant cet instant (F6.4, simulation de la purge). */
    public function compterExpireesAvant(\DateTimeImmutable $instant): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.dateExpiration < :instant')
            ->setParameter('instant', $instant, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Supprime les invitations, utilisées ou non, expirées avant cet instant (F6.4), en une requête. */
    public function supprimerExpireesAvant(\DateTimeImmutable $instant): int
    {
        /** @var int $nombre */
        $nombre = $this->createQueryBuilder('i')
            ->delete()
            ->where('i.dateExpiration < :instant')
            ->setParameter('instant', $instant, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        return $nombre;
    }
}
