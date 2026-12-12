<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Les requêtes de la cloche sont limitées aux notifications d'un destinataire ; seule la purge (F6.2) les prend toutes.
 *
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function compterNonLues(Utilisateur $destinataire): int
    {
        return $this->count(['destinataire' => $destinataire, 'lue' => false]);
    }

    public function compter(Utilisateur $destinataire): int
    {
        return $this->count(['destinataire' => $destinataire]);
    }

    /**
     * Les notifications du destinataire, des plus récentes aux plus anciennes.
     *
     * @return list<Notification>
     */
    public function trouverDernieres(Utilisateur $destinataire, int $nombre, int $decalage = 0): array
    {
        return $this->createQueryBuilder('notification')
            ->where('notification.destinataire = :destinataire')
            ->setParameter('destinataire', $destinataire)
            ->orderBy('notification.dateCreation', 'DESC')
            ->addOrderBy('notification.id', 'DESC')
            ->setFirstResult($decalage)
            ->setMaxResults($nombre)
            ->getQuery()
            ->getResult();
    }

    /** Marque comme lues, en une requête, toutes les notifications du destinataire ; renvoie leur nombre. */
    public function marquerToutesLues(Utilisateur $destinataire): int
    {
        return $this->createQueryBuilder('notification')
            ->update()
            ->set('notification.lue', 'true')
            ->where('notification.destinataire = :destinataire')
            ->andWhere('notification.lue = false')
            ->setParameter('destinataire', $destinataire)
            ->getQuery()
            ->execute();
    }

    /** Purge (F6.2) : nombre de notifications, lues ou non, de tous les destinataires, créées avant cet instant. */
    public function compterAvant(\DateTimeImmutable $instant): int
    {
        /** @var int|string $nombre */
        $nombre = $this->createQueryBuilder('notification')
            ->select('COUNT(notification.id)')
            ->where('notification.dateCreation < :instant')
            ->setParameter('instant', $instant, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $nombre;
    }

    /**
     * Purge (F6.2, décision de l'analyse) : supprime en une requête les notifications, lues ou non, de tous les
     * destinataires, créées avant cet instant ; leur lien mènerait souvent à une commande purgée.
     *
     * @return int nombre de notifications supprimées
     */
    public function supprimerAvant(\DateTimeImmutable $instant): int
    {
        /** @var int $nombre */
        $nombre = $this->createQueryBuilder('notification')
            ->delete()
            ->where('notification.dateCreation < :instant')
            ->setParameter('instant', $instant, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        return $nombre;
    }
}
