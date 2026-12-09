<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Etablissement;
use App\Entity\Invitation;
use App\Entity\Utilisateur;
use App\Validator\AdresseNonInscrite;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Saisie de l'administrateur qui invite quelqu'un (F2.5, InvitationType) ; le service Invitations en fait une
 * Invitation. Mêmes contraintes que l'entité, plus une adresse qui n'a pas encore de compte.
 */
final class NouvelleInvitation
{
    #[Assert\NotBlank(message: 'invitation.prenom_obligatoire')]
    #[Assert\Length(max: 60)]
    public string $prenom = '';

    #[Assert\NotBlank(message: 'invitation.nom_obligatoire')]
    #[Assert\Length(max: 60)]
    public string $nom = '';

    #[Assert\NotBlank(message: 'invitation.email_obligatoire')]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    #[AdresseNonInscrite]
    public string $email = '';

    #[Assert\NotBlank]
    #[Assert\Choice(choices: Invitation::ROLES)]
    public string $role = Utilisateur::ROLE_CLIENT;

    /** Obligatoire pour un client, facultatif pour un chef ou un administrateur. */
    public ?Etablissement $etablissement = null;

    #[Assert\Callback]
    public function verifierEtablissementDuClient(ExecutionContextInterface $contexte): void
    {
        if (Utilisateur::ROLE_CLIENT === $this->role && null === $this->etablissement) {
            $contexte->buildViolation('invitation.etablissement_obligatoire')->atPath('etablissement')->addViolation();
        }
    }
}
