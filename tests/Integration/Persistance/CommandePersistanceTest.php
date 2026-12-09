<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Enregistrement des commandes (F1.4). */
final class CommandePersistanceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testUneCommandeEstEnregistreeEtRelueAvecSesPlats(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $nice = EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);
        $categorie = CategoriePlatFactory::createOne(['libelle' => 'Plat']);
        $repas = RepasFactory::new()->pour($nice)->avecPlats(
            PlatFactory::createOne(['libelle' => 'Blanquette', 'categorie' => $categorie]),
            PlatFactory::createOne(['libelle' => 'Colin', 'categorie' => $categorie]),
        )->create();
        $client = UtilisateurFactory::new()->client($nice)->create();

        $id = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes())->validee()
            ->create(['utilisateur' => $client, 'repas' => $repas, 'remarque' => 'Sans sel'])->getId();

        $commande = $this->relire($id);
        self::assertSame($client->getId(), $commande->getUtilisateur()->getId());
        self::assertSame($repas->getId(), $commande->getRepas()->getId());
        self::assertSame('Caserne de Nice', $commande->getEtablissement()->getLibelle()); // RG-6
        self::assertSame('Caserne de Nice', $commande->getUtilisateur()->getEtablissement()?->getLibelle());
        self::assertSame(StatutCommande::Validee, $commande->getStatut());
        self::assertSame(['Blanquette', 'Colin'], $commande->getPlatsChoisis()->map(static fn ($p): string => $p->getPlat()->getLibelle())->getValues());
        self::assertSame('Sans sel', $commande->getRemarque());
        self::assertSame('2026-12-09 10:00:00', $commande->getDateCreation()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-09 10:00:00', $commande->getDateValidation()?->format('Y-m-d H:i:s'));
        self::assertNull($commande->getDateAnnulation());
    }

    public function testUnUtilisateurNAQuUneCommandeParRepas(): void
    {
        $commande = CommandeFactory::createOne();
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);

        // RG-5 : contrainte unique en base.
        $gestionnaire->persist(new Commande($commande->getUtilisateur(), $commande->getRepas()));

        $this->expectException(UniqueConstraintViolationException::class);
        $gestionnaire->flush();
    }

    public function testUnUtilisateurPeutCommanderPlusieursRepasEtUnRepasEtreCommandeParPlusieurs(): void
    {
        $client = UtilisateurFactory::new()->client()->create();
        $repas = RepasFactory::createOne();

        CommandeFactory::createOne(['utilisateur' => $client]);
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => $repas]);
        CommandeFactory::createOne(['repas' => $repas]);

        self::assertSame(3, CommandeFactory::repository()->count());
    }

    public function testUnPlatRetireDuRepasEstRetireDesCommandes(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne())->create();
        [$premier, $second] = $repas->getPlatsProposes()->getValues();
        $commande = CommandeFactory::new()->avecPlats($premier, $second)->create(['repas' => $repas]);
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);

        $repas->retirerPlatPropose($premier);
        $gestionnaire->flush();

        self::assertSame([$second->getId()], $this->relire($commande->getId())->getPlatsChoisis()->map(static fn ($p): ?int => $p->getId())->getValues());
    }

    public function testUnRepasCommandeNePeutPasEtreSupprimeParMegarde(): void
    {
        $commande = CommandeFactory::createOne();
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);

        // Ce qu'il advient des commandes est décidé par la suppression d'un repas (RG-13, F3.7).
        $gestionnaire->remove($commande->getRepas());

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $gestionnaire->flush();
    }

    public function testLEtablissementDeLUtilisateurEstFacultatif(): void
    {
        $utilisateur = UtilisateurFactory::createOne();

        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->clear();

        self::assertNull($gestionnaire->find(Utilisateur::class, $utilisateur->getId())?->getEtablissement());
    }

    public function testLaRemarqueEstLimiteeA140Caracteres(): void
    {
        $commande = CommandeFactory::new()->withoutPersisting()->create();
        $validateur = self::getContainer()->get(ValidatorInterface::class);

        self::assertCount(0, $validateur->validate($commande->setRemarque(str_repeat('é', 140))));

        $violations = $validateur->validate($commande->setRemarque(str_repeat('é', 141)));
        self::assertCount(1, $violations);
        self::assertSame('remarque', $violations->get(0)->getPropertyPath());
    }

    private function relire(?int $id): Commande
    {
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->clear();
        $commande = $gestionnaire->find(Commande::class, $id);
        self::assertNotNull($commande);

        return $commande;
    }
}
