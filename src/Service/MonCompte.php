<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Form\Donnees\Profil;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * « Mon compte » (F2.7) : l'utilisateur modifie son profil et son mot de passe ; la suppression de son compte est
 * faite par SuppressionCompte. Les saisies arrivent validées (formulaires), mot de passe actuel compris.
 */
final readonly class MonCompte
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hacheur,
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
}
