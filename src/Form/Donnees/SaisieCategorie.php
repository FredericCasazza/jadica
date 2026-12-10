<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\CategoriePlat;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catégorie de plats créée ou modifiée (F3.3, CategoriePlatType) ; le service GestionCategories l'applique une fois
 * valide, pour qu'une saisie refusée ne touche jamais la catégorie. Libellé unique : la base compare sans tenir compte
 * des majuscules ni des accents (classement utf8mb4_0900_ai_ci).
 */
#[UniqueEntity(fields: ['libelle'], message: 'categorie.libelle_deja_utilise', entityClass: CategoriePlat::class, identifierFieldNames: ['id'])]
final class SaisieCategorie
{
    /** Identifiant de la catégorie modifiée ; nul à la création. */
    public ?int $id = null;

    #[Assert\NotBlank(message: 'categorie.libelle_obligatoire')]
    #[Assert\Length(max: 35)]
    public string $libelle = '';

    /** Nombre de plats de la catégorie au plus par commande ; 0 = illimité (RG-7). */
    #[Assert\NotNull(message: 'categorie.limite_obligatoire')]
    #[Assert\Range(notInRangeMessage: 'categorie.limite_hors_limites', min: 0, max: CategoriePlat::LIMITE_MAXIMUM)]
    public ?int $limiteChoix = CategoriePlat::SANS_LIMITE;

    /** Au moins un plat de la catégorie pour valider une commande (RG-8). */
    public bool $obligatoire = false;

    #[Assert\NotNull(message: 'categorie.position_obligatoire')]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(CategoriePlat::POSITION_MAXIMUM)]
    public ?int $position = null;

    /** Nouvelle catégorie : placée après les autres. */
    public static function nouvelle(int $position): self
    {
        $saisie = new self();
        $saisie->position = $position;

        return $saisie;
    }

    public static function depuis(CategoriePlat $categorie): self
    {
        $saisie = new self();
        $saisie->id = $categorie->getId();
        $saisie->libelle = $categorie->getLibelle();
        $saisie->limiteChoix = $categorie->getLimiteChoix();
        $saisie->obligatoire = $categorie->isObligatoire();
        $saisie->position = $categorie->getPosition();

        return $saisie;
    }
}
