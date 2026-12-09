<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Periode;
use App\Kernel;

/**
 * RG-1 : date limite de réservation d'un repas = date du repas, à l'heure de début de la période,
 * moins le délai de réservation de la période.
 *
 * Le délai se compte en heures d'horloge, à l'heure de Paris : un repas à 12 h avec 24 h de délai ferme
 * la veille à 12 h, même la nuit d'un changement d'heure (décision du responsable du projet, comme
 * l'ancienne application).
 */
final class CalculateurDateLimite
{
    public function calculer(\DateTimeInterface $dateRepas, Periode $periode): \DateTimeImmutable
    {
        $heureDebut = $periode->getHeureDebut() ?? throw new \LogicException('La période n\'a pas d\'heure de début.');

        // Seule l'heure de la période compte : relue depuis la base, elle porte la date du 1er janvier 1970.
        $horloge = $dateRepas->format('Y-m-d').' '.$heureDebut->format('H:i:s');

        // Le recul se fait sur le cadran : en UTC, sans changement d'heure, puis on relit l'heure obtenue à Paris.
        $cadran = new \DateTimeImmutable($horloge, new \DateTimeZone('UTC'))
            ->modify(\sprintf('-%d hours', $periode->getDelaiReservation()));

        return new \DateTimeImmutable($cadran->format('Y-m-d H:i:s'), new \DateTimeZone(Kernel::FUSEAU));
    }
}
