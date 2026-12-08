<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
