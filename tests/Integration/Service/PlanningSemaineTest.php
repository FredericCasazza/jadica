<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Etablissement;
use App\Service\PlanningSemaine;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Grille du planning (F3.8) : jours du lundi au dimanche, périodes actives (RG-19) plus les suspendues qui ont un repas,
 * plusieurs repas par case, case « créable » si elle n'est pas passée et qu'un établissement actif n'y est pas servi,
 * filtre par établissement, brouillons publiables.
 */
final class PlanningSemaineTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLaGrilleDUneSemaine(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $gouter = PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 3]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Brunch', 'position' => 0]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        EtablissementFactory::new()->inactif()->create();
        $lundi = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-14'), 'periode' => $dejeuner]);
        $jeudiMagnan = RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        $jeudiNice = RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        $vendredi = RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $diner]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-19'), 'periode' => $gouter]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-21'), 'periode' => $dejeuner]);
        $this->entityManager()->clear();

        $grille = $this->service()->construire(new \DateTimeImmutable('2026-12-14'));

        self::assertSame(['2026-12-14', '2026-12-20'], [$grille['jours'][0]->format('Y-m-d'), $grille['jours'][6]->format('Y-m-d')]);
        self::assertSame(['Déjeuner', 'Dîner', 'Goûter'], array_map(static fn (array $l): string => $l['periode']->getLibelle(), $grille['lignes']), 'RG-19 : Brunch, suspendu et sans repas, n\'apparaît pas.');
        $midi = $grille['lignes'][0]['cases'];
        self::assertSame([$lundi->getId()], array_map(static fn ($r): ?int => $r->getId(), $midi[0]['repas']));
        self::assertTrue($midi[0]['passe']);
        self::assertFalse($midi[0]['creable'], 'Jour passé : pas de création.');
        self::assertFalse($midi[1]['creable'], 'Mardi passé, même vide.');
        self::assertTrue($midi[2]['creable'], 'Aujourd\'hui, vide.');
        self::assertFalse($midi[2]['passe']);
        self::assertSame([$jeudiMagnan->getId(), $jeudiNice->getId()], array_map(static fn ($r): ?int => $r->getId(), $midi[3]['repas']), 'Plusieurs repas dans la case.');
        self::assertFalse($midi[3]['creable'], 'Tous les établissements actifs sont servis.');
        self::assertSame([$vendredi->getId()], array_map(static fn ($r): ?int => $r->getId(), $grille['lignes'][1]['cases'][4]['repas']));
        self::assertTrue($grille['lignes'][1]['cases'][4]['creable'], 'Nice n\'est pas servi le vendredi soir.');
        self::assertFalse($grille['lignes'][2]['cases'][6]['creable'], 'Période suspendue : pas de création.');
        self::assertCount(5, $grille['repas'], 'Le lundi suivant n\'est pas dans la semaine.');
        self::assertSame(4, $grille['brouillons'], 'Brouillons d\'aujourd\'hui au dimanche.');

        $nice = $this->entityManager()->find(Etablissement::class, $nice->getId());
        $filtree = $this->service()->construire(new \DateTimeImmutable('2026-12-14'), $nice);
        self::assertSame(['Déjeuner', 'Dîner'], array_map(static fn (array $l): string => $l['periode']->getLibelle(), $filtree['lignes']));
        self::assertSame([$jeudiNice->getId()], array_map(static fn ($r): ?int => $r->getId(), $filtree['lignes'][0]['cases'][3]['repas']));
        self::assertFalse($filtree['lignes'][0]['cases'][3]['creable']);
        self::assertTrue($filtree['lignes'][1]['cases'][4]['creable'], 'Filtré : Nice n\'a pas de repas le vendredi soir.');
        self::assertSame(4, $filtree['brouillons'], 'Revue de F3.8 : « Publier la semaine » publie les brouillons de tous les établissements, même filtré.');

        $this->expectException(\InvalidArgumentException::class);
        $this->service()->construire(new \DateTimeImmutable('2026-12-15'));
    }

    private function service(): PlanningSemaine
    {
        return self::getContainer()->get(PlanningSemaine::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
