<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\CategoriePlat;
use App\Repository\CategoriePlatRepository;
use App\Service\GestionCategories;
use App\Tests\Factory\CategoriePlatFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Catégories de plats (F3.3) : ordre de la composition, position suivante, catégories actives (RG-19). */
final class CategoriePlatRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testToutesLesCategoriesDansLOrdreDeLaComposition(): void
    {
        CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]);
        CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 2]);
        CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Accompagnement', 'position' => 2]);
        CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);

        self::assertSame(['Entrée', 'Plat', 'Accompagnement', 'Dessert'], $this->libelles($this->depot()->trouverToutes()), 'Par position, puis par ordre de création, inactives comprises.');
    }

    public function testLesCategoriesActivesDansLOrdreDeLaComposition(): void
    {
        CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]);
        CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 0]);
        CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);

        self::assertSame(['Entrée', 'Dessert'], $this->libelles($this->actives()));
    }

    /**
     * Critère : l'ordre est celui de la composition côté client. Après un réordonnancement, les catégories actives
     * (proposées aux fiches plats et à la composition, F3.4 et F4.3) et la vérification d'une commande
     * (CategoriePlat::comparerOrdre(), VerificateurComposition) suivent le même ordre.
     */
    public function testLOrdreChoisiEstCeluiDeLaComposition(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $plat = CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 2]);
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]);

        self::getContainer()->get(GestionCategories::class)->reordonner([(int) $plat->getId(), (int) $dessert->getId(), (int) $entree->getId()]);

        $actives = $this->actives();
        self::assertSame(['Plat', 'Dessert', 'Entrée'], $this->libelles($actives));
        $enPhp = array_reverse($actives);
        usort($enPhp, CategoriePlat::comparerOrdre(...));
        self::assertSame($actives, $enPhp, 'Le même ordre en PHP qu\'en SQL.');
    }

    public function testLaPositionSuivanteSuitLaDerniere(): void
    {
        self::assertSame(1, $this->depot()->positionSuivante(), 'Aucune catégorie.');

        CategoriePlatFactory::createOne(['position' => 1]);
        CategoriePlatFactory::new()->inactive()->create(['position' => 5]);

        self::assertSame(6, $this->depot()->positionSuivante(), 'Inactives comprises.');
    }

    /** RG-19 (F3.4) : la fiche d'un plat propose les catégories actives, plus la sienne si elle est désactivée. */
    public function testLesActivesEtLaCategorieActuelle(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $fromage = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 2]);
        CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 3]);
        CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 4]);

        /** @var list<CategoriePlat> $sansPlat */
        $sansPlat = $this->depot()->requeteActivesEt(null)->getQuery()->getResult();
        /** @var list<CategoriePlat> $avecFromage */
        $avecFromage = $this->depot()->requeteActivesEt($fromage)->getQuery()->getResult();
        /** @var list<CategoriePlat> $avecEntree */
        $avecEntree = $this->depot()->requeteActivesEt($entree)->getQuery()->getResult();

        self::assertSame(['Entrée', 'Dessert'], $this->libelles($sansPlat));
        self::assertSame(['Entrée', 'Fromage', 'Dessert'], $this->libelles($avecFromage), 'Dans l\'ordre de la composition.');
        self::assertSame(['Entrée', 'Dessert'], $this->libelles($avecEntree));
    }

    /** Revue de F3.3 : derrière une position maximale, la position proposée reste une valeur acceptée. */
    public function testLaPositionSuivanteNeDepassePasLeMaximum(): void
    {
        CategoriePlatFactory::createOne(['position' => CategoriePlat::POSITION_MAXIMUM]);

        self::assertSame(CategoriePlat::POSITION_MAXIMUM, $this->depot()->positionSuivante());
    }

    /** @return list<CategoriePlat> */
    private function actives(): array
    {
        /** @var list<CategoriePlat> $actives */
        $actives = $this->depot()->requeteActives()->getQuery()->getResult();

        return $actives;
    }

    /**
     * @param list<CategoriePlat> $categories
     *
     * @return list<string>
     */
    private function libelles(array $categories): array
    {
        return array_map(static fn (CategoriePlat $categorie): string => $categorie->getLibelle(), $categories);
    }

    private function depot(): CategoriePlatRepository
    {
        return self::getContainer()->get(CategoriePlatRepository::class);
    }
}
