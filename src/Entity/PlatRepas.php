<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PlatRepasRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un plat proposé dans un repas. Se crée par Repas::proposerPlat().
 */
#[ORM\Entity(repositoryClass: PlatRepasRepository::class)]
#[ORM\Table(name: 'plat_repas')]
#[ORM\UniqueConstraint(name: 'plat_repas_unique', columns: ['repas_id', 'plat_id'])]
class PlatRepas
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'platsProposes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Repas $repas;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Plat $plat;

    /** Ordre dans la catégorie. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $position;

    /** Au plus un par repas (RG-21) : se désigne par Repas::designerPlatDuJour(). */
    #[ORM\Column]
    private bool $platDuJour = false;

    /** Fait partie de la composition « suggestion du chef ». */
    #[ORM\Column]
    private bool $suggestionChef = false;

    public function __construct(Repas $repas, Plat $plat, int $position)
    {
        $this->repas = $repas;
        $this->plat = $plat;
        $this->position = $position;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRepas(): Repas
    {
        return $this->repas;
    }

    public function getPlat(): Plat
    {
        return $this->plat;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isPlatDuJour(): bool
    {
        return $this->platDuJour;
    }

    /**
     * @internal réservé à Repas::designerPlatDuJour(), qui garantit RG-21
     */
    public function marquerPlatDuJour(bool $platDuJour): void
    {
        $this->platDuJour = $platDuJour;
    }

    public function isSuggestionChef(): bool
    {
        return $this->suggestionChef;
    }

    public function setSuggestionChef(bool $suggestionChef): static
    {
        $this->suggestionChef = $suggestionChef;

        return $this;
    }
}
