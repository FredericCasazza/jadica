<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\CommandeRepository;
use App\Repository\NotificationRepository;
use App\Service\PurgeCommandes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Premier jour conservé de la purge (F6.2, RG-18) : aujourd'hui, heure de Paris, moins la durée ; 0 = jamais. */
final class PurgeCommandesTest extends TestCase
{
    /** @return iterable<string, array{string, int, string}> maintenant, durée, premier jour conservé (heure de Paris) */
    public static function jours(): iterable
    {
        yield '90 jours' => ['2026-12-12 10:00 Europe/Paris', 90, '2026-09-13'];
        yield 'un jour' => ['2026-12-12 10:00 Europe/Paris', 1, '2026-12-11'];
        yield 'minuit à Paris' => ['2026-12-12 00:00 Europe/Paris', 90, '2026-09-13'];
        yield 'encore la veille à Paris' => ['2026-12-11 22:59 UTC', 90, '2026-09-12'];
        yield 'déjà le lendemain à Paris' => ['2026-12-11 23:00 UTC', 90, '2026-09-13'];
        yield 'à travers le changement d\'heure' => ['2027-04-01 08:00 Europe/Paris', 7, '2027-03-25'];
    }

    #[DataProvider('jours')]
    public function testLePremierJourConserveEstAujourdhuiMoinsLaDureeAMinuitHeureDeParis(string $maintenant, int $duree, string $attendu): void
    {
        $jour = $this->purge($duree, $maintenant)->premierJourConserve();

        self::assertNotNull($jour);
        self::assertSame($attendu.' 00:00:00 Europe/Paris', $jour->format('Y-m-d H:i:s e'));
    }

    public function testUneDureeDeZeroNeSupprimeRienSansInterrogerLaBase(): void
    {
        $commandes = $this->createMock(CommandeRepository::class);
        $commandes->expects(self::never())->method(self::anything());
        $notifications = $this->createMock(NotificationRepository::class);
        $notifications->expects(self::never())->method(self::anything());
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method(self::anything());
        $purge = new PurgeCommandes($commandes, $notifications, $entityManager, new MockClock(), PurgeCommandes::JAMAIS);

        self::assertNull($purge->premierJourConserve());
        foreach ([$purge->simuler(), $purge->purger()] as $bilan) {
            self::assertNull($bilan->premierJourConserve);
            self::assertSame(0, $bilan->commandes);
            self::assertSame(0, $bilan->notifications);
        }
    }

    public function testUneDureeNegativeEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('-1 jours');

        $this->purge(-1);
    }

    private function purge(int $duree, string $maintenant = '2026-12-12 10:00 Europe/Paris'): PurgeCommandes
    {
        return new PurgeCommandes(
            $this->createStub(CommandeRepository::class),
            $this->createStub(NotificationRepository::class),
            $this->createStub(EntityManagerInterface::class),
            new MockClock(new \DateTimeImmutable($maintenant)),
            $duree,
        );
    }
}
