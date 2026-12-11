<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Enum\StatutCommande;

/**
 * Filtres de la liste des commandes de la gestion (F5.1, FiltreCommandesType), passés dans l'URL (critère) : convive,
 * numéro ou plat recherché, période, établissement de la commande (RG-6), statut (onglets « Tous », « Brouillons »,
 * « Validées », « Annulées »). Une valeur nulle ne filtre pas. La semaine est dans l'adresse de la page.
 */
final class FiltreCommandes
{
    public ?string $recherche = null;

    /** Identifiant d'une période active (RG-19). */
    public ?string $periode = null;

    /** Identifiant d'un établissement actif (RG-19). */
    public ?string $etablissement = null;

    public ?StatutCommande $statut = null;

    /** Texte recherché, sans espaces autour ; nul s'il est vide. */
    public function getTexteRecherche(): ?string
    {
        $texte = trim((string) $this->recherche);

        return '' === $texte ? null : $texte;
    }

    /** Numéro de commande recherché (« 9006 », « #9006 », « n° 9006 ») ; nul si le texte n'est pas un numéro. */
    public function getNumeroRecherche(): ?int
    {
        $texte = $this->getTexteRecherche();
        if (null === $texte || 1 !== preg_match('/^(?:n°\s*|#)?(\d{1,9})$/iu', $texte, $morceaux)) {
            return null;
        }

        return (int) $morceaux[1];
    }

    /**
     * Paramètres d'URL des filtres choisis, pour que la navigation (semaines, onglets, pages) les garde.
     *
     * @return array<string, string>
     */
    public function versParametres(bool $avecStatut = true): array
    {
        return array_filter([
            'q' => $this->getTexteRecherche(),
            'periode' => $this->periode,
            'etablissement' => $this->etablissement,
            'statut' => $avecStatut ? $this->statut?->value : null,
        ], static fn (?string $valeur): bool => null !== $valeur);
    }
}
