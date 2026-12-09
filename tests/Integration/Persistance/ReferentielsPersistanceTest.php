<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Fabriques et enregistrement en base des établissements, périodes et catégories (F1.1). */
final class ReferentielsPersistanceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testUnEtablissementEstEnregistreEtRelu(): void
    {
        $id = EtablissementFactory::new()->inactif()->create(['libelle' => 'Caserne de Nice'])->getId();

        $relu = $this->relire(Etablissement::class, $id);

        self::assertSame('Caserne de Nice', $relu->getLibelle());
        self::assertFalse($relu->isActif());
    }

    public function testUnePeriodeEstEnregistreeEtRelue(): void
    {
        $id = PeriodeFactory::new()->diner()->create(['delaiReservation' => 30])->getId();

        $relue = $this->relire(Periode::class, $id);

        self::assertSame('Dîner', $relue->getLibelle());
        self::assertSame('19:00:00', $relue->getHeureDebut()?->format('H:i:s'));
        self::assertSame(30, $relue->getDelaiReservation());
        self::assertSame(2, $relue->getPosition());
        self::assertTrue($relue->isActif());
    }

    public function testUneCategorieEstEnregistreeEtRelue(): void
    {
        $id = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->inactive()->create(['libelle' => 'Plat', 'position' => 2])->getId();

        $relue = $this->relire(CategoriePlat::class, $id);

        self::assertSame('Plat', $relue->getLibelle());
        self::assertSame(2, $relue->getPosition());
        self::assertSame(1, $relue->getLimiteChoix());
        self::assertTrue($relue->isObligatoire());
        self::assertFalse($relue->isActif());
    }

    public function testLesFabriquesCreentPlusieursObjetsDistincts(): void
    {
        EtablissementFactory::createMany(5);
        PeriodeFactory::new()->dejeuner()->create();
        PeriodeFactory::new()->diner()->create();
        CategoriePlatFactory::createMany(3);

        self::assertSame(5, EtablissementFactory::count());
        self::assertSame(2, PeriodeFactory::count());
        self::assertSame(3, CategoriePlatFactory::count());
    }

    public function testLaBaseRefuseDeuxEtablissementsDeMemeLibelle(): void
    {
        EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->persist((new Etablissement())->setLibelle('Caserne de Nice'));

        $this->expectException(UniqueConstraintViolationException::class);
        $gestionnaire->flush();
    }

    /**
     * Relit l'entité depuis la base, sans passer par la mémoire de Doctrine.
     *
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function relire(string $classe, ?int $id): object
    {
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->clear();
        $entite = $gestionnaire->find($classe, $id);
        self::assertNotNull($entite);

        return $entite;
    }
}
