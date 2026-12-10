<?php

declare(strict_types=1);

namespace App\Entity;

use App\Exception\RepasNonPubliableException;
use App\Kernel;
use App\Repository\RepasRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Repas servi à une date, pour une période, dans un ou plusieurs établissements, avec les plats proposés.
 *
 * La date limite est calculée par CalculateurDateLimite (RG-1) par les services qui créent ou modifient
 * le repas ; un administrateur peut la modifier à la main.
 */
#[ORM\Entity(repositoryClass: RepasRepository::class)]
#[ORM\Table(name: 'repas')]
#[ORM\Index(name: 'repas_date', columns: ['date'])]
#[ORM\HasLifecycleCallbacks]
class Repas
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $date = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Periode $periode = null;

    /** @var Collection<int, Etablissement> */
    #[ORM\ManyToMany(targetEntity: Etablissement::class)]
    #[ORM\JoinTable(name: 'repas_etablissement')]
    #[Assert\Count(min: 1, minMessage: 'repas.etablissements_obligatoires')]
    private Collection $etablissements;

    #[ORM\Column]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $dateLimite = null;

    /** RG-2 : un repas est créé non publié ; seuls les repas publiés sont visibles des clients. */
    #[ORM\Column]
    private bool $publie = false;

    /** @var Collection<int, PlatRepas> */
    #[ORM\OneToMany(targetEntity: PlatRepas::class, mappedBy: 'repas', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Valid]
    private Collection $platsProposes;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateCreation = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateModification = null;

    public function __construct()
    {
        $this->etablissements = new ArrayCollection();
        $this->platsProposes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date->setTime(0, 0);

        return $this;
    }

    public function getPeriode(): ?Periode
    {
        return $this->periode;
    }

    public function setPeriode(Periode $periode): static
    {
        $this->periode = $periode;

        return $this;
    }

    /** @return Collection<int, Etablissement> */
    public function getEtablissements(): Collection
    {
        return $this->etablissements;
    }

    /** @param iterable<Etablissement> $etablissements */
    public function setEtablissements(iterable $etablissements): static
    {
        $this->etablissements->clear();
        foreach ($etablissements as $etablissement) {
            $this->ajouterEtablissement($etablissement);
        }

        return $this;
    }

    public function ajouterEtablissement(Etablissement $etablissement): static
    {
        if (!$this->etablissements->contains($etablissement)) {
            $this->etablissements->add($etablissement);
        }

        return $this;
    }

    public function getDateLimite(): ?\DateTimeImmutable
    {
        return $this->dateLimite;
    }

    /** La date limite est ramenée à l'heure de Paris : la colonne DATETIME ne garde pas le fuseau. */
    public function setDateLimite(\DateTimeImmutable $dateLimite): static
    {
        $this->dateLimite = $dateLimite->setTimezone(new \DateTimeZone(Kernel::FUSEAU));

        return $this;
    }

    /** RG-9 : la date limite est atteinte dès l'instant même où elle tombe. */
    public function isDateLimiteAtteinte(\DateTimeImmutable $maintenant): bool
    {
        $dateLimite = $this->dateLimite ?? throw new \LogicException('Le repas n\'a pas de date limite.');

        return $maintenant >= $dateLimite;
    }

    /**
     * F3.7 : le repas est d'un jour déjà passé (heure de Paris) ; sa date, sa période et ses établissements ne sont
     * plus modifiables (historique, décision de F3.7).
     */
    public function isPasse(\DateTimeImmutable $maintenant): bool
    {
        $date = $this->date ?? throw new \LogicException('Le repas n\'a pas de date.');

        return $date->format('Y-m-d') < $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
    }

    public function isPublie(): bool
    {
        return $this->publie;
    }

    public function setPublie(bool $publie): static
    {
        $this->publie = $publie;

        return $this;
    }

    /**
     * F3.6 : le repas devient visible des convives de ses établissements (RG-2, RG-3). Une date limite déjà passée
     * n'empêche pas la publication (décision de F3.6 : le menu s'affiche, clos).
     *
     * @throws RepasNonPubliableException si le repas n'a aucun plat (critère de F3.5)
     */
    public function publier(): static
    {
        if (!$this->isPubliable()) {
            throw new RepasNonPubliableException();
        }

        return $this->setPublie(true);
    }

    /** F3.6 : le repas n'est plus visible des convives ; ses commandes sont conservées, annulables seulement (RG-3, CommandeVoter). */
    public function depublier(): static
    {
        return $this->setPublie(false);
    }

    /** @return Collection<int, PlatRepas> */
    public function getPlatsProposes(): Collection
    {
        return $this->platsProposes;
    }

    /**
     * Propose un plat dans le repas, par défaut après les plats déjà proposés de sa catégorie.
     *
     * @throws \InvalidArgumentException si le plat est déjà proposé (unicité repas + plat)
     */
    public function proposerPlat(Plat $plat, ?int $position = null): PlatRepas
    {
        foreach ($this->platsProposes as $platPropose) {
            if ($platPropose->getPlat() === $plat) {
                throw new \InvalidArgumentException(\sprintf('Le plat « %s » est déjà proposé dans ce repas.', $plat->getLibelle()));
            }
        }

        if (null === $position) {
            $position = 0;
            foreach ($this->platsProposes as $platPropose) {
                if ($platPropose->getPlat()->getCategorie() === $plat->getCategorie()) {
                    $position = max($position, $platPropose->getPosition() + 1);
                }
            }
        }

        $platPropose = new PlatRepas($this, $plat, $position);
        $this->platsProposes->add($platPropose);

        return $platPropose;
    }

    public function retirerPlatPropose(PlatRepas $platPropose): static
    {
        $this->platsProposes->removeElement($platPropose);

        return $this;
    }

    /**
     * Plats proposés de la même catégorie que ce plat, dans leur ordre (position, puis ordre d'ajout).
     *
     * @return list<PlatRepas>
     */
    public function getPlatsProposesDeCategorie(?CategoriePlat $categorie): array
    {
        $plats = array_values($this->platsProposes->filter(static fn (PlatRepas $p): bool => $p->getPlat()->getCategorie() === $categorie)->toArray());
        usort($plats, static fn (PlatRepas $a, PlatRepas $b): int => [$a->getPosition(), $a->getId() ?? \PHP_INT_MAX] <=> [$b->getPosition(), $b->getId() ?? \PHP_INT_MAX]);

        return $plats;
    }

    /**
     * Déplace un plat proposé d'une place dans sa catégorie (F3.5) et renumérote la catégorie de 0 à n − 1 ; sans
     * effet en tête (monter) ou en fin de catégorie (descendre).
     *
     * @throws \InvalidArgumentException si le plat n'est pas proposé dans ce repas
     */
    public function deplacerPlatPropose(PlatRepas $platPropose, bool $monter): static
    {
        $this->verifierPropose($platPropose);

        $plats = $this->getPlatsProposesDeCategorie($platPropose->getPlat()->getCategorie());
        $rang = (int) array_search($platPropose, $plats, true);
        $voisin = $rang + ($monter ? -1 : 1);
        if (isset($plats[$voisin])) {
            [$plats[$rang], $plats[$voisin]] = [$plats[$voisin], $plats[$rang]];
        }
        foreach ($plats as $position => $plat) {
            $plat->setPosition($position);
        }

        return $this;
    }

    /**
     * Suggestion du chef (F3.5) : au plus un plat par catégorie. Désigner un plat retire la suggestion de l'autre plat
     * de sa catégorie ; désigner le plat déjà suggéré la lui retire.
     *
     * @throws \InvalidArgumentException si le plat n'est pas proposé dans ce repas
     */
    public function basculerSuggestion(PlatRepas $platPropose): static
    {
        $this->verifierPropose($platPropose);

        $suggere = !$platPropose->isSuggestionChef();
        foreach ($this->getPlatsProposesDeCategorie($platPropose->getPlat()->getCategorie()) as $plat) {
            $plat->setSuggestionChef(false);
        }
        $platPropose->setSuggestionChef($suggere);

        return $this;
    }

    /**
     * RG-12 (F3.8) : copie du repas vers une date et une période, pour ces établissements, avec ses plats proposés
     * (ordre, plat du jour, suggestion du chef). La copie n'est pas publiée (RG-2), n'a aucune commande (D-5) ; sa date
     * limite reste à calculer (RG-1). Seuls les plats que $garder retient sont copiés (tous si nul).
     *
     * @param iterable<Etablissement>     $etablissements
     * @param (callable(Plat): bool)|null $garder
     */
    public function copier(\DateTimeImmutable $date, Periode $periode, iterable $etablissements, ?callable $garder = null): self
    {
        $copie = new self()->setDate($date)->setPeriode($periode)->setEtablissements($etablissements);
        foreach ($this->platsProposes as $platPropose) {
            if (null !== $garder && !$garder($platPropose->getPlat())) {
                continue;
            }
            $copie->proposerPlat($platPropose->getPlat(), $platPropose->getPosition())
                ->setSuggestionChef($platPropose->isSuggestionChef())
                ->marquerPlatDuJour($platPropose->isPlatDuJour());
        }

        return $copie;
    }

    /** Début du repas : sa date, à l'heure de début de sa période, heure de Paris. */
    public function getDebut(): \DateTimeImmutable
    {
        $date = $this->date ?? throw new \LogicException('Le repas n\'a pas de date.');
        $heure = $this->periode?->getHeureDebut() ?? throw new \LogicException('Le repas n\'a pas de période.');

        return new \DateTimeImmutable($date->format('Y-m-d').' '.$heure->format('H:i:s'), new \DateTimeZone(Kernel::FUSEAU));
    }

    /** Critère de F3.5 : un repas sans plat ne peut pas être publié (F3.6). */
    public function isPubliable(): bool
    {
        return !$this->platsProposes->isEmpty();
    }

    public function getPlatDuJour(): ?PlatRepas
    {
        foreach ($this->platsProposes as $platPropose) {
            if ($platPropose->isPlatDuJour()) {
                return $platPropose;
            }
        }

        return null;
    }

    /**
     * RG-21 : désigne le plat du jour (null : aucun). L'ancien plat du jour, s'il y en a un, ne l'est plus.
     *
     * @throws \InvalidArgumentException si le plat n'est pas proposé dans ce repas
     */
    public function designerPlatDuJour(?PlatRepas $platDuJour): static
    {
        if (null !== $platDuJour) {
            $this->verifierPropose($platDuJour);
        }

        foreach ($this->platsProposes as $platPropose) {
            $platPropose->marquerPlatDuJour($platPropose === $platDuJour);
        }

        return $this;
    }

    /** RG-21 : contrôle de dernier recours, au cas où PlatRepas::marquerPlatDuJour() serait appelé directement. */
    #[Assert\Callback]
    public function verifierUnSeulPlatDuJour(ExecutionContextInterface $contexte): void
    {
        if ($this->platsProposes->filter(static fn (PlatRepas $p): bool => $p->isPlatDuJour())->count() > 1) {
            $contexte->buildViolation('repas.un_seul_plat_du_jour')->atPath('platsProposes')->addViolation();
        }
    }

    /** Suggestion du chef : contrôle de dernier recours, au cas où PlatRepas::setSuggestionChef() serait appelé directement. */
    #[Assert\Callback]
    public function verifierUneSuggestionParCategorie(ExecutionContextInterface $contexte): void
    {
        $categories = [];
        foreach ($this->platsProposes as $platPropose) {
            if ($platPropose->isSuggestionChef()) {
                $categorie = $platPropose->getPlat()->getCategorie();
                if (\in_array($categorie, $categories, true)) {
                    $contexte->buildViolation('repas.une_suggestion_par_categorie')->atPath('platsProposes')->addViolation();

                    return;
                }
                $categories[] = $categorie;
            }
        }
    }

    private function verifierPropose(PlatRepas $platPropose): void
    {
        if (!$this->platsProposes->contains($platPropose)) {
            throw new \InvalidArgumentException('Ce plat n\'est pas proposé dans ce repas.');
        }
    }

    public function getDateCreation(): ?\DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getDateModification(): ?\DateTimeImmutable
    {
        return $this->dateModification;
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
