<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\PurgerCommandesCommand;
use App\Repository\CommandeRepository;
use App\Repository\NotificationRepository;
use App\Service\PurgeCommandes;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande jadica:commandes:purger (F6.2, RG-18) : simulation sans suppression, puis purge. */
final class PurgerCommandesCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private CommandTester $commande;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-12 03:00', new \DateTimeZone('Europe/Paris')));
        $application = new Application(self::bootKernel());
        $this->commande = new CommandTester($application->find('jadica:commandes:purger'));

        $ancien = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-09-12')]);
        CommandeFactory::new()->validee()->create(['repas' => $ancien]);
        CommandeFactory::new()->annulee()->create(['repas' => $ancien]);
        CommandeFactory::createOne(['repas' => RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-09-13')])]);
        NotificationFactory::new()->lue()->create(['dateCreation' => new \DateTimeImmutable('2026-09-01 12:00')]);
        NotificationFactory::createOne(['dateCreation' => new \DateTimeImmutable('2026-12-11 12:00')]);
    }

    public function testLaSimulationAfficheLesNombresSansRienSupprimer(): void
    {
        $this->commande->execute(['--simulation' => true]);

        self::assertSame(Command::SUCCESS, $this->commande->getStatusCode());
        $sortie = $this->sortie();
        self::assertStringContainsString('Conservation de 90 jours, avant le 13/09/2026 : 2 commande(s) et 1 notification(s) seraient supprimées.', $sortie);
        self::assertStringContainsString('Simulation : rien n\'a été supprimé.', $sortie);
        self::assertSame(3, CommandeFactory::count());
        self::assertSame(2, NotificationFactory::count());
    }

    public function testLaPurgeSupprimeEtAfficheLesNombres(): void
    {
        $this->commande->execute([]);

        self::assertSame(Command::SUCCESS, $this->commande->getStatusCode());
        self::assertStringContainsString('Conservation de 90 jours, avant le 13/09/2026 : 2 commande(s) et 1 notification(s) supprimées.', $this->sortie());
        self::assertSame(1, CommandeFactory::count());
        self::assertSame(1, NotificationFactory::count());

        $this->commande->execute([]);
        self::assertStringContainsString(': 0 commande(s) et 0 notification(s) supprimées.', $this->sortie(), 'Relancée, elle ne trouve plus rien.');
    }

    public function testAvecUneDureeDeZeroLaCommandeAnnonceQueRienNEstSupprime(): void
    {
        $purge = new PurgeCommandes(
            self::getContainer()->get(CommandeRepository::class),
            self::getContainer()->get(NotificationRepository::class),
            self::getContainer()->get(EntityManagerInterface::class),
            self::getContainer()->get(ClockInterface::class),
            PurgeCommandes::JAMAIS,
        );
        $application = new Application(self::$kernel ?? self::bootKernel());
        $application->addCommand(new PurgerCommandesCommand($purge));
        $commande = new CommandTester($application->find('jadica:commandes:purger'));

        foreach ([['--simulation' => true], []] as $options) {
            $commande->execute($options);

            self::assertSame(Command::SUCCESS, $commande->getStatusCode());
            self::assertStringContainsString('Conservation illimitée (durée 0) : rien n\'est supprimé.', $commande->getDisplay());
        }
        self::assertSame(3, CommandeFactory::count());
        self::assertSame(2, NotificationFactory::count());
    }

    /** Sortie sur une seule ligne : SymfonyStyle coupe les longs messages. */
    private function sortie(): string
    {
        return (string) preg_replace('/\s*\n\s*(!\s+|\s*)/', ' ', $this->commande->getDisplay());
    }
}
