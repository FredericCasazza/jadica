<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Periode;
use App\Repository\PeriodeRepository;
use App\Tests\Factory\PeriodeFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Périodes (F3.2) : liste dans l'ordre d'affichage, position suivante, périodes actives (RG-19). */
final class PeriodeRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testToutesLesPeriodesDansLOrdreDAffichage(): void
    {
        PeriodeFactory::new()->diner()->create(['position' => 2]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 2]);
        PeriodeFactory::new()->dejeuner()->create(['position' => 1]);

        self::assertSame(['Déjeuner', 'Dîner', 'Goûter'], $this->libelles($this->depot()->trouverToutes()), 'Par position, puis par libellé, inactives comprises.');
    }

    public function testLesPeriodesActivesDansLOrdreDAffichage(): void
    {
        PeriodeFactory::new()->diner()->create(['position' => 2]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 0]);
        PeriodeFactory::new()->dejeuner()->create(['position' => 1]);

        /** @var list<Periode> $actives */
        $actives = $this->depot()->requeteActives()->getQuery()->getResult();

        self::assertSame(['Déjeuner', 'Dîner'], $this->libelles($actives));
    }

    /** F3.7 : la période actuelle d'un repas modifié reste proposée, même désactivée (RG-19 pour les autres). */
    public function testLesPeriodesActivesEtLaPeriodeActuelle(): void
    {
        PeriodeFactory::new()->dejeuner()->create(['position' => 1]);
        $gouter = PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 0]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Souper', 'position' => 3]);

        /** @var list<Periode> $avecActuelle */
        $avecActuelle = $this->depot()->requeteActivesEt($gouter)->getQuery()->getResult();
        /** @var list<Periode> $sansActuelle */
        $sansActuelle = $this->depot()->requeteActivesEt(null)->getQuery()->getResult();

        self::assertSame(['Goûter', 'Déjeuner'], $this->libelles($avecActuelle));
        self::assertSame(['Déjeuner'], $this->libelles($sansActuelle));
    }

    public function testLaPositionSuivanteSuitLaDerniere(): void
    {
        self::assertSame(1, $this->depot()->positionSuivante(), 'Aucune période.');

        PeriodeFactory::new()->dejeuner()->create(['position' => 1]);
        PeriodeFactory::new()->inactive()->create(['position' => 5]);

        self::assertSame(6, $this->depot()->positionSuivante(), 'Inactives comprises.');
    }

    /** Revue de F3.3 : derrière une position maximale, la position proposée reste une valeur acceptée. */
    public function testLaPositionSuivanteNeDepassePasLeMaximum(): void
    {
        PeriodeFactory::createOne(['position' => Periode::POSITION_MAXIMUM]);

        self::assertSame(Periode::POSITION_MAXIMUM, $this->depot()->positionSuivante());
    }

    /**
     * @param list<Periode> $periodes
     *
     * @return list<string>
     */
    private function libelles(array $periodes): array
    {
        return array_map(static fn (Periode $periode): string => $periode->getLibelle(), $periodes);
    }

    private function depot(): PeriodeRepository
    {
        return self::getContainer()->get(PeriodeRepository::class);
    }
}
