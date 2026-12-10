<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Enum\LabelPlat;

/**
 * Filtres de la liste des fiches plats (F3.4, FiltrePlatsType), passés dans l'URL : libellé, catégorie, label,
 * allergène contenu, actifs ou inactifs. Une valeur nulle ne filtre pas.
 */
final class FiltrePlats
{
    public const string ACTIFS = 'actifs';
    public const string INACTIFS = 'inactifs';

    public ?string $recherche = null;

    /** Identifiant d'une catégorie (désactivées comprises). */
    public ?string $categorie = null;

    public ?LabelPlat $label = null;

    /** Identifiant d'un allergène : les plats qui le contiennent. */
    public ?string $allergene = null;

    /** ACTIFS ou INACTIFS. */
    public ?string $statut = null;

    /** Texte recherché, sans espaces autour ; nul s'il est vide. */
    public function getTexteRecherche(): ?string
    {
        $texte = trim((string) $this->recherche);

        return '' === $texte ? null : $texte;
    }

    /**
     * Paramètres d'URL des filtres choisis, pour que la pagination et les boutons de statut les gardent.
     *
     * @return array<string, string>
     */
    public function versParametres(): array
    {
        return array_filter([
            'q' => $this->getTexteRecherche(),
            'categorie' => $this->categorie,
            'label' => $this->label?->value,
            'allergene' => $this->allergene,
            'statut' => $this->statut,
        ], static fn (?string $valeur): bool => null !== $valeur);
    }
}
