<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Notification;
use App\Entity\Repas;
use App\Repository\CommandeRepository;
use App\Repository\NotificationRepository;
use App\Service\PurgeCommandes;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Purge des commandes (F6.2, RG-18) avec la durée configurée (90 jours) : le 12 décembre 2026, le premier jour conservé
 * est le 13 septembre 2026. Commandes de tous statuts et leurs plats choisis supprimés, repas conservés ; notifications,
 * lues ou non, d'avant ce jour supprimées (décision de l'analyse) ; durée 0 : rien n'est supprimé.
 */
final class PurgeCommandesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PREMIER_JOUR_CONSERVE = '2026-09-13';

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-12 10:00', new \DateTimeZone('Europe/Paris')));
    }

    public function testLaDureeConfigureeEstDe90Jours(): void
    {
        self::assertSame(90, $this->purge()->getDureeConservation());
        self::assertEquals(new \DateTimeImmutable(self::PREMIER_JOUR_CONSERVE.' 00:00', new \DateTimeZone('Europe/Paris')), $this->purge()->premierJourConserve());
    }

    public function testLesCommandesDesRepasDAvantLePremierJourConserveSontSupprimeesTousStatutsConfondus(): void
    {
        $ancien = $this->repas('2026-09-12');
        $limite = $this->repas(self::PREMIER_JOUR_CONSERVE);
        $tresAncien = $this->repas('2024-01-01');
        $aVenir = $this->repas('2026-12-20');
        $plats = $ancien->getPlatsProposes()->getValues();
        CommandeFactory::new()->avecPlats(...$plats)->validee()->create(['repas' => $ancien]);
        CommandeFactory::new()->avecPlats(...$plats)->create(['repas' => $ancien]);
        CommandeFactory::new()->avecPlats(...$plats)->annulee()->create(['repas' => $ancien]);
        CommandeFactory::new()->validee()->create(['repas' => $tresAncien]);
        $gardees = [
            CommandeFactory::new()->avecPlats(...$limite->getPlatsProposes()->getValues())->validee()->create(['repas' => $limite])->getId(),
            CommandeFactory::new()->create(['repas' => $limite])->getId(),
            CommandeFactory::new()->validee()->create(['repas' => $aVenir])->getId(),
        ];
        $this->entityManager()->clear();

        $bilan = $this->purge()->purger();

        self::assertSame(4, $bilan->commandes);
        self::assertEquals(new \DateTimeImmutable(self::PREMIER_JOUR_CONSERVE.' 00:00', new \DateTimeZone('Europe/Paris')), $bilan->premierJourConserve);
        self::assertSame(0, $this->entityManager()->getUnitOfWork()->size(), 'Aucune commande chargée en mémoire (D-8).');
        $restantes = array_map(static fn (Commande $commande): ?int => $commande->getId(), $this->entityManager()->getRepository(Commande::class)->findAll());
        sort($gardees);
        sort($restantes);
        self::assertSame($gardees, $restantes, 'Le repas du premier jour conservé et les repas à venir gardent leurs commandes.');
        self::assertSame(2, $this->nombreDePlatsChoisis(), 'Les plats choisis des commandes supprimées suivent (ON DELETE CASCADE).');
        self::assertCount(4, $this->entityManager()->getRepository(Repas::class)->findAll(), 'Les repas sont conservés.');
    }

    public function testLesNotificationsDAvantLePremierJourConserveSontSupprimeesLuesOuNon(): void
    {
        $avant = new \DateTimeImmutable('2026-09-12 23:59:59');
        NotificationFactory::createOne(['dateCreation' => $avant]);
        NotificationFactory::new()->lue()->create(['dateCreation' => $avant]);
        NotificationFactory::createOne(['dateCreation' => new \DateTimeImmutable('2025-01-01 08:00')]);
        $gardees = [
            NotificationFactory::createOne(['dateCreation' => new \DateTimeImmutable(self::PREMIER_JOUR_CONSERVE.' 00:00')])->getId(),
            NotificationFactory::new()->lue()->create(['dateCreation' => new \DateTimeImmutable('2026-12-12 09:00')])->getId(),
        ];

        $bilan = $this->purge()->purger();

        self::assertSame(3, $bilan->notifications);
        self::assertSame(0, $bilan->commandes);
        $restantes = array_map(static fn (Notification $notification): ?int => $notification->getId(), $this->entityManager()->getRepository(Notification::class)->findAll());
        sort($gardees);
        sort($restantes);
        self::assertSame($gardees, $restantes);
    }

    public function testLaSimulationCompteSansRienSupprimer(): void
    {
        $ancien = $this->repas('2026-09-12');
        CommandeFactory::new()->validee()->create(['repas' => $ancien]);
        CommandeFactory::new()->annulee()->create(['repas' => $ancien]);
        CommandeFactory::createOne(['repas' => $this->repas(self::PREMIER_JOUR_CONSERVE)]);
        NotificationFactory::new()->lue()->create(['dateCreation' => new \DateTimeImmutable('2026-09-01 12:00')]);
        NotificationFactory::createOne(['dateCreation' => new \DateTimeImmutable('2026-12-01 12:00')]);

        $bilan = $this->purge()->simuler();

        self::assertSame(2, $bilan->commandes);
        self::assertSame(1, $bilan->notifications);
        self::assertEquals(new \DateTimeImmutable(self::PREMIER_JOUR_CONSERVE.' 00:00', new \DateTimeZone('Europe/Paris')), $bilan->premierJourConserve);
        self::assertSame(3, CommandeFactory::count());
        self::assertSame(2, NotificationFactory::count());
    }

    public function testUneDureeDeZeroNeSupprimeRien(): void
    {
        CommandeFactory::new()->validee()->create(['repas' => $this->repas('2020-01-01')]);
        NotificationFactory::new()->lue()->create(['dateCreation' => new \DateTimeImmutable('2020-01-01 12:00')]);
        $purge = new PurgeCommandes(
            self::getContainer()->get(CommandeRepository::class),
            self::getContainer()->get(NotificationRepository::class),
            $this->entityManager(),
            self::getContainer()->get(ClockInterface::class),
            PurgeCommandes::JAMAIS,
        );

        foreach ([$purge->simuler(), $purge->purger()] as $bilan) {
            self::assertNull($bilan->premierJourConserve);
            self::assertSame(0, $bilan->commandes);
            self::assertSame(0, $bilan->notifications);
        }
        self::assertSame(1, CommandeFactory::count());
        self::assertSame(1, NotificationFactory::count());
    }

    private function repas(string $date): Repas
    {
        return RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne())->create(['date' => new \DateTimeImmutable($date)]);
    }

    private function nombreDePlatsChoisis(): int
    {
        $connexion = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connexion);
        $nombre = $connexion->fetchOne('SELECT COUNT(*) FROM commande_plat_repas');

        return (int) $nombre;
    }

    private function purge(): PurgeCommandes
    {
        $purge = self::getContainer()->get(PurgeCommandes::class);
        self::assertInstanceOf(PurgeCommandes::class, $purge);

        return $purge;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
