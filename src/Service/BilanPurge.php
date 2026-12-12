<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Résultat d'une purge (F6.2) ou de sa simulation : premier jour conservé (nul si la purge est désactivée) et nombre de
 * commandes et de notifications supprimées, ou qui le seraient.
 */
final readonly class BilanPurge
{
    public function __construct(
        public ?\DateTimeImmutable $premierJourConserve,
        public int $commandes,
        public int $notifications,
    ) {
    }
}
