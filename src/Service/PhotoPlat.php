<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\PhotoIllisibleException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Photos des fiches plats (F3.4) : chaque photo envoyée (JPEG ou PNG, contrôlée par SaisiePlat) est redressée selon
 * son orientation EXIF, réduite à COTE_MAXIMUM pixels de côté au plus et réencodée en JPEG sous un nom aléatoire.
 * Le réencodage retire les métadonnées (lieu de prise de vue…) et tout contenu qui ne serait pas l'image.
 *
 * Les photos sont servies depuis public/medias/plats/ (CHEMIN_PUBLIC), dossier hors de git, conservé par le
 * déploiement (git pull).
 */
final readonly class PhotoPlat
{
    public const string CHEMIN_PUBLIC = 'medias/plats';

    /** Plus grand côté d'une photo enregistrée, en pixels (décision de F3.4). */
    public const int COTE_MAXIMUM = 800;

    /** Qualité JPEG (0 à 100) des photos enregistrées (décision de F3.4). */
    public const int QUALITE = 82;

    /**
     * Plus grande image acceptée, en pixels (24 mégapixels, par exemple 6 000 × 4 000) : GD la décode en entier, à
     * environ 4 octets par pixel. Au-delà, une image légère (un PNG uni de 12 000 × 12 000 pèse 400 Ko) épuiserait la
     * mémoire de PHP. Limite technique, sans règle métier (revue de F3.4).
     */
    public const int PIXELS_MAXIMUM = 24_000_000;

    /** Nom d'un fichier enregistré par ce service : 32 caractères hexadécimaux, extension .jpg. */
    private const string MOTIF_NOM = '/^[0-9a-f]{32}\.jpg$/';

    public function __construct(
        #[Autowire('%dossier_photos_plats%')]
        private string $dossier,
        private Filesystem $fichiers = new Filesystem(),
    ) {
    }

    /**
     * Enregistre la photo et rend le nom du fichier créé.
     *
     * @throws PhotoIllisibleException si GD ne sait pas lire l'image, ou si elle dépasse PIXELS_MAXIMUM (SaisiePlat
     *                                 l'a normalement refusée avant : l'image n'est alors pas décodée)
     */
    public function enregistrer(File $fichier): string
    {
        $dimensions = @getimagesize($fichier->getPathname());
        if (false === $dimensions || $dimensions[0] * $dimensions[1] > self::PIXELS_MAXIMUM) {
            throw new PhotoIllisibleException();
        }

        $contenu = @file_get_contents($fichier->getPathname());
        $image = false === $contenu ? false : @imagecreatefromstring($contenu);
        if (false === $image) {
            throw new PhotoIllisibleException();
        }

        $image = $this->redresser($image, $fichier->getPathname());
        $image = $this->reduire($image);

        $nom = bin2hex(random_bytes(16)).'.jpg';
        $this->fichiers->mkdir($this->dossier);
        if (!imagejpeg($image, $this->chemin($nom), self::QUALITE)) {
            throw new \RuntimeException(\sprintf('Impossible d\'écrire la photo dans « %s ».', $this->dossier));
        }

        return $nom;
    }

    /** Supprime une photo enregistrée ; sans effet pour un nom qui n'est pas celui d'une photo de ce service. */
    public function supprimer(?string $nom): void
    {
        if (null !== $nom && 1 === preg_match(self::MOTIF_NOM, $nom)) {
            $this->fichiers->remove($this->chemin($nom));
        }
    }

    public function existe(string $nom): bool
    {
        return 1 === preg_match(self::MOTIF_NOM, $nom) && is_file($this->chemin($nom));
    }

    private function chemin(string $nom): string
    {
        return $this->dossier.'/'.$nom;
    }

    /** Photo de téléphone : l'orientation EXIF dit comment la tourner pour l'afficher à l'endroit. */
    private function redresser(\GdImage $image, string $chemin): \GdImage
    {
        if (!\function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($chemin);
        $angle = match (\is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return 0 === $angle ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /** Réduit l'image à COTE_MAXIMUM de côté au plus, sur fond blanc (la transparence d'un PNG n'existe pas en JPEG). */
    private function reduire(\GdImage $image): \GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $echelle = min(1, self::COTE_MAXIMUM / max($largeur, $hauteur));
        $nouvelleLargeur = max(1, (int) round($largeur * $echelle));
        $nouvelleHauteur = max(1, (int) round($hauteur * $echelle));

        $reduite = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
        imagefill($reduite, 0, 0, (int) imagecolorallocate($reduite, 255, 255, 255));
        imagecopyresampled($reduite, $image, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);

        return $reduite;
    }
}
