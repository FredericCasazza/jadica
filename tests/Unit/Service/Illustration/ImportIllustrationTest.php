<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Illustration;

use App\Service\Illustration\ImportIllustration;
use PHPUnit\Framework\TestCase;

final class ImportIllustrationTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/import-illustration-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dossier.'/{,*/,*/*/}*.*', \GLOB_BRACE) ?: []);
        foreach (['/images/assiettes', '/images', ''] as $sousDossier) {
            if (is_dir($this->dossier.$sousDossier)) {
                rmdir($this->dossier.$sousDossier);
            }
        }
    }

    public function testLeFondBlancAutourDeLAssietteDevientTransparent(): void
    {
        // Disque gris (l'assiette) sur fond blanc, avec un point blanc au centre qui ne touche pas le fond.
        $source = imagecreatetruecolor(200, 200);
        imagefill($source, 0, 0, (int) imagecolorallocate($source, 255, 255, 255));
        imagefilledellipse($source, 100, 100, 140, 140, (int) imagecolorallocate($source, 120, 120, 120));
        imagefilledellipse($source, 100, 100, 20, 20, (int) imagecolorallocate($source, 255, 255, 255));
        imagepng($source, $this->dossier.'/source.png');

        $cible = (new ImportIllustration($this->dossier))->importer($this->dossier.'/source.png', 'soupe');

        self::assertSame($this->dossier.'/images/assiettes/soupe.webp', $cible);
        $image = imagecreatefromwebp($cible);
        self::assertInstanceOf(\GdImage::class, $image);
        self::assertSame([ImportIllustration::COTE, ImportIllustration::COTE], [imagesx($image), imagesy($image)]);
        self::assertSame(127, imagecolorat($image, 5, 5) >> 24, 'Coin transparent.');
        self::assertSame(0, imagecolorat($image, 240, 120) >> 24, 'Assiette opaque.');
        self::assertSame(0, imagecolorat($image, 240, 240) >> 24, 'Le blanc entouré par l\'assiette reste opaque.');
    }

    public function testUnNomInvalideEstRefuse(): void
    {
        $source = imagecreatetruecolor(50, 50);
        imagepng($source, $this->dossier.'/source.png');

        $this->expectException(\InvalidArgumentException::class);
        (new ImportIllustration($this->dossier))->importer($this->dossier.'/source.png', '../neutre');
    }

    public function testUneImageIllisibleEstRefusee(): void
    {
        file_put_contents($this->dossier.'/source.png', 'pas une image');

        $this->expectException(\InvalidArgumentException::class);

        (new ImportIllustration($this->dossier))->importer($this->dossier.'/source.png', 'soupe');
    }
}
