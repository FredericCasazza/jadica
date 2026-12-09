<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Security\EmpreinteJeton;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Utilisateur::class);
    }

    public function trouverParEmail(string $email): ?Utilisateur
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    /** RG-16 : le compte dont le jeton de réinitialisation a cette empreinte (seule l'empreinte est en base). */
    public function trouverParJetonReinitialisation(string $jeton): ?Utilisateur
    {
        return $this->findOneBy(['jetonReinitialisation' => EmpreinteJeton::calculer($jeton)]);
    }

    /**
     * Destinataires d'une notification de ce type (§9) : comptes actifs qui ont l'un des rôles du type et qui
     * reçoivent ce type (Utilisateur::notificationsActivees). Rôles et préférences sont des listes JSON de chaînes.
     *
     * @return list<Utilisateur>
     */
    public function trouverDestinatairesNotification(TypeNotification $type): array
    {
        $requete = $this->createQueryBuilder('utilisateur')
            ->where('utilisateur.actif = true')
            ->andWhere('utilisateur.notificationsActivees LIKE :type')
            ->setParameter('type', '%'.json_encode($type->value).'%', Types::STRING)
            ->orderBy('utilisateur.id');

        $roles = $requete->expr()->orX();
        foreach ($type->rolesDestinataires() as $indice => $role) {
            $roles->add('utilisateur.roles LIKE :role'.$indice);
            $requete->setParameter('role'.$indice, '%'.json_encode($role).'%', Types::STRING);
        }

        return $requete->andWhere($roles)->getQuery()->getResult();
    }

    /** Nombre de comptes actifs qui ont le rôle administrateur (le dernier ne peut pas supprimer son compte, F2.7). */
    public function compterAdministrateursActifs(): int
    {
        return (int) $this->createQueryBuilder('utilisateur')
            ->select('COUNT(utilisateur.id)')
            ->where('utilisateur.actif = true')
            ->andWhere('utilisateur.roles LIKE :role')
            ->setParameter('role', '%'.json_encode(Utilisateur::ROLE_ADMIN).'%', Types::STRING)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function enregistrer(Utilisateur $utilisateur): void
    {
        $this->getEntityManager()->persist($utilisateur);
        $this->getEntityManager()->flush();
    }

    /**
     * Appelée par Symfony à la connexion quand l'algorithme de hash a changé :
     * les mots de passe repris de l'ancienne application sont ainsi re-hashés au fil des connexions.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $utilisateur, string $nouveauHash): void
    {
        if (!$utilisateur instanceof Utilisateur) {
            throw new UnsupportedUserException(\sprintf('Type d\'utilisateur non pris en charge : "%s".', $utilisateur::class));
        }

        $utilisateur->setMotDePasse($nouveauHash);
        $this->getEntityManager()->flush();
    }
}
