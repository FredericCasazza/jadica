<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Exception\PhotoIllisibleException;
use App\Service\PhotoPlat;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Photos des fiches plats (F3.4) : réduites à 800 px de côté au plus, réencodées en JPEG sous un nom aléatoire,
 * transparence remplacée par du blanc ; une image illisible est refusée ; seules ses propres photos sont supprimées.
 */
final class PhotoPlatTest extends TestCase
{
    private string $dossier;
    private string $sources;

    protected function setUp(): void
    {
        $racine = sys_get_temp_dir().'/photos-plats-'.bin2hex(random_bytes(4));
        $this->dossier = $racine.'/medias';
        $this->sources = $racine.'/sources';
        (new Filesystem())->mkdir($this->sources);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\dirname($this->dossier));
    }

    public function testUneGrandePhotoEstReduiteEtReencodeeEnJpeg(): void
    {
        $nom = $this->service()->enregistrer($this->image('grande.png', 1600, 1000, 'png'));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.jpg$/', $nom);
        $infos = getimagesize($this->dossier.'/'.$nom);
        self::assertIsArray($infos);
        self::assertSame([800, 500], [$infos[0], $infos[1]], 'Plus grand côté ramené à 800 px, proportions gardées.');
        self::assertSame('image/jpeg', $infos['mime']);
    }

    public function testUnePhotoEnHauteurEstReduiteSurSaHauteur(): void
    {
        $nom = $this->service()->enregistrer($this->image('haute.jpg', 600, 1200, 'jpeg'));

        $infos = getimagesize($this->dossier.'/'.$nom);
        self::assertIsArray($infos);
        self::assertSame([400, 800], [$infos[0], $infos[1]]);
    }

    public function testUnePetitePhotoGardeSaTaille(): void
    {
        $nom = $this->service()->enregistrer($this->image('petite.jpg', 300, 200, 'jpeg'));

        $infos = getimagesize($this->dossier.'/'.$nom);
        self::assertIsArray($infos);
        self::assertSame([300, 200], [$infos[0], $infos[1]], 'Jamais agrandie.');
    }

    public function testLaTransparenceDUnPngDevientBlanche(): void
    {
        $image = imagecreatetruecolor(10, 10);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagepng($image, $this->sources.'/transparente.png');

        $nom = $this->service()->enregistrer(new File($this->sources.'/transparente.png'));

        $resultat = imagecreatefromjpeg($this->dossier.'/'.$nom);
        self::assertNotFalse($resultat);
        $couleur = imagecolorsforindex($resultat, (int) imagecolorat($resultat, 5, 5));
        self::assertGreaterThan(245, $couleur['red']);
        self::assertGreaterThan(245, $couleur['green']);
        self::assertGreaterThan(245, $couleur['blue']);
    }

    public function testChaquePhotoAUnNomDifferent(): void
    {
        $source = $this->image('photo.jpg', 100, 100, 'jpeg');

        self::assertNotSame($this->service()->enregistrer($source), $this->service()->enregistrer($source));
    }

    public function testUnFichierIllisibleEstRefuse(): void
    {
        file_put_contents($this->sources.'/faux.png', "\x89PNG\r\n\x1a\n pas une image");

        try {
            $this->service()->enregistrer(new File($this->sources.'/faux.png'));
            self::fail('Une image illisible est refusée.');
        } catch (PhotoIllisibleException) {
            self::assertDirectoryDoesNotExist($this->dossier, 'Rien n\'est écrit.');
        }
    }

    /**
     * Revue de F3.4 : une image légère mais immense épuisait la mémoire de PHP au décodage. Au-delà de PIXELS_MAXIMUM,
     * elle est refusée sans être décodée ; à la borne, elle est acceptée.
     */
    public function testUneImageDeTropDePixelsEstRefuseeSansEtreDecodee(): void
    {
        try {
            $this->service()->enregistrer($this->imagePalette('immense.png', 6000, 4001));
            self::fail('Une image de plus de 24 mégapixels est refusée.');
        } catch (PhotoIllisibleException) {
            self::assertDirectoryDoesNotExist($this->dossier, 'Rien n\'est écrit.');
        }

        $nom = $this->service()->enregistrer($this->imagePalette('borne.png', 6000, 4000));
        $infos = getimagesize($this->dossier.'/'.$nom);
        self::assertIsArray($infos);
        self::assertSame([800, 533], [$infos[0], $infos[1]]);
    }

    public function testSeulesLesPhotosDuServiceSontSupprimees(): void
    {
        $service = $this->service();
        $nom = $service->enregistrer($this->image('photo.jpg', 100, 100, 'jpeg'));
        file_put_contents($this->dossier.'/autre.txt', 'à garder');
        file_put_contents(\dirname($this->dossier).'/hors-dossier.jpg', 'à garder');

        $service->supprimer('autre.txt');
        $service->supprimer('../hors-dossier.jpg');
        $service->supprimer(null);
        self::assertFileExists($this->dossier.'/autre.txt');
        self::assertFileExists(\dirname($this->dossier).'/hors-dossier.jpg');
        self::assertTrue($service->existe($nom));

        $service->supprimer($nom);
        self::assertFalse($service->existe($nom));
        $service->supprimer($nom);
        self::assertFalse($service->existe('../hors-dossier.jpg'));
    }

    private function service(): PhotoPlat
    {
        return new PhotoPlat($this->dossier);
    }

    /**
     * @param positive-int $largeur
     * @param positive-int $hauteur
     */
    private function image(string $nom, int $largeur, int $hauteur, string $format): File
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 60));
        $chemin = $this->sources.'/'.$nom;
        'png' === $format ? imagepng($image, $chemin) : imagejpeg($image, $chemin);

        return new File($chemin);
    }

    /**
     * Grande image unie à palette (un octet par pixel en mémoire) : légère à fabriquer et à envoyer.
     *
     * @param positive-int $largeur
     * @param positive-int $hauteur
     */
    private function imagePalette(string $nom, int $largeur, int $hauteur): File
    {
        $image = imagecreate($largeur, $hauteur);
        self::assertNotFalse($image);
        imagecolorallocate($image, 200, 120, 60);
        $chemin = $this->sources.'/'.$nom;
        imagepng($image, $chemin, 9);

        return new File($chemin);
    }
}
