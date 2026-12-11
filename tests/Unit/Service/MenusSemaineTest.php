<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Periode;
use App\Entity\Repas;
use App\Enum\EtatCreneau;
use App\Service\MenusSemaine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Action proposée pour un jour des menus (F4.2) : repas du 17 décembre 2026 à 12 h, date limite le 16 à 12 h (RG-9).
 */
final class MenusSemaineTest extends TestCase
{
    /** @return iterable<string, array{EtatCreneau, string, string}> */
    public static function cas(): iterable
    {
        yield 'à commander' => [EtatCreneau::ACommander, '2026-12-15 09:00', 'composer'];
        yield 'brouillon' => [EtatCreneau::Brouillon, '2026-12-15 09:00', 'modifier'];
        yield 'commandé, avant la date limite' => [EtatCreneau::Commande, '2026-12-16 11:59', 'modifier'];
        yield 'commandé, à la date limite' => [EtatCreneau::Commande, '2026-12-16 12:00', 'voir'];
        yield 'clos' => [EtatCreneau::Clos, '2026-12-16 12:00', 'voir'];
        yield 'passé' => [EtatCreneau::Passe, '2026-12-17 12:00', 'voir'];
    }

    #[DataProvider('cas')]
    public function testLActionDuJour(EtatCreneau $etat, string $maintenant, string $attendue): void
    {
        $repas = new Repas()
            ->setDate(new \DateTimeImmutable('2026-12-17'))
            ->setPeriode(new Periode()->setHeureDebut(new \DateTimeImmutable('12:00')))
            ->setDateLimite(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));

        self::assertSame($attendue, MenusSemaine::action($etat, $repas, new \DateTimeImmutable($maintenant, new \DateTimeZone('Europe/Paris'))));
    }
}
