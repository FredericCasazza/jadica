<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Contrôle d'une adresse de redirection : seul un chemin de l'application est accepté, c'est-à-dire qui commence par
 * une seule barre oblique. « https://… », « //… » et « /\… » (lus comme une autre adresse par les navigateurs)
 * sont refusés, pour qu'une redirection ne mène jamais hors du site.
 */
final class CheminInterne
{
    public static function estSur(?string $chemin): bool
    {
        return null !== $chemin && 1 === preg_match('#^/(?![/\\\\])#', $chemin);
    }
}
