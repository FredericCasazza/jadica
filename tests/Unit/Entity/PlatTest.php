<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Allergene;
use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Enum\LabelPlat;
use PHPUnit\Framework\TestCase;

final class PlatTest extends TestCase
{
    public function testUnPlatEstActifSansAllergeneNiLabelNiValeurNutritionnelleParDefaut(): void
    {
        $plat = new Plat();

        self::assertNull($plat->getId());
        self::assertSame('', $plat->getLibelle());
        self::assertNull($plat->getCategorie());
        self::assertNull($plat->getDescription());
        self::assertCount(0, $plat->getAllergenes());
        self::assertSame([], $plat->getLabels());
        self::assertNull($plat->getCalories());
        self::assertNull($plat->getProteines());
        self::assertNull($plat->getGlucides());
        self::assertNull($plat->getLipides());
        self::assertNull($plat->getSel());
        self::assertNull($plat->getPhoto());
        self::assertTrue($plat->isActif());
    }

    public function testLeLibelleEtLaDescriptionSontNettoyes(): void
    {
        $plat = (new Plat())->setLibelle('  Blanquette de veau ')->setDescription("  Veau fermier.\n");

        self::assertSame('Blanquette de veau', $plat->getLibelle());
        self::assertSame('Veau fermier.', $plat->getDescription());
        self::assertNull($plat->setDescription('   ')->getDescription());
        self::assertNull($plat->setDescription(null)->getDescription());
    }

    public function testUnPlatAcceptePlusieursAllergenesSansDoublon(): void
    {
        $gluten = new Allergene('gluten', 'Gluten');
        $lait = new Allergene('lait', 'Lait');

        $plat = (new Plat())->setAllergenes([$gluten, $lait, $gluten]);

        self::assertSame([$gluten, $lait], $plat->getAllergenes()->toArray());
        self::assertSame([$lait], $plat->setAllergenes([$lait])->getAllergenes()->getValues());
        self::assertCount(1, $plat->ajouterAllergene($lait)->getAllergenes());
    }

    public function testUnPlatAcceptePlusieursLabelsSansDoublon(): void
    {
        $plat = (new Plat())->setLabels([LabelPlat::Bio, LabelPlat::Vegetarien, LabelPlat::Bio]);

        self::assertSame([LabelPlat::Bio, LabelPlat::Vegetarien], $plat->getLabels());
        self::assertTrue($plat->hasLabel(LabelPlat::Vegetarien));
        self::assertFalse($plat->hasLabel(LabelPlat::Maison));
        self::assertSame([], $plat->setLabels([])->getLabels());
    }

    public function testLesAutresProprietesSontModifiables(): void
    {
        $categorie = new CategoriePlat();
        $plat = (new Plat())->setCategorie($categorie)->setCalories(145)->setProteines(3)->setGlucides(14)
            ->setLipides(8)->setSel('0.70')->setPhoto('velours.jpg')->setActif(false);

        self::assertSame($categorie, $plat->getCategorie());
        self::assertSame([145, 3, 14, 8, '0.70', 'velours.jpg'], [$plat->getCalories(), $plat->getProteines(), $plat->getGlucides(), $plat->getLipides(), $plat->getSel(), $plat->getPhoto()]);
        self::assertFalse($plat->isActif());
    }

    /** F3.9 : un plat n'est pas un plat par défaut, sauf à le marquer ; il cesse de l'être en changeant de catégorie. */
    public function testUnPlatParDefautCesseDeLEtreEnChangeantDeCategorie(): void
    {
        $entree = new CategoriePlat();
        $dessert = new CategoriePlat();
        $plat = (new Plat())->setCategorie($entree);
        self::assertFalse($plat->isParDefaut());

        $plat->setParDefaut(true)->setCategorie($entree);
        self::assertTrue($plat->isParDefaut(), 'Même catégorie : inchangé.');

        $plat->setCategorie($dessert);
        self::assertFalse($plat->isParDefaut(), 'Autre catégorie : perdu.');
        self::assertSame($dessert, $plat->getCategorie());
    }
}
