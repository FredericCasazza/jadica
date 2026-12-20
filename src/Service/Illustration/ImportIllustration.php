<?php

declare(strict_types=1);

namespace App\Service\Illustration;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Import d'une illustration d'assiette fournie (image carrée sur fond blanc) : le blanc qui entoure l'assiette devient
 * transparent (remplissage depuis les bords, bord adouci), l'image est ramenée à COTE pixels et enregistrée en WebP
 * sous public/images/assiettes/<nom>.webp (neutre.webp : l'assiette 2CA des plats sans photo).
 */
final readonly class ImportIllustration
{
    public const int COTE = 480;

    /** Dossier des illustrations, dans public/. */
    public const string DOSSIER = 'images/assiettes';

    /** Un pixel de fond est presque blanc (canal le plus faible) et peu coloré (écart entre canaux). */
    private const int FOND_MINIMUM = 238;
    private const int FOND_ECART = 14;

    /** Bord de l'assiette contre le fond : de plus en plus transparent de BORD_MINIMUM à FOND_MINIMUM. */
    private const int BORD_MINIMUM = 205;

    public function __construct(#[Autowire('%kernel.project_dir%/public')] private string $dossierPublic)
    {
    }

    /** @return string chemin du fichier écrit */
    public function importer(string $source, string $nom): string
    {
        if (1 !== preg_match('/^[a-z0-9_]+$/', $nom)) {
            throw new \InvalidArgumentException(\sprintf('Nom invalide : "%s" (minuscules, chiffres et _ seulement).', $nom));
        }
        $contenu = is_file($source) ? file_get_contents($source) : false;
        $image = false === $contenu || '' === $contenu ? false : @imagecreatefromstring($contenu);
        if (false === $image) {
            throw new \InvalidArgumentException(\sprintf('Image illisible : "%s".', $source));
        }

        $image = $this->recadrer($this->detourer($image));
        $finale = $this->redimensionner($image);

        $dossier = $this->dossierPublic.'/'.self::DOSSIER;
        if (!is_dir($dossier) && !mkdir($dossier, 0o775, true) && !is_dir($dossier)) {
            throw new \RuntimeException(\sprintf('Dossier impossible à créer : "%s".', $dossier));
        }
        $cible = $dossier.'/'.$nom.'.webp';
        if (!imagewebp($finale, $cible, 86)) {
            throw new \RuntimeException(\sprintf('Écriture impossible : "%s".', $cible));
        }

        return $cible;
    }

    /** Rend transparent le fond blanc relié aux bords de l'image, et adoucit le bord de ce qu'il entoure. */
    private function detourer(\GdImage $source): \GdImage
    {
        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopy($image, $source, 0, 0, 0, 0, $largeur, $hauteur);

        $fond = str_repeat("\0", $largeur * $hauteur);
        $file = new \SplQueue();
        for ($x = 0; $x < $largeur; ++$x) {
            $file->enqueue([$x, 0]);
            $file->enqueue([$x, $hauteur - 1]);
        }
        for ($y = 0; $y < $hauteur; ++$y) {
            $file->enqueue([0, $y]);
            $file->enqueue([$largeur - 1, $y]);
        }

        $transparent = imagecolorallocatealpha($image, 255, 255, 255, 127);
        while (!$file->isEmpty()) {
            [$x, $y] = $file->dequeue();
            $indice = $y * $largeur + $x;
            if ("\0" !== $fond[$indice] || !$this->estDuFond($image, $x, $y)) {
                continue;
            }
            $fond[$indice] = "\1";
            imagesetpixel($image, $x, $y, (int) $transparent);
            foreach ([[$x + 1, $y], [$x - 1, $y], [$x, $y + 1], [$x, $y - 1]] as [$vx, $vy]) {
                if ($vx >= 0 && $vy >= 0 && $vx < $largeur && $vy < $hauteur && "\0" === $fond[$vy * $largeur + $vx]) {
                    $file->enqueue([$vx, $vy]);
                }
            }
        }

        // Bord adouci : les pixels clairs qui touchent le fond deviennent en partie transparents.
        for ($y = 1; $y < $hauteur - 1; ++$y) {
            for ($x = 1; $x < $largeur - 1; ++$x) {
                $indice = $y * $largeur + $x;
                if ("\0" !== $fond[$indice] || ("\1" !== $fond[$indice - 1] && "\1" !== $fond[$indice + 1] && "\1" !== $fond[$indice - $largeur] && "\1" !== $fond[$indice + $largeur])) {
                    continue;
                }
                [$r, $v, $b] = $this->canaux($image, $x, $y);
                $clarte = min($r, $v, $b);
                if ($clarte > self::BORD_MINIMUM) {
                    $alpha = (int) round(127 * ($clarte - self::BORD_MINIMUM) / (self::FOND_MINIMUM - self::BORD_MINIMUM));
                    imagesetpixel($image, $x, $y, (int) imagecolorallocatealpha($image, $r, $v, $b, max(0, min(127, $alpha))));
                }
            }
        }

        return $image;
    }

    /** Carré transparent centré sur ce qui est visible (l'assiette), avec une petite marge : l'image n'est pas déformée. */
    private function recadrer(\GdImage $image): \GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        [$gauche, $haut, $droite, $bas] = [$largeur, $hauteur, -1, -1];
        for ($y = 0; $y < $hauteur; ++$y) {
            for ($x = 0; $x < $largeur; ++$x) {
                if ((imagecolorat($image, $x, $y) >> 24) < 120) {
                    [$gauche, $haut, $droite, $bas] = [min($gauche, $x), min($haut, $y), max($droite, $x), max($bas, $y)];
                }
            }
        }
        if ($droite < 0) {
            return $image; // Rien de visible : l'image est gardée telle quelle.
        }

        $cote = max(1, (int) ceil(max($droite - $gauche + 1, $bas - $haut + 1) * 1.02));
        $carre = imagecreatetruecolor($cote, $cote);
        imagealphablending($carre, false);
        imagesavealpha($carre, true);
        imagefill($carre, 0, 0, (int) imagecolorallocatealpha($carre, 255, 255, 255, 127));
        imagecopy($carre, $image, intdiv($cote - ($droite - $gauche + 1), 2), intdiv($cote - ($bas - $haut + 1), 2), $gauche, $haut, $droite - $gauche + 1, $bas - $haut + 1);

        return $carre;
    }

    /**
     * Ramène l'image à COTE pixels de côté. imagecopyresampled() plutôt qu'imagescale() : avec la libgd 2.3 du système
     * (CI, serveurs), imagescale() rend une zone entièrement transparente à peine opaque (alpha 126 au lieu de 127).
     */
    private function redimensionner(\GdImage $image): \GdImage
    {
        $finale = imagecreatetruecolor(self::COTE, self::COTE);
        imagealphablending($finale, false);
        imagesavealpha($finale, true);
        imagefill($finale, 0, 0, (int) imagecolorallocatealpha($finale, 255, 255, 255, 127));
        if (!imagecopyresampled($finale, $image, 0, 0, 0, 0, self::COTE, self::COTE, imagesx($image), imagesy($image))) {
            throw new \RuntimeException('Redimensionnement impossible.');
        }

        return $finale;
    }

    private function estDuFond(\GdImage $image, int $x, int $y): bool
    {
        [$r, $v, $b] = $this->canaux($image, $x, $y);

        return min($r, $v, $b) >= self::FOND_MINIMUM && max($r, $v, $b) - min($r, $v, $b) <= self::FOND_ECART;
    }

    /** @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} */
    private function canaux(\GdImage $image, int $x, int $y): array
    {
        $couleur = imagecolorat($image, $x, $y);

        return [($couleur >> 16) & 0xFF, ($couleur >> 8) & 0xFF, $couleur & 0xFF];
    }
}
