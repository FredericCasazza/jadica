<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Repas;

/**
 * Bilan de « Publier la semaine » (F3.6, GestionRepas::publierSemaine()) : les repas publiés, et ceux laissés en
 * brouillon faute de plat. Les repas déjà publiés ne sont pas comptés.
 */
final readonly class PublicationSemaine
{
    /**
     * @param list<Repas> $publies
     * @param list<Repas> $sansPlat
     */
    public function __construct(
        public array $publies,
        public array $sansPlat,
    ) {
    }
}
