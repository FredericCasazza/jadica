<?php

declare(strict_types=1);

namespace App\Twig\Composants;

use App\Entity\Periode;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Graphique « Repas servis par semaine » du tableau de bord (F5.4, maquette #gestion-accueil, .fig) : barres empilées,
 * une couleur par période (série 0 à 3, puis les couleurs se répètent), semaine en cours sur fond marqué, avec sa
 * valeur. SVG calculé ici, sans JavaScript ni dépendance (critère) ; il s'étire en largeur dans son cadre (viewBox).
 * Un tableau masqué donne les mêmes valeurs aux lecteurs d'écran.
 *
 * <twig:GraphiqueSemaines :periodes="graphique.periodes" :semaines="graphique.semaines" :maximum="graphique.maximum" />
 */
#[AsTwigComponent('GraphiqueSemaines')]
final class GraphiqueSemaines
{
    public const int LARGEUR = 720;
    public const int HAUTEUR = 260;
    private const int MARGE_GAUCHE = 44;
    private const int MARGE_DROITE = 8;
    private const int MARGE_HAUT = 24;
    private const int MARGE_BAS = 28;
    private const int SERIES = 4;

    /** @var list<Periode> */
    public array $periodes = [];

    /** @var list<array{lundi: \DateTimeImmutable, parPeriode: array<int, int>, total: int, enCours: bool}> */
    public array $semaines = [];

    public int $maximum = 0;

    /**
     * Graduations de l'axe vertical : un pas « rond » (1, 2 ou 5 × 10^n), quatre à cinq lignes.
     *
     * @return list<array{valeur: int, y: float}>
     */
    public function getGraduations(): array
    {
        [$pas, $plafond] = $this->echelle();
        $graduations = [];
        for ($valeur = 0; $valeur <= $plafond; $valeur += $pas) {
            $graduations[] = ['valeur' => $valeur, 'y' => $this->y($valeur)];
        }

        return $graduations;
    }

    /**
     * Une colonne par semaine : ses segments (un par période servie, de bas en haut), son libellé et sa position.
     *
     * @return list<array{x: float, largeur: float, milieu: float, sommet: float, total: int, enCours: bool, lundi: \DateTimeImmutable, impaire: bool, segments: list<array{y: float, hauteur: float, serie: int}>, fondX: float, fondLargeur: float}>
     */
    public function getColonnes(): array
    {
        $nombre = max(1, \count($this->semaines));
        $pas = (self::LARGEUR - self::MARGE_GAUCHE - self::MARGE_DROITE) / $nombre;
        $colonnes = [];
        foreach ($this->semaines as $rang => $semaine) {
            $segments = [];
            $cumul = 0;
            foreach ($this->periodes as $serie => $periode) {
                $valeur = $semaine['parPeriode'][(int) $periode->getId()] ?? 0;
                if ($valeur <= 0) {
                    continue;
                }
                $segments[] = ['y' => $this->y($cumul + $valeur), 'hauteur' => $this->y($cumul) - $this->y($cumul + $valeur), 'serie' => $serie % self::SERIES];
                $cumul += $valeur;
            }
            $x = self::MARGE_GAUCHE + $rang * $pas;
            $colonnes[] = [
                'x' => $x + $pas * 0.18,
                'largeur' => $pas * 0.64,
                'milieu' => $x + $pas / 2,
                'sommet' => $this->y($cumul),
                'total' => $semaine['total'],
                'enCours' => $semaine['enCours'],
                'lundi' => $semaine['lundi'],
                'impaire' => 1 === (\count($this->semaines) - 1 - $rang) % 2,
                'segments' => $segments,
                'fondX' => $x + $pas * 0.06,
                'fondLargeur' => $pas * 0.88,
            ];
        }

        return $colonnes;
    }

    /** Série de couleur d'une période dans la légende (même rang que dans les colonnes). */
    public function serie(int $rang): int
    {
        return $rang % self::SERIES;
    }

    public function getGauche(): int
    {
        return self::MARGE_GAUCHE;
    }

    public function getDroite(): int
    {
        return self::LARGEUR - self::MARGE_DROITE;
    }

    public function getBas(): int
    {
        return self::HAUTEUR - self::MARGE_BAS;
    }

    public function getHaut(): int
    {
        return self::MARGE_HAUT;
    }

    /**
     * Pas des graduations et haut de l'axe (au moins 8 % au-dessus de la plus haute barre, pour sa valeur).
     *
     * @return array{int, int}
     */
    public function echelle(): array
    {
        if ($this->maximum <= 0) {
            return [1, 4];
        }
        $brut = $this->maximum * 1.08 / 4;
        $ordre = 10 ** (int) floor(log10($brut));
        $pas = $ordre;
        foreach ([1, 2, 5, 10] as $multiple) {
            if ($multiple * $ordre >= $brut) {
                $pas = $multiple * $ordre;
                break;
            }
        }
        $pas = max(1, (int) $pas);

        return [$pas, (int) (ceil($this->maximum * 1.08 / $pas) * $pas)];
    }

    private function y(int $valeur): float
    {
        $plafond = $this->echelle()[1];
        $hauteur = self::HAUTEUR - self::MARGE_HAUT - self::MARGE_BAS;

        return round(self::MARGE_HAUT + $hauteur - $valeur / $plafond * $hauteur, 2);
    }
}
