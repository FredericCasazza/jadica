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
 * Repas (F3.5) : unicité date + période + établissement, fiche chargée en une requête ; repas d'une semaine sans N+1,
 * cases occupées et nombre de repas (F3.8).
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

    /**
     * Planning (F3.8) : repas du lundi au dimanche, par date puis dans l'ordre des périodes, avec période,
     * établissements, plats proposés, fiches et catégories chargés en une requête ; filtrés par établissement.
     */
    public function testLesRepasDUneSemaineSontChargesEnUneRequete(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $antibes = EtablissementFactory::createOne(['libelle' => 'Antibes']);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2030-03-10'), 'periode' => $dejeuner]);
        $dinerLundi = RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2030-03-11'), 'periode' => $diner]);
        $dejeunerLundi = RepasFactory::new()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne())->pour($magnan, $antibes)->create(['date' => new \DateTimeImmutable('2030-03-11'), 'periode' => $dejeuner]);
        $dimanche = RepasFactory::new()->pour($antibes)->create(['date' => new \DateTimeImmutable('2030-03-17'), 'periode' => $dejeuner]);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2030-03-18'), 'periode' => $dejeuner]);
        $this->entityManager()->clear();

        $semaine = $this->depot()->trouverSemaine(new \DateTimeImmutable('2030-03-11'));

        self::assertSame([$dejeunerLundi->getId(), $dinerLundi->getId(), $dimanche->getId()], array_map(static fn ($r): ?int => $r->getId(), $semaine), 'Du lundi au dimanche, par date puis période.');
        foreach ($semaine as $repas) {
            self::assertFalse($this->entityManager()->isUninitializedObject($repas->getPeriode()));
            foreach ([$repas->getEtablissements(), $repas->getPlatsProposes()] as $collection) {
                self::assertInstanceOf(PersistentCollection::class, $collection);
                self::assertTrue($collection->isInitialized(), 'Chargée avec la semaine (pas de N+1).');
            }
            foreach ($repas->getPlatsProposes() as $propose) {
                self::assertFalse($this->entityManager()->isUninitializedObject($propose->getPlat()->getCategorie()));
            }
        }
        self::assertSame(['Antibes', 'Magnan'], $this->libelles($semaine[0]->getEtablissements()->toArray()));
        self::assertCount(2, $semaine[0]->getPlatsProposes());

        $this->entityManager()->clear();
        $antibes = $this->entityManager()->find(Etablissement::class, $antibes->getId());
        $filtree = $this->depot()->trouverSemaine(new \DateTimeImmutable('2030-03-11'), $antibes);
        self::assertSame([$dejeunerLundi->getId(), $dimanche->getId()], array_map(static fn ($r): ?int => $r->getId(), $filtree));
        self::assertCount(2, $filtree[0]->getEtablissements(), 'Filtré, le repas garde tous ses établissements.');
    }

    /** Duplication d'une semaine (F3.8) : établissements déjà servis par date et période ; nombre de repas d'une période. */
    public function testLesCasesOccupeesEtLeNombreDeRepasSontTrouves(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne();
        $nice = EtablissementFactory::createOne();
        $mardi = new \DateTimeImmutable('2030-03-12');
        RepasFactory::new()->pour($magnan, $nice)->create(['date' => $mardi, 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->pour($nice)->create(['date' => $mardi, 'periode' => $diner]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2030-03-18'), 'periode' => $dejeuner]);

        $occupations = $this->depot()->trouverOccupationsEntre(new \DateTimeImmutable('2030-03-11'), new \DateTimeImmutable('2030-03-17'));

        self::assertEqualsCanonicalizing([RepasRepository::cleCase($mardi, (int) $dejeuner->getId()), RepasRepository::cleCase($mardi, (int) $diner->getId())], array_keys($occupations), 'Le repas du lundi suivant n\'est pas compté.');
        $servis = $occupations[RepasRepository::cleCase($mardi, (int) $dejeuner->getId())];
        sort($servis);
        self::assertSame([(int) $magnan->getId(), (int) $nice->getId()], $servis);
        self::assertSame([(int) $nice->getId()], $occupations[RepasRepository::cleCase($mardi, (int) $diner->getId())]);
        self::assertSame('2030-03-12|7', RepasRepository::cleCase($mardi, 7));

        self::assertSame(2, $this->depot()->compterEntre(new \DateTimeImmutable('2030-03-11'), new \DateTimeImmutable('2030-03-17')));
        self::assertSame(1, $this->depot()->compterEntre(new \DateTimeImmutable('2030-03-18'), new \DateTimeImmutable('2030-03-18')), 'Bornes incluses.');
        self::assertSame(0, $this->depot()->compterEntre(new \DateTimeImmutable('2030-03-19'), new \DateTimeImmutable('2030-03-25')));
        self::assertSame(1, $this->depot()->compterEntre(new \DateTimeImmutable('2030-03-11'), new \DateTimeImmutable('2030-03-17'), false), 'Revue de F3.8 : les brouillons seulement.');
        self::assertSame(1, $this->depot()->compterEntre(new \DateTimeImmutable('2030-03-11'), new \DateTimeImmutable('2030-03-17'), true), 'Les publiés seulement.');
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
