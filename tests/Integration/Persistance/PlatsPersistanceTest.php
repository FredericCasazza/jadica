<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Allergene;
use App\Entity\Plat;
use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Repository\AllergeneRepository;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\PlatFactory;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Allergènes chargés par migration et enregistrement des plats (F1.2). */
final class PlatsPersistanceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLes14AllergenesSontPresentsApresMigrationDansLOrdreReglementaire(): void
    {
        $allergenes = self::getContainer()->get(AllergeneRepository::class)->findBy([], ['id' => 'ASC']);

        self::assertCount(14, array_unique(array_map(static fn (Allergene $a): ?int => $a->getId(), $allergenes)));
        self::assertNotContains(null, array_map(static fn (Allergene $a): ?int => $a->getId(), $allergenes));

        self::assertSame(
            ['gluten', 'crustaces', 'oeufs', 'poisson', 'arachides', 'soja', 'lait', 'fruits_coque', 'celeri', 'moutarde', 'sesame', 'sulfites', 'lupin', 'mollusques'],
            array_map(static fn (Allergene $a): string => $a->getCode(), $allergenes),
        );
        self::assertSame(
            ['Gluten', 'Crustacés', 'Œufs', 'Poisson', 'Arachides', 'Soja', 'Lait', 'Fruits à coque', 'Céleri', 'Moutarde', 'Sésame', 'Sulfites', 'Lupin', 'Mollusques'],
            array_map(static fn (Allergene $a): string => $a->getLibelle(), $allergenes),
        );
    }

    public function testUnPlatEstEnregistreAvecPlusieursAllergenesEtLabels(): void
    {
        $categorie = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $id = PlatFactory::new()->avecAllergenes('lait', 'fruits_coque')->avecLabels(LabelPlat::Vegetarien, LabelPlat::Local, LabelPlat::Maison)->create([
            'libelle' => 'Velouté de potimarron, crème de noisette',
            'categorie' => $categorie,
            'description' => 'Potimarron de la ferme du Bois-Joli.',
            'calories' => 145, 'proteines' => 3, 'glucides' => 14, 'lipides' => 8, 'sel' => '0.7',
            'photo' => 'veloute.jpg',
            'forme' => FormeAssiette::Soupe,
            'couleurs' => ['#E58B3A', '#F7E3C6', '#6F8A3C'],
        ])->getId();

        $plat = $this->relire($id);

        self::assertSame('Velouté de potimarron, crème de noisette', $plat->getLibelle());
        self::assertSame($categorie->getId(), $plat->getCategorie()?->getId());
        self::assertSame('Potimarron de la ferme du Bois-Joli.', $plat->getDescription());
        self::assertSame(['lait', 'fruits_coque'], $plat->getAllergenes()->map(static fn (Allergene $a): string => $a->getCode())->getValues());
        self::assertSame([LabelPlat::Vegetarien, LabelPlat::Local, LabelPlat::Maison], $plat->getLabels());
        self::assertSame([145, 3, 14, 8, '0.70'], [$plat->getCalories(), $plat->getProteines(), $plat->getGlucides(), $plat->getLipides(), $plat->getSel()]);
        self::assertSame('veloute.jpg', $plat->getPhoto());
        self::assertSame(FormeAssiette::Soupe, $plat->getForme());
        self::assertSame(['#E58B3A', '#F7E3C6', '#6F8A3C'], $plat->getCouleurs());
        self::assertTrue($plat->isActif());
    }

    public function testUnPlatSansIllustrationNiNutritionEstRelu(): void
    {
        $id = PlatFactory::new()->inactif()->create(['description' => null, 'calories' => null, 'proteines' => null, 'glucides' => null, 'lipides' => null, 'sel' => null])->getId();

        $plat = $this->relire($id);

        self::assertNull($plat->getDescription());
        self::assertNull($plat->getCalories());
        self::assertNull($plat->getSel());
        self::assertNull($plat->getForme());
        self::assertNull($plat->getCouleurs());
        self::assertSame(Plat::FORME_PAR_DEFAUT, $plat->getFormeIllustration());
        self::assertSame([], $plat->getLabels());
        self::assertCount(0, $plat->getAllergenes());
        self::assertFalse($plat->isActif());
    }

    public function testDeuxPlatsPartagentLesMemesAllergenes(): void
    {
        PlatFactory::new()->avecAllergenes('gluten')->many(2)->create();

        self::assertSame(14, AllergeneFactory::count());
        self::assertSame(2, PlatFactory::count());
    }

    public function testLaBaseRefuseUnPlatSansCategorie(): void
    {
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->persist((new Plat())->setLibelle('Sans catégorie'));

        $this->expectException(NotNullConstraintViolationException::class);
        $gestionnaire->flush();
    }

    public function testChaqueLabelALibelleTraduit(): void
    {
        $traducteur = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame(
            ['Végétarien', 'Bio', 'Producteur local', 'Fait maison', 'Pêche durable'],
            array_map(static fn (LabelPlat $label): string => $label->trans($traducteur), LabelPlat::cases()),
        );
    }

    private function relire(?int $id): Plat
    {
        $gestionnaire = self::getContainer()->get(EntityManagerInterface::class);
        $gestionnaire->clear();
        $plat = $gestionnaire->find(Plat::class, $id);
        self::assertNotNull($plat);

        return $plat;
    }
}
