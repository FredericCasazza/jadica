<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Etablissement;
use App\Repository\RepasRepository;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Repas (F3.5) : unicité date + période + établissement, fiche chargée en une requête, liste des repas à venir
 * paginée sans N+1.
 */
final class RepasRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLesEtablissementsQuiOntDejaUnRepasSontTrouves(): void
    {
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice-Ouest']);
        $cannes = EtablissementFactory::createOne(['libelle' => 'Cannes']);
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $jour = new \DateTimeImmutable('2026-12-15');
        $existant = RepasFactory::new()->pour($nice, $magnan)->create(['date' => $jour, 'periode' => $dejeuner]);
        RepasFactory::new()->pour($cannes)->create(['date' => $jour, 'periode' => $diner]);
        RepasFactory::new()->pour($cannes)->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => $dejeuner]);

        self::assertSame(['Magnan', 'Nice-Ouest'], $this->libelles($this->depot()->trouverEtablissementsEnConflit($jour, $dejeuner, [$cannes, $nice, $magnan])));
        self::assertSame([], $this->depot()->trouverEtablissementsEnConflit($jour, $dejeuner, [$cannes]), 'Autre période, autre jour : pas de conflit.');
        self::assertSame([], $this->depot()->trouverEtablissementsEnConflit($jour, $dejeuner, []));
        self::assertSame([], $this->depot()->trouverEtablissementsEnConflit($jour, $dejeuner, [$nice, $magnan], $existant), 'Le repas modifié ne compte pas (F3.7).');
    }

    public function testLaFicheChargeToutEnUneRequete(): void
    {
        $repas = RepasFactory::new()->avecPlats(
            PlatFactory::new()->avecAllergenes('lait')->create(),
            PlatFactory::createOne(),
        )->pour(EtablissementFactory::createOne(), EtablissementFactory::createOne())->create();
        $this->entityManager()->clear();

        $fiche = $this->depot()->trouverFiche((int) $repas->getId());

        self::assertNotNull($fiche);
        self::assertCount(2, $fiche->getPlatsProposes());
        foreach ([$fiche->getEtablissements(), $fiche->getPlatsProposes()] as $collection) {
            self::assertInstanceOf(PersistentCollection::class, $collection);
            self::assertTrue($collection->isInitialized());
        }
        foreach ($fiche->getPlatsProposes() as $propose) {
            self::assertFalse($this->entityManager()->isUninitializedObject($propose->getPlat()->getCategorie()));
            $allergenes = $propose->getPlat()->getAllergenes();
            self::assertInstanceOf(PersistentCollection::class, $allergenes);
            self::assertTrue($allergenes->isInitialized(), 'Allergènes chargés avec la fiche (pas de N+1).');
        }
        self::assertNull($this->depot()->trouverFiche((int) $repas->getId() + 100));
    }

    /** F3.6 : repas non publiés entre deux dates incluses, plats proposés chargés avec eux (pas de N+1). */
    public function testLesRepasNonPubliesDUneSemaineSontTrouvesAvecLeursPlats(): void
    {
        $plat = PlatFactory::createOne();
        $mardi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-15')]);
        $lundi = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-14')]);
        $dimanche = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-20')]);
        RepasFactory::new()->publie()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-16')]);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-13')]);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-21')]);
        $this->entityManager()->clear();

        $trouves = $this->depot()->trouverNonPubliesEntre(new \DateTimeImmutable('2026-12-14'), new \DateTimeImmutable('2026-12-20'));

        self::assertSame([$lundi->getId(), $mardi->getId(), $dimanche->getId()], array_map(static fn ($r): ?int => $r->getId(), $trouves));
        foreach ($trouves as $repas) {
            $plats = $repas->getPlatsProposes();
            self::assertInstanceOf(PersistentCollection::class, $plats);
            self::assertTrue($plats->isInitialized());
        }
        self::assertCount(1, $trouves[1]->getPlatsProposes());
    }

    public function testLesRepasAVenirSontTriesEtPaginesSansRequeteParLigne(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $blanquette = PlatFactory::createOne(['libelle' => 'Blanquette']);
        $aujourdhui = new \DateTimeImmutable('2026-12-10');
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-09'), 'periode' => $dejeuner]);
        $dinerDu10 = RepasFactory::createOne(['date' => $aujourdhui, 'periode' => $diner]);
        $dejeunerDu10 = RepasFactory::new()->avecPlats($blanquette, PlatFactory::createOne())->pour(EtablissementFactory::createOne(['libelle' => 'Nice']), EtablissementFactory::createOne(['libelle' => 'Antibes']))->create(['date' => $aujourdhui, 'periode' => $dejeuner]);
        $dejeunerDu11 = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-11'), 'periode' => $dejeuner]);
        $this->entityManager()->clear();

        $premiere = $this->depot()->rechercherAVenir($aujourdhui, 2);
        $seconde = $this->depot()->rechercherAVenir($aujourdhui, 2, 2);

        self::assertSame(3, $this->depot()->compterAVenir($aujourdhui), 'Le repas d\'hier n\'est pas compté.');
        self::assertSame([$dejeunerDu10->getId(), $dinerDu10->getId()], array_map(static fn (array $l): ?int => $l['repas']->getId(), $premiere), 'Par date, puis dans l\'ordre des périodes.');
        self::assertSame([$dejeunerDu11->getId()], array_map(static fn (array $l): ?int => $l['repas']->getId(), $seconde));
        self::assertSame([2, 0], [$premiere[0]['plats'], $premiere[1]['plats']]);
        self::assertSame('Blanquette', $premiere[0]['platDuJour']?->getLibelle());
        self::assertNull($premiere[1]['platDuJour']);
        foreach ([...$premiere, ...$seconde] as ['repas' => $repas]) {
            self::assertFalse($this->entityManager()->isUninitializedObject($repas->getPeriode()), 'Période chargée avec la liste.');
            $etablissements = $repas->getEtablissements();
            self::assertInstanceOf(PersistentCollection::class, $etablissements);
            self::assertTrue($etablissements->isInitialized(), 'Établissements chargés en une requête (pas de N+1).');
        }
        self::assertSame(['Antibes', 'Nice'], $this->libelles($premiere[0]['repas']->getEtablissements()->toArray()));
        self::assertSame([], $this->depot()->rechercherAVenir(new \DateTimeImmutable('2027-01-01'), 2));
    }

    /**
     * @param array<Etablissement> $etablissements
     *
     * @return list<string>
     */
    private function libelles(array $etablissements): array
    {
        return array_values(array_map(static fn (Etablissement $e): string => $e->getLibelle(), $etablissements));
    }

    private function depot(): RepasRepository
    {
        return self::getContainer()->get(RepasRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
