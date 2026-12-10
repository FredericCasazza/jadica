<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Etablissement;
use App\Form\Donnees\SaisieEtablissement;
use App\Service\GestionEtablissements;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Gestion des établissements (F3.1) : création, modification du libellé, suspension et réactivation. */
final class GestionEtablissementsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testCreerUnEtablissementActif(): void
    {
        $saisie = new SaisieEtablissement();
        $saisie->libelle = ' CSP Bellerive ';

        $etablissement = $this->gestion()->creer($saisie);

        $enBase = $this->relire($etablissement);
        self::assertSame('CSP Bellerive', $enBase->getLibelle());
        self::assertTrue($enBase->isActif());
    }

    public function testModifierLeLibelle(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $saisie = SaisieEtablissement::depuis($etablissement);
        self::assertSame($etablissement->getId(), $saisie->id);
        $saisie->libelle = 'CSP Bellerive-Centre';

        $this->gestion()->modifier($etablissement, $saisie);

        self::assertSame('CSP Bellerive-Centre', $this->relire($etablissement)->getLibelle());
    }

    public function testSuspendreGardeLesComptesRattaches(): void
    {
        $etablissement = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($etablissement)->create();

        $this->gestion()->changerStatut($etablissement, false);
        $etablissement = $this->relire($etablissement);
        self::assertFalse($etablissement->isActif());
        self::assertSame($etablissement->getId(), UtilisateurFactory::repository()->find($client->getId())?->getEtablissement()?->getId());

        $this->gestion()->changerStatut($etablissement, true);
        self::assertTrue($this->relire($etablissement)->isActif());
    }

    private function gestion(): GestionEtablissements
    {
        return self::getContainer()->get(GestionEtablissements::class);
    }

    private function relire(Etablissement $etablissement): Etablissement
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Etablissement::class, $etablissement->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
