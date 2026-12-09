<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutCommande;
use App\Exception\LimiteCategorieAtteinteException;
use App\Repository\CommandeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Commande d'un utilisateur pour un repas : les plats qu'il a choisis parmi les plats proposés.
 *
 * Le statut ne change que par le workflow « commande » (§8, config/packages/workflow.yaml), dont les gardes
 * appliquent RG-7, RG-8 et RG-9 (WorkflowCommandeSubscriber).
 */
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\Table(name: 'commande')]
#[ORM\UniqueConstraint(name: 'commande_utilisateur_repas', columns: ['utilisateur_id', 'repas_id'])] // RG-5
#[ORM\HasLifecycleCallbacks]
class Commande
{
    public const int LONGUEUR_REMARQUE = 140;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $utilisateur;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Repas $repas;

    /** RG-6 : l'établissement de l'utilisateur au moment où la commande est créée. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Etablissement $etablissement;

    #[ORM\Column(length: 10, enumType: StatutCommande::class)]
    private StatutCommande $statut = StatutCommande::Brouillon;

    /** @var Collection<int, PlatRepas> */
    #[ORM\ManyToMany(targetEntity: PlatRepas::class)]
    #[ORM\JoinTable(name: 'commande_plat_repas')]
    private Collection $platsChoisis;

    /** Remarque pour la cuisine. */
    #[ORM\Column(length: self::LONGUEUR_REMARQUE, nullable: true)]
    #[Assert\Length(max: self::LONGUEUR_REMARQUE)]
    private ?string $remarque = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateCreation = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateModification = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateValidation = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateAnnulation = null;

    /**
     * La commande naît en brouillon, avec l'établissement de l'utilisateur (RG-6).
     *
     * @throws \InvalidArgumentException si l'utilisateur n'a pas d'établissement
     */
    public function __construct(Utilisateur $utilisateur, Repas $repas)
    {
        $this->utilisateur = $utilisateur;
        $this->repas = $repas;
        $this->etablissement = $utilisateur->getEtablissement()
            ?? throw new \InvalidArgumentException('Un utilisateur sans établissement ne peut pas commander.');
        $this->platsChoisis = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getRepas(): Repas
    {
        return $this->repas;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getStatut(): StatutCommande
    {
        return $this->statut;
    }

    /**
     * @internal réservé au workflow « commande » (marking store), qui applique les gardes
     *
     * @param array<string, mixed> $contexte
     */
    public function setStatut(StatutCommande $statut, array $contexte = []): void
    {
        $this->statut = $statut;
    }

    /** @return Collection<int, PlatRepas> */
    public function getPlatsChoisis(): Collection
    {
        return $this->platsChoisis;
    }

    /**
     * Ajoute un plat proposé dans le repas de la commande ; sans effet s'il est déjà choisi.
     *
     * Les droits de modifier la commande (RG-9, RG-10) sont vérifiés avant, par le workflow et les Voters.
     *
     * @throws \InvalidArgumentException        si le plat n'est pas proposé dans ce repas (D-2)
     * @throws \LogicException                  si la commande est annulée (la reprendre d'abord)
     * @throws LimiteCategorieAtteinteException si la limite de sa catégorie est atteinte (RG-7)
     */
    public function choisirPlat(PlatRepas $platPropose): static
    {
        if ($platPropose->getRepas() !== $this->repas) {
            throw new \InvalidArgumentException(\sprintf('Le plat « %s » n\'est pas proposé dans ce repas.', $platPropose->getPlat()->getLibelle()));
        }
        if (StatutCommande::Annulee === $this->statut) {
            throw new \LogicException('Une commande annulée doit être reprise avant de choisir des plats.');
        }
        if ($this->platsChoisis->contains($platPropose)) {
            return $this;
        }

        $categorie = $platPropose->getPlat()->getCategorie();
        if (null !== $categorie && CategoriePlat::SANS_LIMITE !== $categorie->getLimiteChoix()
            && $this->compterPlatsDeCategorie($categorie) >= $categorie->getLimiteChoix()) {
            throw new LimiteCategorieAtteinteException($categorie);
        }

        $this->platsChoisis->add($platPropose);

        return $this;
    }

    public function retirerPlat(PlatRepas $platPropose): static
    {
        $this->platsChoisis->removeElement($platPropose);

        return $this;
    }

    public function compterPlatsDeCategorie(CategoriePlat $categorie): int
    {
        return $this->platsChoisis->filter(static fn (PlatRepas $p): bool => $p->getPlat()->getCategorie() === $categorie)->count();
    }

    public function getRemarque(): ?string
    {
        return $this->remarque;
    }

    public function setRemarque(?string $remarque): static
    {
        $remarque = null === $remarque ? '' : trim($remarque);
        $this->remarque = '' === $remarque ? null : $remarque;

        return $this;
    }

    public function getDateCreation(): ?\DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDateModification(): ?\DateTimeImmutable
    {
        return $this->dateModification;
    }

    public function getDateValidation(): ?\DateTimeImmutable
    {
        return $this->dateValidation;
    }

    public function getDateAnnulation(): ?\DateTimeImmutable
    {
        return $this->dateAnnulation;
    }

    /** @internal réservé au workflow (transition « valider ») */
    public function enregistrerValidation(\DateTimeImmutable $date): void
    {
        $this->dateValidation = $date;
        $this->dateModification = $date;
    }

    /** @internal réservé au workflow (transition « modifier ») */
    public function enregistrerModification(\DateTimeImmutable $date): void
    {
        $this->dateModification = $date;
    }

    /** @internal réservé au workflow (transition « annuler ») */
    public function enregistrerAnnulation(\DateTimeImmutable $date): void
    {
        $this->dateAnnulation = $date;
        $this->dateModification = $date;
    }

    /**
     * Reprise d'une commande annulée (§8) : elle redevient un brouillon, vidé de ses plats, sans date de validation
     * ni d'annulation.
     *
     * @internal réservé au workflow (transition « reprendre »)
     */
    public function enregistrerReprise(\DateTimeImmutable $date): void
    {
        $this->platsChoisis->clear();
        $this->dateValidation = null;
        $this->dateAnnulation = null;
        $this->dateModification = $date;
    }

    #[ORM\PrePersist]
    public function horodaterCreation(): void
    {
        $maintenant = Clock::get()->now();
        $this->dateCreation = $maintenant;
        $this->dateModification = $maintenant;
    }

    #[ORM\PreUpdate]
    public function horodaterModification(): void
    {
        $this->dateModification = Clock::get()->now();
    }
}
