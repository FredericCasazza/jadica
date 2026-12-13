<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Tests\Factory\UtilisateurFactory;
use App\Tests\Outillage\AncienneBase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Commande jadica:donnees:importer (F6.5) : confirmation avant d'effacer la nouvelle base, rapport de l'import. */
final class ImporterDonneesCommandTest extends KernelTestCase
{
    use AncienneBase;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::preparerAncienneBase();
        self::ancienneLigne('establishment', ['id' => 1, 'label' => 'Caserne Magnan', 'enable' => 1]);
        self::ancienneLigne('establishment', ['id' => 2, 'label' => 'Ancienne caserne', 'enable' => 0]);
        self::ancienneLigne('user', ['id' => 1, 'establishment_id' => 1, 'email' => 'client@exemple.fr', 'lastname' => 'Nom', 'firstname' => 'Prénom', 'roles' => '["ROLE_CLIENT","ROLE_USER"]', 'password' => 'hash']);
        UtilisateurFactory::new()->admin()->create(['email' => 'nouvelle-base@exemple.fr']);
    }

    public function testSansConfirmationRienNEstModifie(): void
    {
        $commande = $this->commande();
        $commande->setInputs(['non']);
        $commande->execute([]);

        self::assertSame(Command::FAILURE, $commande->getStatusCode());
        self::assertStringContainsString('vont être remplacées. Continuer ?', $commande->getDisplay());
        self::assertStringContainsString('Import abandonné : rien n\'a été modifié.', $commande->getDisplay());
        self::assertSame('nouvelle-base@exemple.fr', UtilisateurFactory::find(['email' => 'nouvelle-base@exemple.fr'])->getEmail());
    }

    public function testSansInteractionIlFautForcerLImport(): void
    {
        $commande = $this->commande();
        $commande->execute([], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $commande->getStatusCode());
        self::assertSame(1, UtilisateurFactory::count());
    }

    public function testLImportConfirmeAfficheLeRapport(): void
    {
        $commande = $this->commande();
        $commande->setInputs(['y']);
        $commande->execute([]);

        self::assertSame(Command::SUCCESS, $commande->getStatusCode());
        $sortie = preg_replace('/\s+/', ' ', $commande->getDisplay());
        self::assertIsString($sortie);
        self::assertMatchesRegularExpression('/establishment 2 1 1 établissement inactif : 1/', $sortie);
        self::assertMatchesRegularExpression('/user 1 1 0/', $sortie);
        self::assertStringContainsString('0 plat(s) créé(s) à partir des plats proposés dans les repas importés.', $sortie);
        self::assertStringContainsString('Import terminé.', $sortie);
        self::assertSame(['client@exemple.fr'], array_map(static fn ($utilisateur): string => $utilisateur->getEmail(), UtilisateurFactory::all()));
    }

    public function testLOptionForceImporteSansDemander(): void
    {
        $commande = $this->commande();
        $commande->execute(['--force' => true], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $commande->getStatusCode());
        self::assertStringNotContainsString('Continuer ?', $commande->getDisplay());
        self::assertSame(1, UtilisateurFactory::count());
    }

    private function commande(): CommandTester
    {
        return new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('jadica:donnees:importer'));
    }
}
