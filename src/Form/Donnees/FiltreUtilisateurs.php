<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Enum\RoleUtilisateur;

/**
 * Filtres de la liste des utilisateurs (F2.8, FiltreUtilisateursType), passés dans l'URL : nom ou e-mail, rôle le plus
 * élevé, établissement (ou aucun), actif ou désactivé. Une valeur nulle ne filtre pas.
 */
final class FiltreUtilisateurs
{
    /** Valeur du filtre d'établissement pour les comptes sans établissement. */
    public const string SANS_ETABLISSEMENT = 'aucun';
    public const string ACTIFS = 'actifs';
    public const string DESACTIVES = 'desactives';

    public ?string $recherche = null;

    public ?RoleUtilisateur $role = null;

    /** Identifiant d'un établissement, ou SANS_ETABLISSEMENT. */
    public ?string $etablissement = null;

    /** ACTIFS ou DESACTIVES. */
    public ?string $statut = null;

    /** Texte recherché, sans espaces autour ; nul s'il est vide. */
    public function getTexteRecherche(): ?string
    {
        $texte = trim((string) $this->recherche);

        return '' === $texte ? null : $texte;
    }

    /**
     * Paramètres d'URL des filtres choisis, pour que la pagination les garde.
     *
     * @return array<string, string>
     */
    public function versParametres(): array
    {
        return array_filter([
            'q' => $this->getTexteRecherche(),
            'role' => $this->role?->value,
            'etablissement' => $this->etablissement,
            'statut' => $this->statut,
        ], static fn (?string $valeur): bool => null !== $valeur);
    }
}
