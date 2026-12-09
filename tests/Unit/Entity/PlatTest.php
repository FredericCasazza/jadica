<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Allergene;
use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Service\Illustration\GenerateurAssiette;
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
        self::assertNull($plat->getForme());
        self::assertNull($plat->getCouleurs());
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

    public function testSansIllustrationChoisieLAssietteNeutreEstDessinee(): void
    {
        $plat = new Plat();

        self::assertSame(Plat::FORME_PAR_DEFAUT, $plat->getFormeIllustration());
        self::assertSame(Plat::COULEURS_PAR_DEFAUT, $plat->getCouleursIllustration());
        self::assertStringStartsWith('<svg', (new GenerateurAssiette())->dessiner($plat->getFormeIllustration(), $plat->getCouleursIllustration(), 'graine', 'Plat sans illustration'));
    }

    public function testLIllustrationChoisieRemplaceLAssietteNeutre(): void
    {
        $couleurs = ['#E58B3A', '#F7E3C6', '#6F8A3C'];
        $plat = (new Plat())->setForme(FormeAssiette::Soupe)->setCouleurs($couleurs);

        self::assertSame(FormeAssiette::Soupe, $plat->getFormeIllustration());
        self::assertSame($couleurs, $plat->getCouleursIllustration());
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
}
