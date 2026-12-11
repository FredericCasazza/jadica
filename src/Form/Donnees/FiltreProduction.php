<?php

declare(strict_types=1);

namespace App\Form\Donnees;

/**
 * Filtres de la synthèse de production (F5.2, FiltreProductionType), passés dans l'URL : jour, période (toutes si nulle,
 * décision de F5.2), établissement de la commande (RG-6 ; tous si nul).
 */
final class FiltreProduction
{
    /** Jour choisi ; nul : aujourd'hui. */
    public ?\DateTimeImmutable $date = null;

    /** Identifiant d'une période active (RG-19). */
    public ?string $periode = null;

    /** Identifiant d'un établissement actif (RG-19). */
    public ?string $etablissement = null;

    /**
     * Paramètres d'URL de la période et de l'établissement choisis, pour que la navigation (jours, onglets) les garde.
     *
     * @return array<string, string>
     */
    public function versParametres(): array
    {
        return array_filter([
            'periode' => $this->periode,
            'etablissement' => $this->etablissement,
        ], static fn (?string $valeur): bool => null !== $valeur);
    }
}
