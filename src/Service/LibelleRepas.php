<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Repas;
use App\Kernel;

/**
 * Libellé d'un repas dans les messages, notifications et e-mails (heure de Paris) : « vendredi 18 décembre » pour le
 * jour, « vendredi 18 décembre · Déjeuner » pour le repas.
 */
final class LibelleRepas
{
    public static function jour(Repas $repas): string
    {
        $format = new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'EEEE d MMMM');

        return (string) $format->format($repas->getDate() ?? throw new \LogicException('Repas sans date.'));
    }

    public static function de(Repas $repas): string
    {
        return self::jour($repas).' · '.$repas->getPeriode()?->getLibelle();
    }
}
