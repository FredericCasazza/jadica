<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CategoriePlatRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catégorie de plats (« Entrée », « Plat », « Dessert »…), dans l'ordre de la composition d'un repas : par position,
 * puis par ordre de création (comparerOrdre(), CategoriePlatRepository).
 * Libellé unique, sans tenir compte des majuscules ni des accents (décision de F3.3, classement utf8mb4_0900_ai_ci).
 */
#[ORM\Entity(repositoryClass: CategoriePlatRepository::class)]
#[ORM\Table(name: 'categorie_plat')]
#[UniqueEntity(fields: ['libelle'], message: 'categorie.libelle_deja_utilise')]
class CategoriePlat
{
    /** Valeur de limiteChoix qui n'impose aucune limite (RG-7). */
    public const int SANS_LIMITE = 0;

    /** Limite de choix maximale (décision de F3.3, contre les fautes de frappe). */
    public const int LIMITE_MAXIMUM = 10;

    /** Ordre d'affichage maximal : plus grand entier de la colonne (INT MySQL), au-delà duquel l'enregistrement échoue. */
    public const int POSITION_MAXIMUM = 2_147_483_647;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 35, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 35)]
    private string $libelle = '';

    /** Ordre d'affichage (RG-19). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::POSITION_MAXIMUM)]
    private int $position = 0;

    /** Nombre maximum de plats de la catégorie dans une commande ; SANS_LIMITE (0) = illimité (RG-7). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::LIMITE_MAXIMUM)]
    private int $limiteChoix = self::SANS_LIMITE;

    /** Au moins un plat de la catégorie est requis pour valider une commande (RG-8). */
    #[ORM\Column]
    private bool $obligatoire = false;

    #[ORM\Column]
    private bool $actif = true;

    /**
     * Ordre de la composition (RG-19) : par position, puis par ordre de création à position égale ; le même en SQL
     * (CategoriePlatRepository) et en PHP, ce qu'un départage par libellé ne garantirait pas (classement de la base).
     */
    public static function comparerOrdre(self $a, self $b): int
    {
        return [$a->position, $a->id] <=> [$b->position, $b->id];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = trim($libelle);

        return $this;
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

    public function getLimiteChoix(): int
    {
        return $this->limiteChoix;
    }

    public function setLimiteChoix(int $limiteChoix): static
    {
        $this->limiteChoix = $limiteChoix;

        return $this;
    }

    public function isObligatoire(): bool
    {
        return $this->obligatoire;
    }

    public function setObligatoire(bool $obligatoire): static
    {
        $this->obligatoire = $obligatoire;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }
}
