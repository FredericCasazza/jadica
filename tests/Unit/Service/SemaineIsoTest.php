<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\SemaineIso;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Semaines ISO, heure de Paris (planning F3.8, menus du client F4.2).
 */
final class SemaineIsoTest extends TestCase
{
    private const string PARIS = 'Europe/Paris';

    /** @return iterable<string, array{int, int, string|null}> */
    public static function semaines(): iterable
    {
        yield 'semaine ordinaire' => [2026, 51, '2026-12-14'];
        yield 'première semaine, commencée l\'année précédente' => [2026, 1, '2025-12-29'];
        yield '53e semaine d\'une année qui en a 53' => [2026, 53, '2026-12-28'];
        yield '53e semaine d\'une année qui n\'en a que 52' => [2027, 53, null];
        yield 'semaine 0' => [2026, 0, null];
        yield 'semaine 54' => [2026, 54, null];
    }

    #[DataProvider('semaines')]
    public function testLeLundiDUneSemaine(int $annee, int $semaine, ?string $attendu): void
    {
        $lundi = SemaineIso::lundi($annee, $semaine);

        self::assertSame($attendu, $lundi?->format('Y-m-d'));
        if (null !== $lundi) {
            self::assertSame('00:00 '.self::PARIS, $lundi->format('H:i e'));
        }
    }

    public function testLeLundiDeLaSemaineDUnInstantALHeureDeParis(): void
    {
        self::assertSame('2026-12-14 00:00', SemaineIso::lundiDe(new \DateTimeImmutable('2026-12-20 23:30', new \DateTimeZone(self::PARIS)))->format('Y-m-d H:i'), 'Dimanche soir.');
        self::assertSame('2026-12-21 00:00', SemaineIso::lundiDe(new \DateTimeImmutable('2026-12-20 23:30', new \DateTimeZone('UTC')))->format('Y-m-d H:i'), 'Dimanche 23 h 30 UTC = lundi 0 h 30 à Paris.');
    }

    public function testLEcartEntreDeuxSemainesTraverseLesChangementsDHeure(): void
    {
        $reference = new \DateTimeImmutable('2026-03-25 10:00', new \DateTimeZone(self::PARIS));

        self::assertSame(0, SemaineIso::ecart(new \DateTimeImmutable('2026-03-23', new \DateTimeZone(self::PARIS)), $reference));
        self::assertSame(1, SemaineIso::ecart(new \DateTimeImmutable('2026-03-30', new \DateTimeZone(self::PARIS)), $reference), 'Semaine du passage à l\'heure d\'été (29 mars).');
        self::assertSame(32, SemaineIso::ecart(new \DateTimeImmutable('2026-11-02', new \DateTimeZone(self::PARIS)), $reference), 'Après le retour à l\'heure d\'hiver.');
        self::assertSame(-1, SemaineIso::ecart(new \DateTimeImmutable('2026-03-16', new \DateTimeZone(self::PARIS)), $reference));
    }

    /** « Aller à la semaine du… » (ajout à F4.5). */
    public function testLeLundiDUnJourSaisi(): void
    {
        self::assertSame('2026-12-14 00:00 Europe/Paris', SemaineIso::lundiDeSaisie('2026-12-20')?->format('Y-m-d H:i e'), 'Un dimanche : le lundi précédent.');
        self::assertSame('2026-12-14', SemaineIso::lundiDeSaisie('2026-12-14')?->format('Y-m-d'));
        $nouvelAn = SemaineIso::lundiDeSaisie('2026-01-01');
        self::assertNotNull($nouvelAn);
        self::assertSame('2025-12-29', $nouvelAn->format('Y-m-d'), 'Semaine à cheval sur deux années.');
        self::assertSame(['annee' => 2026, 'semaine' => 1], SemaineIso::parametres($nouvelAn));
        self::assertSame(['annee' => 1000, 'semaine' => 1], SemaineIso::parametres(SemaineIso::lundiDeSaisie('1000-01-01') ?? self::fail()), 'Plus petite année acceptée : une adresse de semaine valide.');

        foreach (['', 'demain', '2026-02-30', '2026-13-01', '16/12/2026', '2026-12-16T10:00', '0999-12-16', '20260-12-16', ' 2026-12-16'] as $saisie) {
            self::assertNull(SemaineIso::lundiDeSaisie($saisie), \sprintf('« %s »', $saisie));
        }
    }

    public function testLesParametresDeRoute(): void
    {
        self::assertSame(['annee' => 2026, 'semaine' => 1], SemaineIso::parametres(new \DateTimeImmutable('2025-12-31')), 'L\'année ISO, pas l\'année civile.');
        self::assertSame(['annee' => 2026, 'semaine' => 51], SemaineIso::parametres(new \DateTimeImmutable('2026-12-16')));
    }
}
