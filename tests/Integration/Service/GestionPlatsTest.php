<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Plat;
use App\Entity\Repas;
use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Exception\PhotoIllisibleException;
use App\Form\Donnees\SaisiePlat;
use App\Service\GestionPlats;
use App\Service\PhotoPlat;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Gestion des fiches plats (F3.4) : création, modification, photo (ajout, remplacement, retrait, photo illisible),
 * illustration, suspension et réactivation.
 */
final class GestionPlatsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossierPhotos());
        parent::tearDown();
    }

    public function testCreerUnPlatActifSansPhoto(): void
    {
        $saisie = $this->saisie();
        $saisie->libelle = '  Velouté de potimarron ';
        $saisie->description = '  Potimarron rôti. ';
        $saisie->allergenes = AllergeneFactory::parCodes('lait', 'celeri');
        $saisie->labels = [LabelPlat::Bio, LabelPlat::Vegetarien];
        $saisie->calories = 180;
        $saisie->proteines = 4;
        $saisie->glucides = 20;
        $saisie->lipides = 8;
        $saisie->sel = '0.80';

        $plat = $this->relire($this->gestion()->creer($saisie));

        self::assertSame('Velouté de potimarron', $plat->getLibelle());
        self::assertSame('Potimarron rôti.', $plat->getDescription());
        self::assertSame(['celeri', 'lait'], $this->codes($plat));
        self::assertEquals([LabelPlat::Bio, LabelPlat::Vegetarien], $plat->getLabels());
        self::assertSame([180, 4, 20, 8, '0.80'], [$plat->getCalories(), $plat->getProteines(), $plat->getGlucides(), $plat->getLipides(), $plat->getSel()]);
        self::assertNull($plat->getPhoto());
        self::assertNull($plat->getForme(), 'Illustration par défaut.');
        self::assertNull($plat->getCouleurs(), 'Couleurs par défaut non enregistrées.');
        self::assertTrue($plat->isActif());
    }

    /** Décision de F3.4 : forme et couleurs facultatives ; les couleurs par défaut ne sont pas enregistrées. */
    public function testLIllustrationChoisieEstEnregistree(): void
    {
        $saisie = $this->saisie();
        $saisie->forme = FormeAssiette::Soupe;
        $saisie->couleurPrincipale = '#e58b3a';

        $plat = $this->relire($this->gestion()->creer($saisie));

        self::assertSame(FormeAssiette::Soupe, $plat->getForme());
        self::assertSame(['#E58B3A', Plat::COULEURS_PAR_DEFAUT[1], Plat::COULEURS_PAR_DEFAUT[2]], $plat->getCouleurs());

        $saisie = SaisiePlat::depuis($plat);
        self::assertSame('#E58B3A', $saisie->couleurPrincipale);
        $saisie->forme = null;
        $saisie->couleurPrincipale = strtolower(Plat::COULEURS_PAR_DEFAUT[0]);
        $this->gestion()->modifier($plat, $saisie);

        $plat = $this->relire($plat);
        self::assertNull($plat->getForme());
        self::assertNull($plat->getCouleurs(), 'Retour aux couleurs par défaut.');
    }

    public function testModifierUnPlatRemplaceSesAllergenesEtSesLabels(): void
    {
        $plat = PlatFactory::new()->avecAllergenes('gluten', 'lait')->avecLabels(LabelPlat::Bio)->create(['libelle' => 'Gratin']);
        $saisie = SaisiePlat::depuis($plat);
        self::assertFalse($saisie->aucunAllergene, 'Des allergènes : la case « Aucun » n\'est pas cochée.');
        $saisie->libelle = 'Gratin dauphinois';
        $saisie->allergenes = AllergeneFactory::parCodes('lait');
        $saisie->labels = [LabelPlat::Maison];
        $saisie->calories = null;

        $this->gestion()->modifier($plat, $saisie);

        $plat = $this->relire($plat);
        self::assertSame('Gratin dauphinois', $plat->getLibelle());
        self::assertSame(['lait'], $this->codes($plat));
        self::assertEquals([LabelPlat::Maison], $plat->getLabels());
        self::assertNull($plat->getCalories());
        self::assertTrue(SaisiePlat::depuis(PlatFactory::createOne())->aucunAllergene, 'Sans allergène : « Aucun » coché.');
    }

    public function testLaPhotoEstAjouteeRemplaceePuisRetiree(): void
    {
        $plat = $this->relire($this->gestion()->creer($this->saisie($this->photo())));
        $premiere = $plat->getPhoto();
        self::assertNotNull($premiere);
        self::assertTrue($this->photos()->existe($premiere));

        $saisie = SaisiePlat::depuis($plat);
        $saisie->photo = $this->photo();
        $this->gestion()->modifier($plat, $saisie);
        $plat = $this->relire($plat);
        $seconde = $plat->getPhoto();
        self::assertNotNull($seconde);
        self::assertNotSame($premiere, $seconde);
        self::assertFalse($this->photos()->existe($premiere), 'L\'ancienne photo est supprimée.');
        self::assertTrue($this->photos()->existe($seconde));

        $saisie = SaisiePlat::depuis($plat);
        $this->gestion()->modifier($plat, $saisie);
        $plat = $this->relire($plat);
        self::assertSame($seconde, $plat->getPhoto(), 'Sans nouvelle photo, la photo reste.');
        self::assertTrue($this->photos()->existe($seconde));

        $saisie = SaisiePlat::depuis($plat);
        $saisie->retirerPhoto = true;
        $this->gestion()->modifier($plat, $saisie);
        self::assertNull($this->relire($plat)->getPhoto());
        self::assertFalse($this->photos()->existe($seconde));
    }

    public function testUnePhotoIllisibleNeChangeRien(): void
    {
        $plat = PlatFactory::createOne(['libelle' => 'Tarte']);
        $saisie = SaisiePlat::depuis($plat);
        $saisie->libelle = 'Tarte aux pommes';
        $chemin = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($chemin, "\x89PNG\r\n\x1a\n pas une image");
        $saisie->photo = new UploadedFile($chemin, 'photo.png', 'image/png', null, true);

        try {
            $this->gestion()->modifier($plat, $saisie);
            self::fail('Photo illisible refusée.');
        } catch (PhotoIllisibleException) {
            self::assertSame('Tarte', $this->relire($plat)->getLibelle(), 'Le plat n\'est pas modifié.');
        }
    }

    public function testUneSaisieIncompleteEstRefusee(): void
    {
        $saisie = new SaisiePlat();
        $saisie->libelle = 'Sans catégorie';

        $this->expectException(\LogicException::class);
        $this->gestion()->creer($saisie);
    }

    /** Critère : un plat désactivé reste dans les repas qui le proposent déjà. */
    public function testSuspendreUnPlatLeLaisseDansSesRepas(): void
    {
        $plat = PlatFactory::createOne(['libelle' => 'Blanquette']);
        $repas = RepasFactory::new()->avecPlats($plat)->create();

        $this->gestion()->changerStatut($plat, false);

        self::assertFalse($this->relire($plat)->isActif());
        $repas = self::getContainer()->get(EntityManagerInterface::class)->find(Repas::class, $repas->getId());
        self::assertNotNull($repas);
        self::assertSame(['Blanquette'], $repas->getPlatsProposes()->map(static fn ($propose): string => $propose->getPlat()->getLibelle())->getValues());

        $this->gestion()->changerStatut($this->relire($plat), true);
        self::assertTrue($this->relire($plat)->isActif());
    }

    private function saisie(?UploadedFile $photo = null): SaisiePlat
    {
        $saisie = new SaisiePlat();
        $saisie->libelle = 'Plat '.bin2hex(random_bytes(3));
        $saisie->categorie = CategoriePlatFactory::createOne();
        $saisie->aucunAllergene = true;
        $saisie->photo = $photo;

        return $saisie;
    }

    private function photo(): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'photo');
        $image = imagecreatetruecolor(40, 30);
        imagejpeg($image, $chemin);

        return new UploadedFile($chemin, 'photo.jpg', 'image/jpeg', null, true);
    }

    /** @return list<string> */
    private function codes(Plat $plat): array
    {
        $codes = $plat->getAllergenes()->map(static fn ($allergene): string => $allergene->getCode())->getValues();
        sort($codes);

        return $codes;
    }

    private function relire(Plat $plat): Plat
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Plat::class, $plat->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }

    private function gestion(): GestionPlats
    {
        return self::getContainer()->get(GestionPlats::class);
    }

    private function photos(): PhotoPlat
    {
        return self::getContainer()->get(PhotoPlat::class);
    }

    private function dossierPhotos(): string
    {
        return (string) self::getContainer()->getParameter('dossier_photos_plats');
    }
}
