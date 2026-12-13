<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Résultat de la purge des comptes inactifs (F6.4) ou de sa simulation : comptes avertis et supprimés (ou qui le
 * seraient), comptes épargnés parce que c'est le dernier administrateur actif, e-mails qui n'ont pas pu partir et
 * invitations supprimées.
 */
final readonly class BilanPurgeComptes
{
    public function __construct(
        public int $avertis,
        public int $supprimes,
        public int $epargnes,
        public int $echecsEnvoi,
        public int $invitations,
    ) {
    }
}
