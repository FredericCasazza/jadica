<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PeriodeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Moment de la journée où un repas est servi (« Déjeuner », « Dîner »).
 * Son heure de début et son délai de réservation donnent la date limite des repas (RG-1) : elle est calculée à la
 * création du repas puis enregistrée, si bien que changer l'heure ou le délai ne touche pas les repas existants.
 * Libellé unique, sans tenir compte des majuscules ni des accents (décision de F3.2, classement utf8mb4_0900_ai_ci).
 */
#[ORM\Entity(repositoryClass: PeriodeRepository::class)]
#[ORM\Table(name: 'periode')]
#[UniqueEntity(fields: ['libelle'], message: 'periode.libelle_deja_utilise')]
class Periode
{
    /** Délai de réservation maximal, en heures (14 jours ; décision de F3.2, contre les fautes de frappe). */
    public const int DELAI_MAXIMUM = 336;

    /** Ordre d'affichage maximal : plus grand entier de la colonne (INT MySQL), au-delà duquel l'enregistrement échoue. */
    public const int POSITION_MAXIMUM = 2_147_483_647;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 25, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 25)]
    private string $libelle = '';

    #[ORM\Column(type: Types::TIME_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $heureDebut = null;

    /** Nombre d'heures avant l'heure de début où les réservations se ferment. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::DELAI_MAXIMUM)]
    private int $delaiReservation = 0;

    /** Ordre d'affichage. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::POSITION_MAXIMUM)]
    private int $position = 0;

    #[ORM\Column]
    private bool $actif = true;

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

    public function getHeureDebut(): ?\DateTimeImmutable
    {
        return $this->heureDebut;
    }

    public function setHeureDebut(\DateTimeImmutable $heureDebut): static
    {
        $this->heureDebut = $heureDebut;

        return $this;
    }

    public function getDelaiReservation(): int
    {
        return $this->delaiReservation;
    }

    public function setDelaiReservation(int $delaiReservation): static
    {
        $this->delaiReservation = $delaiReservation;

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
