<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Periode;
use App\Entity\Repas;
use App\Form\Donnees\SaisiePeriode;
use App\Service\GestionPeriodes;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Gestion des périodes (F3.2) : création, modification, suspension et réactivation. */
final class GestionPeriodesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testCreerUnePeriodeActive(): void
    {
        $saisie = SaisiePeriode::nouvelle(3);
        $saisie->libelle = ' Dîner ';
        $saisie->heureDebut = new \DateTimeImmutable('19:30');
        $saisie->delaiReservation = 24;

        $periode = $this->relire($this->gestion()->creer($saisie));

        self::assertSame('Dîner', $periode->getLibelle());
        self::assertSame('19:30', $periode->getHeureDebut()?->format('H:i'));
        self::assertSame(24, $periode->getDelaiReservation());
        self::assertSame(3, $periode->getPosition());
        self::assertTrue($periode->isActif());
    }

    public function testModifierUnePeriode(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create();
        $saisie = SaisiePeriode::depuis($periode);
        self::assertSame($periode->getId(), $saisie->id);
        self::assertSame(48, $saisie->delaiReservation);
        $saisie->libelle = 'Midi';
        $saisie->heureDebut = new \DateTimeImmutable('11:45');
        $saisie->delaiReservation = 0;
        $saisie->position = 4;

        $this->gestion()->modifier($periode, $saisie);

        $periode = $this->relire($periode);
        self::assertSame('Midi', $periode->getLibelle());
        self::assertSame('11:45', $periode->getHeureDebut()?->format('H:i'));
        self::assertSame(0, $periode->getDelaiReservation());
        self::assertSame(4, $periode->getPosition());
    }

    /** Critère : changer le délai (ou l'heure) n'affecte pas les repas déjà créés (RG-1, date limite enregistrée). */
    public function testModifierLaPeriodeNeTouchePasLaDateLimiteDesRepasExistants(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $repas = RepasFactory::createOne(['date' => new \DateTimeImmutable('2027-03-10'), 'periode' => $periode]);
        self::assertSame('2027-03-09 12:00', $repas->getDateLimite()?->format('Y-m-d H:i'));

        $saisie = SaisiePeriode::depuis($periode);
        $saisie->delaiReservation = 72;
        $saisie->heureDebut = new \DateTimeImmutable('11:00');
        $this->gestion()->modifier($periode, $saisie);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Repas::class, $repas->getId());
        self::assertSame('2027-03-09 12:00', $enBase?->getDateLimite()?->format('Y-m-d H:i'));
        self::assertSame(72, $enBase->getPeriode()?->getDelaiReservation(), 'La période, elle, est bien modifiée.');
    }

    public function testUneSaisieIncompleteEstRefusee(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create();
        $saisie = SaisiePeriode::depuis($periode);
        $saisie->heureDebut = null;

        $this->expectException(\LogicException::class);
        $this->gestion()->modifier($periode, $saisie);
    }

    public function testSuspendreEtReactiverUnePeriode(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create();
        $repas = RepasFactory::createOne(['periode' => $periode]);

        $this->gestion()->changerStatut($periode, false);
        $periode = $this->relire($periode);
        self::assertFalse($periode->isActif());
        self::assertSame($periode->getId(), self::getContainer()->get(EntityManagerInterface::class)->find(Repas::class, $repas->getId())?->getPeriode()?->getId(), 'Le repas garde sa période.');

        $this->gestion()->changerStatut($periode, true);
        self::assertTrue($this->relire($periode)->isActif());
    }

    private function gestion(): GestionPeriodes
    {
        return self::getContainer()->get(GestionPeriodes::class);
    }

    private function relire(Periode $periode): Periode
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Periode::class, $periode->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
