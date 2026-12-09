<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Enregistrement des repas et des plats proposés (F1.3). */
final class RepasPersistanceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testUnRepasEstEnregistreEtReluAvecSesPlatsDansLOrdre(): void
    {
        $nice = EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);
        $cannes = EtablissementFactory::createOne(['libelle' => 'Caserne de Cannes']);
        $periode = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        $plats = CategoriePlatFactory::createOne(['libelle' => 'Plat']);
        $blanquette = PlatFactory::createOne(['libelle' => 'Blanquette', 'categorie' => $plats]);
        $colin = PlatFactory::createOne(['libelle' => 'Colin', 'categorie' => $plats]);

        $id = RepasFactory::new()->pour($nice, $cannes)->avecPlats($colin, $blanquette)
            ->create(['date' => new \DateTimeImmutable('2026-12-15'), 'periode' => $periode])->getId();

        $repas = $this->relire($id);

        self::assertSame('2026-12-15', $repas->getDate()?->format('Y-m-d'));
        self::assertSame('Dîner', $repas->getPeriode()?->getLibelle());
        self::assertSame(['Caserne de Nice', 'Caserne de Cannes'], $repas->getEtablissements()->map(static fn ($e): string => $e->getLibelle())->getValues());
        self::assertSame('2026-12-14 19:00:00', $repas->getDateLimite()?->format('Y-m-d H:i:s')); // RG-1
        self::assertFalse($repas->isPublie()); // RG-2
        self::assertSame(['Colin', 'Blanquette'], $repas->getPlatsProposes()->map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle())->getValues());
        self::assertSame('Colin', $repas->getPlatDuJour()?->getPlat()->getLibelle());
    }

    public function testLesDatesDeCreationEtDeModificationSontRemplies(): void
    {
        $horloge = self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        \assert($horloge instanceof MockClock);
        $repas = RepasFactory::createOne();

        self::assertSame('2026-12-09 10:00:00', $repas->getDateCreation()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-09 10:00:00', $repas->getDateModification()?->format('Y-m-d H:i:s'));

        $horloge->sleep(90);
        $repas->setPublie(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $relu = $this->relire($repas->getId());
        self::assertSame('2026-12-09 10:00:00', $relu->getDateCreation()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-09 10:01:30', $relu->getDateModification()?->format('Y-m-d H:i:s'));
    }

    public function testUnPlatProposeRetireEstSupprimeDeLaBase(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne())->create();
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);

        $repas->retirerPlatPropose($repas->getPlatsProposes()->first() ?: throw new \LogicException());
        $gestionnaire->flush();

        self::assertSame(1, $gestionnaire->getRepository(PlatRepas::class)->count([]));
    }

    public function testLaBaseRefuseDeuxFoisLeMemePlatDansUnRepas(): void
    {
        $plat = PlatFactory::createOne();
        $repas = RepasFactory::new()->avecPlats($plat)->create();
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        // Contournement volontaire de Repas::proposerPlat(), qui l'empêche.
        $gestionnaire->persist(new PlatRepas($repas, $plat, 1));

        $this->expectException(UniqueConstraintViolationException::class);
        $gestionnaire->flush();
    }

    public function testUneDateLimiteDEteEstRelueALaMemeHeure(): void
    {
        $repas = RepasFactory::createOne(['dateLimite' => new \DateTimeImmutable('2026-07-13 10:00:00', new \DateTimeZone('UTC'))]);

        $relu = $this->relire($repas->getId());

        self::assertSame('2026-07-13 12:00:00 +02:00', $relu->getDateLimite()?->format('Y-m-d H:i:s P'));
    }

    public function testSupprimerUnRepasSupprimeSesPlatsProposesEtSesEtablissements(): void
    {
        $etablissement = EtablissementFactory::createOne();
        $plat = PlatFactory::createOne();
        $repas = RepasFactory::new()->pour($etablissement)->avecPlats($plat)->create();
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);

        $gestionnaire->remove($repas);
        $gestionnaire->flush();

        $connexion = $gestionnaire->getConnection();
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM plat_repas'));
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM repas_etablissement'));
        // Le plat et l'établissement, référentiels, restent.
        self::assertSame(1, (int) $connexion->fetchOne('SELECT COUNT(*) FROM plat'));
        self::assertSame(1, (int) $connexion->fetchOne('SELECT COUNT(*) FROM etablissement'));
    }

    public function testLeMemePlatPeutEtreProposeDansDeuxRepas(): void
    {
        $plat = PlatFactory::createOne();

        RepasFactory::new()->avecPlats($plat)->many(2)->create();

        self::assertSame(2, self::getContainer()->get(EntityManagerInterface::class)->getRepository(PlatRepas::class)->count(['plat' => $plat]));
    }

    private function relire(?int $id): Repas
    {
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->clear();
        $repas = $gestionnaire->find(Repas::class, $id);
        self::assertNotNull($repas);

        return $repas;
    }
}
