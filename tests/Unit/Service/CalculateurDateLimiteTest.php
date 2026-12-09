<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Periode;
use App\Service\CalculateurDateLimite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RG-1 : date limite = date du repas + heure de début − délai, en heures d'horloge, à l'heure de Paris. */
final class CalculateurDateLimiteTest extends TestCase
{
    private string $fuseauInitial;

    protected function setUp(): void
    {
        $this->fuseauInitial = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->fuseauInitial);
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function cas(): iterable
    {
        yield 'déjeuner, 24 h avant' => ['2026-12-15', '12:00', 24, '2026-12-14 12:00:00 +01:00'];
        yield 'dîner, 48 h avant' => ['2026-12-15', '19:30', 48, '2026-12-13 19:30:00 +01:00'];
        yield 'délai nul : l\'heure du repas' => ['2026-12-15', '12:00', 0, '2026-12-15 12:00:00 +01:00'];
        yield 'délai en heures, pas en jours' => ['2026-12-15', '12:00', 14, '2026-12-14 22:00:00 +01:00'];
        yield 'changement de mois' => ['2026-12-01', '12:00', 24, '2026-11-30 12:00:00 +01:00'];
        yield 'changement d\'année' => ['2027-01-01', '12:00', 48, '2026-12-30 12:00:00 +01:00'];
        yield 'année bissextile' => ['2028-03-01', '12:00', 24, '2028-02-29 12:00:00 +01:00'];
        yield 'heure d\'été, repas le jour du passage' => ['2026-03-29', '12:00', 24, '2026-03-28 12:00:00 +01:00'];
        yield 'heure d\'été, repas le lendemain du passage' => ['2026-03-30', '12:00', 48, '2026-03-28 12:00:00 +01:00'];
        yield 'heure d\'hiver, repas le jour du retour' => ['2026-10-25', '12:00', 24, '2026-10-24 12:00:00 +02:00'];
        yield 'heure d\'hiver, délai traversant la nuit du retour' => ['2026-10-26', '19:00', 48, '2026-10-24 19:00:00 +02:00'];
        yield 'en été' => ['2026-07-14', '12:15', 24, '2026-07-13 12:15:00 +02:00'];
    }

    #[DataProvider('cas')]
    public function testLaDateLimiteSeCompteEnHeuresDHorlogeAParis(string $date, string $heure, int $delai, string $attendue): void
    {
        $dateLimite = new CalculateurDateLimite()->calculer(new \DateTimeImmutable($date), $this->periode($heure, $delai));

        self::assertSame($attendue, $dateLimite->format('Y-m-d H:i:s P'));
        self::assertSame('Europe/Paris', $dateLimite->getTimezone()->getName());
    }

    public function testLeResultatNeDependPasDuFuseauDuServeur(): void
    {
        date_default_timezone_set('Pacific/Auckland');

        $dateLimite = new CalculateurDateLimite()->calculer(new \DateTimeImmutable('2026-12-15'), $this->periode('12:00', 24));

        self::assertSame('2026-12-14 12:00:00 +01:00', $dateLimite->format('Y-m-d H:i:s P'));
    }

    public function testSeuleLHeureDeLaPeriodeCompteEtPasSaDate(): void
    {
        // Relue depuis une colonne TIME, l'heure de début porte la date du 1er janvier 1970.
        $periode = (new Periode())->setHeureDebut(new \DateTimeImmutable('1970-01-01 19:30:00'))->setDelaiReservation(24);

        $dateLimite = new CalculateurDateLimite()->calculer(new \DateTimeImmutable('2026-12-15 08:45'), $periode);

        self::assertSame('2026-12-14 19:30:00', $dateLimite->format('Y-m-d H:i:s'));
    }

    public function testUnePeriodeSansHeureDeDebutEstRefusee(): void
    {
        $this->expectException(\LogicException::class);

        new CalculateurDateLimite()->calculer(new \DateTimeImmutable('2026-12-15'), new Periode());
    }

    private function periode(string $heure, int $delai): Periode
    {
        return (new Periode())->setHeureDebut(new \DateTimeImmutable($heure))->setDelaiReservation($delai);
    }
}
