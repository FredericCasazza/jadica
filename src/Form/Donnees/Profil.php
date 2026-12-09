<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Allergene;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Enum\TypeNotification;
use App\Validator\AdresseNonInscrite;
use App\Validator\SaisieDUnCompte;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Profil modifié dans « Mon compte » (F2.7, ProfilType) : identité, préférences alimentaires et notifications. Le
 * service MonCompte l'applique au compte une fois valide ; le compte gardé en session n'est jamais modifié par une
 * saisie invalide.
 *
 * Changer d'adresse e-mail demande le mot de passe actuel (groupe GROUPE_CHANGEMENT_EMAIL, décision de l'analyse).
 */
final class Profil implements SaisieDUnCompte
{
    public const string GROUPE_CHANGEMENT_EMAIL = 'changement_email';

    #[Assert\NotBlank(message: 'compte.prenom_obligatoire')]
    #[Assert\Length(max: 60)]
    public string $prenom;

    #[Assert\NotBlank(message: 'compte.nom_obligatoire')]
    #[Assert\Length(max: 60)]
    public string $nom;

    #[Assert\NotBlank(message: 'compte.email_obligatoire')]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    #[AdresseNonInscrite]
    public string $email;

    public Regime $regime;

    /** @var Collection<int, Allergene> */
    public Collection $allergenes;

    /** @var list<TypeNotification> types reçus, parmi ceux que le compte peut recevoir */
    public array $notifications;

    // L'une après l'autre : un champ vide n'affiche que « Saisissez… » (UserPassword refuse aussi le vide).
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'compte.mot_de_passe_actuel_obligatoire'),
        new UserPassword(message: 'compte.mot_de_passe_actuel_incorrect'),
    ], groups: [self::GROUPE_CHANGEMENT_EMAIL])]
    public ?string $motDePasseActuel = null;

    private function __construct(private readonly Utilisateur $compte)
    {
    }

    public static function depuis(Utilisateur $compte): self
    {
        $profil = new self($compte);
        $profil->prenom = $compte->getPrenom();
        $profil->nom = $compte->getNom();
        $profil->email = $compte->getEmail();
        $profil->regime = $compte->getRegime();
        $profil->allergenes = new ArrayCollection($compte->getAllergenesASignaler()->toArray());
        $profil->notifications = array_values(array_filter(
            $compte->getTypesNotificationRecevables(),
            $compte->isNotificationActivee(...),
        ));

        return $profil;
    }

    public function getCompte(): Utilisateur
    {
        return $this->compte;
    }

    public function isEmailModifie(): bool
    {
        return mb_strtolower(trim($this->email)) !== $this->compte->getEmail();
    }
}
