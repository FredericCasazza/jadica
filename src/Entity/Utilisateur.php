<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Regime;
use App\Enum\RoleUtilisateur;
use App\Enum\TypeNotification;
use App\Repository\UtilisateurRepository;
use App\Security\EmpreinteJeton;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\Table(name: 'utilisateur')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], message: 'utilisateur.email_deja_utilise')]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    /** Rôle de base, attribué à tout compte. */
    public const string ROLE_UTILISATEUR = 'ROLE_UTILISATEUR';
    public const string ROLE_CLIENT = 'ROLE_CLIENT';
    public const string ROLE_CHEF = 'ROLE_CHEF';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    /** RG-16 : durée de validité d'un lien de réinitialisation du mot de passe. */
    public const string DUREE_JETON_REINITIALISATION = '+2 days';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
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

    /** Un compte désactivé ne peut plus se connecter ; ses commandes sont conservées (RG-23, VerificateurUtilisateur, isEqualTo()). */
    #[ORM\Column]
    private bool $actif = true;

    #[ORM\Column(length: 15, enumType: Regime::class)]
    private Regime $regime = Regime::Aucun;

    /** @var Collection<int, Allergene> allergènes signalés sur les plats qui en contiennent (RG-20) */
    #[ORM\ManyToMany(targetEntity: Allergene::class)]
    #[ORM\JoinTable(name: 'utilisateur_allergene')]
    private Collection $allergenesASignaler;

    /** @var list<string> valeurs de TypeNotification reçues (§9) */
    #[ORM\Column(type: Types::JSON)]
    private array $notificationsActivees;

    /** Empreinte (EmpreinteJeton) du jeton de réinitialisation du mot de passe, jamais le jeton lui-même. */
    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $jetonReinitialisation = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateExpirationJeton = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateCreation = null;

    /** Mise à jour à chaque connexion réussie (DerniereConnexionSubscriber). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $derniereConnexion = null;

    /**
     * Envoi de l'e-mail qui annonce la suppression du compte inactif (F6.4, PurgeComptesInactifs) ; vidée à la
     * connexion suivante, ce qui annule la suppression.
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateAvertissementInactivite = null;

    public function __construct()
    {
        $this->allergenesASignaler = new ArrayCollection();
        $this->notificationsActivees = array_map(static fn (TypeNotification $type): string => $type->value, TypeNotification::cases());
    }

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

    public function isActif(): bool
    {
        return $this->actif;
    }

    /**
     * Désactiver un compte annule aussi l'avertissement d'inactivité (F6.4, revue) : les comptes désactivés sont hors
     * de la purge, et un compte réactivé doit être de nouveau averti avant d'être supprimé.
     */
    public function setActif(bool $actif): static
    {
        $this->actif = $actif;
        if (!$actif) {
            $this->dateAvertissementInactivite = null;
        }

        return $this;
    }

    public function getRegime(): Regime
    {
        return $this->regime;
    }

    public function setRegime(Regime $regime): static
    {
        $this->regime = $regime;

        return $this;
    }

    /** @return Collection<int, Allergene> */
    public function getAllergenesASignaler(): Collection
    {
        return $this->allergenesASignaler;
    }

    /** @param iterable<Allergene> $allergenes */
    public function setAllergenesASignaler(iterable $allergenes): static
    {
        $this->allergenesASignaler->clear();
        foreach ($allergenes as $allergene) {
            if (!$this->allergenesASignaler->contains($allergene)) {
                $this->allergenesASignaler->add($allergene);
            }
        }

        return $this;
    }

    /** @return list<TypeNotification> */
    public function getNotificationsActivees(): array
    {
        return array_map(TypeNotification::from(...), $this->notificationsActivees);
    }

    /** @param iterable<TypeNotification> $types */
    public function setNotificationsActivees(iterable $types): static
    {
        $valeurs = [];
        foreach ($types as $type) {
            $valeurs[] = $type->value;
        }
        $this->notificationsActivees = array_values(array_unique($valeurs));

        return $this;
    }

    public function isNotificationActivee(TypeNotification $type): bool
    {
        return \in_array($type->value, $this->notificationsActivees, true);
    }

    /**
     * Types de notification que ce compte peut recevoir d'après ses rôles enregistrés (§9), proposés dans « Mon
     * compte » (F2.7) : aucun pour un client, les commandes pour un chef, tous pour un administrateur.
     *
     * @return list<TypeNotification>
     */
    public function getTypesNotificationRecevables(): array
    {
        return array_values(array_filter(
            TypeNotification::cases(),
            fn (TypeNotification $type): bool => [] !== array_intersect($type->rolesDestinataires(), $this->getRoles()),
        ));
    }

    /**
     * RG-20 : allergènes de ce plat que l'utilisateur a demandé à voir signalés (avertissement dans les menus, F4.2 et
     * F4.3 ; le plat reste réservable).
     *
     * @return list<Allergene>
     */
    public function getAllergenesSignalesDans(Plat $plat): array
    {
        return array_values($plat->getAllergenes()->filter(
            fn (Allergene $allergene): bool => $this->allergenesASignaler->contains($allergene),
        )->toArray());
    }

    /**
     * RG-16 : enregistre l'empreinte d'un nouveau jeton de réinitialisation, valable 2 jours ; remplace le précédent.
     */
    public function definirJetonReinitialisation(string $jeton, \DateTimeImmutable $maintenant): static
    {
        $this->jetonReinitialisation = EmpreinteJeton::calculer($jeton);
        $this->dateExpirationJeton = $maintenant->modify(self::DUREE_JETON_REINITIALISATION);

        return $this;
    }

    /** RG-16 : le jeton est celui enregistré, n'a pas déjà servi et n'a pas expiré. */
    public function isJetonReinitialisationValide(string $jeton, \DateTimeImmutable $maintenant): bool
    {
        return null !== $this->jetonReinitialisation
            && null !== $this->dateExpirationJeton
            && hash_equals($this->jetonReinitialisation, EmpreinteJeton::calculer($jeton))
            && $maintenant < $this->dateExpirationJeton;
    }

    /** RG-16 : un jeton ne sert qu'une fois. */
    public function consommerJetonReinitialisation(): static
    {
        $this->jetonReinitialisation = null;
        $this->dateExpirationJeton = null;

        return $this;
    }

    public function getDateExpirationJeton(): ?\DateTimeImmutable
    {
        return $this->dateExpirationJeton;
    }

    public function getDateCreation(): ?\DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDerniereConnexion(): ?\DateTimeImmutable
    {
        return $this->derniereConnexion;
    }

    /** Une connexion annule aussi la suppression annoncée d'un compte inactif (F6.4). */
    public function setDerniereConnexion(\DateTimeImmutable $derniereConnexion): static
    {
        $this->derniereConnexion = $derniereConnexion;
        $this->dateAvertissementInactivite = null;

        return $this;
    }

    public function getDateAvertissementInactivite(): ?\DateTimeImmutable
    {
        return $this->dateAvertissementInactivite;
    }

    public function avertirDeLInactivite(\DateTimeImmutable $maintenant): static
    {
        $this->dateAvertissementInactivite = $maintenant;

        return $this;
    }

    /** Le compte ne sera pas supprimé sans un nouvel avertissement (dernier administrateur actif épargné, F6.4). */
    public function annulerAvertissementInactivite(): static
    {
        $this->dateAvertissementInactivite = null;

        return $this;
    }

    #[ORM\PrePersist]
    public function horodaterCreation(): void
    {
        $this->dateCreation = Clock::get()->now();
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

    public function ajouterRole(string $role): static
    {
        return $this->setRoles([...$this->roles, $role]);
    }

    /** Le plus élevé des rôles enregistrés (gestion des utilisateurs, F2.8). */
    public function getRolePrincipal(): RoleUtilisateur
    {
        return RoleUtilisateur::depuis($this->roles);
    }

    /**
     * Donne ce rôle comme rôle le plus élevé. Les rôles enregistrés ne sont remplacés que si le rôle change : un
     * administrateur devenu aussi client par une demande (RG-15) garde ses rôles, et donc sa session (isEqualTo()).
     */
    public function setRolePrincipal(RoleUtilisateur $role): static
    {
        return $role === $this->getRolePrincipal() ? $this : $this->setRoles($role->rolesEnregistres());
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
     * Ce qui est gardé en session : de quoi reconnaître le compte et voir s'il a changé. Le hash du mot de passe est
     * remplacé par son empreinte CRC32C ; les relations (établissement, allergènes) n'y vont pas : Symfony recharge
     * l'utilisateur depuis la base à chaque requête.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $prefixe = "\0".self::class."\0";

        return [
            $prefixe.'id' => $this->id,
            $prefixe.'email' => $this->email,
            $prefixe.'roles' => $this->roles,
            $prefixe.'motDePasse' => hash('crc32c', $this->motDePasse),
            $prefixe.'actif' => $this->actif,
        ];
    }

    /**
     * Symfony compare à chaque requête l'utilisateur gardé en session avec celui relu en base : s'ils diffèrent,
     * la session est fermée. Mêmes contrôles que Symfony par défaut (identifiant, mot de passe, rôles), sauf qu'un
     * rôle gagné ne ferme pas la session (F2.6), plus RG-23 : un compte désactivé pendant sa session est déconnecté
     * à sa requête suivante.
     */
    public function isEqualTo(UserInterface $utilisateur): bool
    {
        if (!$utilisateur instanceof self || !$utilisateur->actif || $this->actif !== $utilisateur->actif) {
            return false;
        }

        // En session, le hash du mot de passe est remplacé par son empreinte CRC32C (__serialize()).
        $memeMotDePasse = $this->motDePasse === $utilisateur->motDePasse
            || $this->motDePasse === hash('crc32c', $utilisateur->motDePasse);

        // Un rôle retiré ferme la session ; un rôle gagné la laisse ouverte (demande acceptée, F2.6) : le jeton de
        // sécurité est alors recréé avec les nouveaux rôles (StockageJetonRolesAJour).
        return $memeMotDePasse
            && $this->getUserIdentifier() === $utilisateur->getUserIdentifier()
            && [] === array_diff($this->getRoles(), $utilisateur->getRoles());
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Rien à effacer : aucun mot de passe en clair n'est conservé.
    }
}
