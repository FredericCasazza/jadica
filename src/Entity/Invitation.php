<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InvitationRepository;
use App\Security\EmpreinteJeton;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Invitation envoyée par un administrateur : la personne invitée choisit son mot de passe et son compte est créé
 * avec le rôle et l'établissement prévus (F2.5). Valable 7 jours, une seule fois (RG-17).
 */
#[ORM\Entity(repositoryClass: InvitationRepository::class)]
#[ORM\Table(name: 'invitation')]
class Invitation
{
    /** RG-17 */
    public const string DUREE_VALIDITE = '+7 days';

    /** Rôles qu'une invitation peut donner. */
    public const array ROLES = [Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF, Utilisateur::ROLE_ADMIN];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    private string $prenom;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    private string $nom;

    /** Obligatoire pour une invitation de client. */
    #[ORM\ManyToOne]
    private ?Etablissement $etablissement;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::ROLES)]
    private string $role;

    /** Empreinte (EmpreinteJeton) du jeton envoyé par e-mail, jamais le jeton lui-même. */
    #[ORM\Column(length: 64, unique: true)]
    private string $jeton;

    #[ORM\Column]
    private \DateTimeImmutable $dateExpiration;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateUtilisation = null;

    /** Nul si l'administrateur qui l'a créée a été supprimé : l'invitation est conservée. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Utilisateur $creePar;

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    public function __construct(
        string $email,
        string $prenom,
        string $nom,
        string $role,
        ?Etablissement $etablissement,
        Utilisateur $creePar,
        string $jeton,
        \DateTimeImmutable $maintenant,
    ) {
        $this->email = mb_strtolower(trim($email));
        $this->prenom = trim($prenom);
        $this->nom = trim($nom);
        $this->role = $role;
        $this->etablissement = $etablissement;
        $this->creePar = $creePar;
        $this->jeton = EmpreinteJeton::calculer($jeton);
        $this->dateCreation = $maintenant;
        $this->dateExpiration = $maintenant->modify(self::DUREE_VALIDITE);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function getNomComplet(): string
    {
        return $this->prenom.' '.$this->nom;
    }

    public function getEtablissement(): ?Etablissement
    {
        return $this->etablissement;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    /** Clé de traduction du rôle prévu : role.client, role.chef ou role.admin. */
    public function getCleRole(): string
    {
        return 'role.'.strtolower(substr($this->role, \strlen('ROLE_')));
    }

    public function getDateExpiration(): \DateTimeImmutable
    {
        return $this->dateExpiration;
    }

    public function getDateUtilisation(): ?\DateTimeImmutable
    {
        return $this->dateUtilisation;
    }

    public function getCreePar(): ?Utilisateur
    {
        return $this->creePar;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function correspondAuJeton(string $jeton): bool
    {
        return hash_equals($this->jeton, EmpreinteJeton::calculer($jeton));
    }

    /** RG-17 : ni utilisée, ni expirée. */
    public function isUtilisable(\DateTimeImmutable $maintenant): bool
    {
        return null === $this->dateUtilisation && $maintenant < $this->dateExpiration;
    }

    /**
     * RG-17 : une invitation ne sert qu'une fois.
     *
     * @throws \LogicException si elle a déjà servi ou a expiré
     */
    public function marquerUtilisee(\DateTimeImmutable $maintenant): void
    {
        if (!$this->isUtilisable($maintenant)) {
            throw new \LogicException('Cette invitation a déjà servi ou a expiré.');
        }

        $this->dateUtilisation = $maintenant;
    }

    /**
     * Une nouvelle invitation remplace celle-ci (renvoi, F2.5) : elle expire à l'instant même ; la ligne est gardée.
     *
     * @throws \LogicException si elle a déjà servi
     */
    public function remplacer(\DateTimeImmutable $maintenant): void
    {
        if (null !== $this->dateUtilisation) {
            throw new \LogicException('Cette invitation a déjà servi.');
        }

        if ($maintenant < $this->dateExpiration) {
            $this->dateExpiration = $maintenant;
        }
    }

    #[Assert\Callback]
    public function verifierEtablissementDuClient(ExecutionContextInterface $contexte): void
    {
        if (Utilisateur::ROLE_CLIENT === $this->role && null === $this->etablissement) {
            $contexte->buildViolation('invitation.etablissement_obligatoire')->atPath('etablissement')->addViolation();
        }
    }
}
