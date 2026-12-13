<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande jadica:comptes:purger (F6.4) : simulation sans effet, purge, échec d'envoi signalé par le code de retour. */
final class PurgerComptesCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private ?CommandTester $commande = null;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-13 03:15'));

        UtilisateurFactory::new()->client()->create(['email' => 'avertir@exemple.fr', 'derniereConnexion' => new \DateTimeImmutable('2025-12-01 10:00')]);
        $aSupprimer = UtilisateurFactory::new()->client()->create(['email' => 'supprimer@exemple.fr', 'derniereConnexion' => new \DateTimeImmutable('2025-10-01 10:00')]);
        $aSupprimer->avertirDeLInactivite(new \DateTimeImmutable('2026-11-01 03:15'));
        UtilisateurFactory::new()->admin()->create(['email' => 'admin@exemple.fr', 'derniereConnexion' => new \DateTimeImmutable('2025-01-01 10:00')]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    public function testLaSimulationAfficheLesNombresSansRienModifier(): void
    {
        $this->commande()->execute(['--simulation' => true]);

        self::assertSame(Command::SUCCESS, $this->commande()->getStatusCode());
        $sortie = $this->sortie();
        self::assertStringContainsString('Comptes sans connexion depuis 365 jours, avertis 30 jours avant : 1 compte(s) seraient avertis, 1 compte(s) seraient supprimés ; 0 invitation(s) expirée(s) seraient supprimées.', $sortie);
        self::assertStringContainsString('1 compte(s) conservé(s) : dernier administrateur actif.', $sortie);
        self::assertStringContainsString('Simulation : rien n\'a été modifié ni envoyé.', $sortie);
        self::assertSame(3, UtilisateurFactory::count());
        self::assertEmailCount(0);
    }

    public function testLaPurgeAvertitSupprimeEtAfficheLesNombres(): void
    {
        $this->commande()->execute([]);

        self::assertSame(Command::SUCCESS, $this->commande()->getStatusCode());
        self::assertStringContainsString('1 compte(s) avertis, 1 compte(s) supprimés ; 0 invitation(s) expirée(s) supprimées.', $this->sortie());
        self::assertSame(2, UtilisateurFactory::count());
        self::assertEmailCount(2);

        $this->commande()->execute([]);
        self::assertStringContainsString('0 compte(s) avertis, 0 compte(s) supprimés', $this->sortie());
    }

    public function testUnEMailNonEnvoyeFaitEchouerLaCommande(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        self::getContainer()->set(MailerInterface::class, $mailer);

        $this->commande()->execute([]);

        self::assertSame(Command::FAILURE, $this->commande()->getStatusCode());
        self::assertStringContainsString('2 e-mail(s) non envoyé(s) (voir le journal) : les avertissements seront retentés demain.', $this->sortie());
    }

    /** Créée à la première exécution : un faux service d'envoi doit être en place avant. */
    private function commande(): CommandTester
    {
        return $this->commande ??= new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('jadica:comptes:purger'));
    }

    private function sortie(): string
    {
        return (string) preg_replace('/\s*\n\s*([!\[\]A-Z]*\s+|\s*)/', ' ', $this->commande()->getDisplay());
    }
}
