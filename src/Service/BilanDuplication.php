<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Periode;
use App\Entity\Repas;

/**
 * Bilan d'une duplication (F3.8, DuplicationRepas, RG-12) : les repas créés, les cases ignorées (jour passé, période
 * suspendue, établissements déjà servis) et ce qui n'a pas été copié (plats suspendus ou de catégorie suspendue,
 * établissements désactivés : RG-19). Une case dont seuls certains établissements étaient déjà servis est copiée pour
 * les autres, et figure aussi parmi les cases ignorées, avec les établissements écartés.
 */
final readonly class BilanDuplication
{
    public const string JOUR_PASSE = 'jour_passe';
    public const string PERIODE_SUSPENDUE = 'periode_suspendue';
    public const string DEJA_SERVI = 'deja_servi';

    /**
     * @param list<Repas>                                                                                           $copies
     * @param list<array{date: \DateTimeImmutable, periode: Periode, raison: string, etablissements: list<string>}> $ignorees
     * @param list<string>                                                                                          $platsEcartes          libellés, sans doublon
     * @param list<string>                                                                                          $etablissementsEcartes libellés, sans doublon
     */
    public function __construct(
        public array $copies,
        public array $ignorees,
        public array $platsEcartes,
        public array $etablissementsEcartes,
    ) {
    }
}
