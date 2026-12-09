<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Exception\DernierAdministrateurException;
use App\Form\Donnees\Profil;
use App\Repository\CommandeRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * « Mon compte » (F2.7) : l'utilisateur modifie son profil et son mot de passe, ou supprime son compte avec ses
 * commandes. Les saisies arrivent validées (formulaires), mot de passe actuel compris.
 */
final readonly class MonCompte
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hacheur,
        private UtilisateurRepository $utilisateurs,
        private CommandeRepository $commandes,
    ) {
    }

    /**
     * Identité, préférences alimentaires (RG-20) et notifications reçues. Les types de notification que le compte ne
     * peut pas recevoir aujourd'hui (absents du formulaire) gardent leur réglage, pour le jour où il les recevra.
     */
    public function modifierProfil(Utilisateur $utilisateur, Profil $profil): void
    {
        $recevables = $utilisateur->getTypesNotificationRecevables();
        $autres = array_filter(
            $utilisateur->getNotificationsActivees(),
            static fn (TypeNotification $type): bool => !\in_array($type, $recevables, true),
        );

        $utilisateur
            ->setPrenom(trim($profil->prenom))
            ->setNom(trim($profil->nom))
            ->setEmail($profil->email)
            ->setRegime($profil->regime)
            ->setAllergenesASignaler($profil->allergenes)
            ->setNotificationsActivees([...$autres, ...$profil->notifications]);
        $this->entityManager->flush();
    }

    /** Un lien de réinitialisation encore valable (F2.4) ne sert plus : le mot de passe vient d'être choisi. */
    public function changerMotDePasse(Utilisateur $utilisateur, string $motDePasse): void
    {
        $utilisateur
            ->setMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse))
            ->consommerJetonReinitialisation();
        $this->entityManager->flush();
    }

    /** Le dernier administrateur actif ne peut pas supprimer son compte : plus personne ne pourrait gérer l'application. */
    public function peutSupprimer(Utilisateur $utilisateur): bool
    {
        return !$utilisateur->isActif()
            || !\in_array(Utilisateur::ROLE_ADMIN, $utilisateur->getRoles(), true)
            || $this->utilisateurs->compterAdministrateursActifs() > 1;
    }

    /**
     * Supprime le compte et ses commandes. Ses demandes et ses notifications partent avec lui (ON DELETE CASCADE) ; les
     * demandes qu'il a traitées et les invitations qu'il a créées sont conservées, sans auteur (ON DELETE SET NULL).
     *
     * @return int nombre de commandes supprimées
     *
     * @throws DernierAdministrateurException si c'est le dernier administrateur actif
     */
    public function supprimer(Utilisateur $utilisateur): int
    {
        if (!$this->peutSupprimer($utilisateur)) {
            throw new DernierAdministrateurException();
        }

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($utilisateur): int {
            $nombre = $this->commandes->supprimerDeLUtilisateur($utilisateur);
            $entityManager->remove($utilisateur);
            $entityManager->flush();

            return $nombre;
        });
    }
}
