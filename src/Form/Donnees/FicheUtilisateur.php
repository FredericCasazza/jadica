<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Validator\AdresseNonInscrite;
use App\Validator\SaisieDUnCompte;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Fiche d'un utilisateur modifiée par un administrateur (F2.8, UtilisateurType) ; le service GestionUtilisateurs
 * l'applique au compte une fois valide. Établissement obligatoire pour un client, comme pour une invitation (F2.5).
 */
final class FicheUtilisateur implements SaisieDUnCompte
{
    #[Assert\NotBlank(message: 'utilisateur.prenom_obligatoire')]
    #[Assert\Length(max: 60)]
    public string $prenom;

    #[Assert\NotBlank(message: 'utilisateur.nom_obligatoire')]
    #[Assert\Length(max: 60)]
    public string $nom;

    #[Assert\NotBlank(message: 'utilisateur.email_obligatoire')]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    #[AdresseNonInscrite]
    public string $email;

    public RoleUtilisateur $role;

    public ?Etablissement $etablissement;

    public bool $actif;

    private function __construct(private readonly Utilisateur $compte)
    {
    }

    public static function depuis(Utilisateur $compte): self
    {
        $fiche = new self($compte);
        $fiche->prenom = $compte->getPrenom();
        $fiche->nom = $compte->getNom();
        $fiche->email = $compte->getEmail();
        $fiche->role = $compte->getRolePrincipal();
        $fiche->etablissement = $compte->getEtablissement();
        $fiche->actif = $compte->isActif();

        return $fiche;
    }

    public function getCompte(): Utilisateur
    {
        return $this->compte;
    }

    #[Assert\Callback]
    public function verifierEtablissementDuClient(ExecutionContextInterface $contexte): void
    {
        if (RoleUtilisateur::Client === $this->role && null === $this->etablissement) {
            $contexte->buildViolation('utilisateur.etablissement_obligatoire')->atPath('etablissement')->addViolation();
        }
    }
}
