<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Fuseau de toutes les dates de l'application (repas, dates limites, commandes), quel que soit le serveur. */
    public const string FUSEAU = 'Europe/Paris';

    public function boot(): void
    {
        date_default_timezone_set(self::FUSEAU);

        parent::boot();
    }
}
