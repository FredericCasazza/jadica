<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Etablissement;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Libellé d'un établissement créé ou modifié (F3.1, EtablissementType) ; le service GestionEtablissements l'applique une
 * fois valide, pour qu'une saisie refusée ne touche jamais l'établissement. Libellé unique : la base compare sans tenir
 * compte des majuscules ni des accents (classement utf8mb4_0900_ai_ci).
 */
#[UniqueEntity(fields: ['libelle'], message: 'etablissement.libelle_deja_utilise', entityClass: Etablissement::class, identifierFieldNames: ['id'])]
final class SaisieEtablissement
{
    /** Identifiant de l'établissement modifié ; nul à la création. */
    public ?int $id = null;

    #[Assert\NotBlank(message: 'etablissement.libelle_obligatoire')]
    #[Assert\Length(max: 255)]
    public string $libelle = '';

    public static function depuis(Etablissement $etablissement): self
    {
        $saisie = new self();
        $saisie->id = $etablissement->getId();
        $saisie->libelle = $etablissement->getLibelle();

        return $saisie;
    }
}
