<?php

declare(strict_types=1);

namespace App\Form\Donnees;

/**
 * Filtres de la liste des établissements (F3.1, FiltreEtablissementsType), passés dans l'URL : libellé, actifs ou
 * inactifs. Une valeur nulle ne filtre pas.
 */
final class FiltreEtablissements
{
    public const string ACTIFS = 'actifs';
    public const string INACTIFS = 'inactifs';

    public ?string $recherche = null;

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
            'statut' => $this->statut,
        ], static fn (?string $valeur): bool => null !== $valeur);
    }
}
