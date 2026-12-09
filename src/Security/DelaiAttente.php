<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\RateLimiter\RateLimit;

/** Délai avant un nouvel essai quand une limite (RateLimiter) est atteinte, pour le message d'attente. */
final class DelaiAttente
{
    /** Nombre de minutes à patienter, arrondi à la minute supérieure, au moins 1. */
    public static function enMinutes(RateLimit $limite, \DateTimeImmutable $maintenant): int
    {
        return max(1, (int) ceil(($limite->getRetryAfter()->getTimestamp() - $maintenant->getTimestamp()) / 60));
    }
}
