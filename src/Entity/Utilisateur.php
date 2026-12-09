<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UtilisateurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\Table(name: 'utilisateur')]
#[UniqueEntity(fields: ['email'], message: 'utilisateur.email_deja_utilise')]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** Rôle de base, attribué à tout compte. */
    public const string ROLE_UTILISATEUR = 'ROLE_UTILISATEUR';
    public const string ROLE_CLIENT = 'ROLE_CLIENT';
    public const string ROLE_CHEF = 'ROLE_CHEF';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email = '';

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    private string $nom = '';

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    private string $prenom = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(name: 'mot_de_passe')]
    private string $motDePasse = '';

    /** Établissement du client ; copié dans chacune de ses commandes à leur création (RG-6). */
    #[ORM\ManyToOne]
    private ?Etablissement $etablissement = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtablissement(): ?Etablissement
    {
        return $this->etablissement;
    }

    public function setEtablissement(?Etablissement $etablissement): static
    {
        $this->etablissement = $etablissement;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * Identifiant de connexion, exigé par Symfony.
     *
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('Un utilisateur doit avoir une adresse e-mail.');
        }

        return $this->email;
    }

    /**
     * Rôles exigés par Symfony : ROLE_UTILISATEUR est toujours présent.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, self::ROLE_UTILISATEUR]));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_unique($roles));

        return $this;
    }

    /** Mot de passe hashé, exigé par Symfony. */
    public function getPassword(): string
    {
        return $this->motDePasse;
    }

    public function setMotDePasse(string $motDePasseHashe): static
    {
        $this->motDePasse = $motDePasseHashe;

        return $this;
    }

    /**
     * Ne stocke jamais le hash du mot de passe dans la session : il est remplacé par son empreinte CRC32C.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $donnees = (array) $this;
        $donnees["\0".self::class."\0motDePasse"] = hash('crc32c', $this->motDePasse);

        return $donnees;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Rien à effacer : aucun mot de passe en clair n'est conservé.
    }
}
