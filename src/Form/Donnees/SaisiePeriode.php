<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Periode;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Période créée ou modifiée (F3.2, PeriodeType) ; le service GestionPeriodes l'applique une fois valide, pour qu'une
 * saisie refusée ne touche jamais la période. Libellé unique : la base compare sans tenir compte des majuscules ni des
 * accents (classement utf8mb4_0900_ai_ci).
 */
#[UniqueEntity(fields: ['libelle'], message: 'periode.libelle_deja_utilise', entityClass: Periode::class, identifierFieldNames: ['id'])]
final class SaisiePeriode
{
    /** Identifiant de la période modifiée ; nul à la création. */
    public ?int $id = null;

    #[Assert\NotBlank(message: 'periode.libelle_obligatoire')]
    #[Assert\Length(max: 25)]
    public string $libelle = '';

    #[Assert\NotNull(message: 'periode.heure_obligatoire')]
    public ?\DateTimeImmutable $heureDebut = null;

    /** En heures. */
    #[Assert\NotNull(message: 'periode.delai_obligatoire')]
    #[Assert\Range(notInRangeMessage: 'periode.delai_hors_limites', min: 0, max: Periode::DELAI_MAXIMUM)]
    public ?int $delaiReservation = null;

    #[Assert\NotNull(message: 'periode.position_obligatoire')]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(Periode::POSITION_MAXIMUM)]
    public ?int $position = null;

    /** Nouvelle période : placée après les autres. */
    public static function nouvelle(int $position): self
    {
        $saisie = new self();
        $saisie->position = $position;

        return $saisie;
    }

    public static function depuis(Periode $periode): self
    {
        $saisie = new self();
        $saisie->id = $periode->getId();
        $saisie->libelle = $periode->getLibelle();
        $saisie->heureDebut = $periode->getHeureDebut();
        $saisie->delaiReservation = $periode->getDelaiReservation();
        $saisie->position = $periode->getPosition();

        return $saisie;
    }
}
