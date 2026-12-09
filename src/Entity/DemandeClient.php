<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutDemande;
use App\Repository\DemandeClientRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Demande d'un utilisateur à devenir client d'un établissement. Elle reste en attente jusqu'à ce qu'un
 * administrateur l'accepte (RG-15) ou la refuse (RG-14).
 *
 * RG-14 (une seule demande en attente par utilisateur) est contrôlée par l'application à la création
 * (DemandeClientRepository::trouverEnAttente()) : MySQL n'a pas d'index unique partiel.
 */
#[ORM\Entity(repositoryClass: DemandeClientRepository::class)]
#[ORM\Table(name: 'demande_client')]
#[ORM\Index(name: 'demande_client_statut', columns: ['statut'])]
class DemandeClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Etablissement $etablissement;

    #[ORM\Column(length: 10, enumType: StatutDemande::class)]
    private StatutDemande $statut = StatutDemande::EnAttente;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motifRefus = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateTraitement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Utilisateur $traiteePar = null;

    public function __construct(Utilisateur $utilisateur, Etablissement $etablissement, \DateTimeImmutable $dateCreation)
    {
        $this->utilisateur = $utilisateur;
        $this->etablissement = $etablissement;
        $this->dateCreation = $dateCreation;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getEtablissement(): Etablissement
    {
        return $this->etablissement;
    }

    public function getStatut(): StatutDemande
    {
        return $this->statut;
    }

    public function isEnAttente(): bool
    {
        return StatutDemande::EnAttente === $this->statut;
    }

    public function isRefusee(): bool
    {
        return StatutDemande::Refusee === $this->statut;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDateTraitement(): ?\DateTimeImmutable
    {
        return $this->dateTraitement;
    }

    public function getTraiteePar(): ?Utilisateur
    {
        return $this->traiteePar;
    }

    /**
     * RG-15 : l'utilisateur devient client de l'établissement demandé.
     *
     * @throws \LogicException si la demande a déjà été traitée
     */
    public function accepter(Utilisateur $administrateur, \DateTimeImmutable $maintenant): void
    {
        $this->accepterDOffice($administrateur, $maintenant);
        $this->utilisateur->setEtablissement($this->etablissement)->ajouterRole(Utilisateur::ROLE_CLIENT);
    }

    /**
     * Marque la demande acceptée sans toucher au compte : l'administrateur a déjà donné l'accès aux menus depuis la
     * fiche de l'utilisateur (F2.8, décision de l'analyse), avec l'établissement de son choix.
     *
     * @throws \LogicException si la demande a déjà été traitée
     */
    public function accepterDOffice(Utilisateur $administrateur, \DateTimeImmutable $maintenant): void
    {
        $this->traiter(StatutDemande::Acceptee, $administrateur, $maintenant);
    }

    /**
     * Refuse la demande, avec un motif facultatif communiqué à l'utilisateur.
     *
     * @throws \LogicException si la demande a déjà été traitée
     */
    public function refuser(Utilisateur $administrateur, ?string $motif, \DateTimeImmutable $maintenant): void
    {
        $this->traiter(StatutDemande::Refusee, $administrateur, $maintenant);
        $motif = null === $motif ? '' : trim($motif);
        $this->motifRefus = '' === $motif ? null : $motif;
    }

    private function traiter(StatutDemande $statut, Utilisateur $administrateur, \DateTimeImmutable $maintenant): void
    {
        if (!$this->isEnAttente()) {
            throw new \LogicException('Cette demande a déjà été traitée.');
        }

        $this->statut = $statut;
        $this->traiteePar = $administrateur;
        $this->dateTraitement = $maintenant;
    }
}
