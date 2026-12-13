<?php

declare(strict_types=1);

namespace App\Service\Illustration;

use App\Enum\FormeAssiette;

/**
 * Dessine en SVG une assiette vue de dessus, à la place d'une photographie (port de docs/maquette/js/ui.js).
 *
 * Le tirage est reproductible : une même graine (le nom du plat, par exemple) donne toujours le même dessin.
 */
final class GenerateurAssiette
{
    private const int MODULE = 2147483647;

    private int $etat = 7;

    /** @var array<string, string> */
    private array $cache = [];

    /**
     * @param array{0: string, 1: string, 2: string} $couleurs principale, secondaire, accent (#RRGGBB)
     */
    public function dessiner(?FormeAssiette $forme, array $couleurs, string $graine, string $libelle): string
    {
        foreach ($couleurs as $couleur) {
            if (1 !== preg_match('/^#[0-9A-Fa-f]{6}$/', $couleur)) {
                throw new \InvalidArgumentException(\sprintf('Couleur invalide : "%s" (format attendu : #RRGGBB).', $couleur));
            }
        }

        $cle = ($forme->value ?? 'neutre').'|'.implode(',', $couleurs).'|'.$graine.'|'.$libelle;

        return $this->cache[$cle] ??= $this->construire($forme, $couleurs, $graine, $libelle);
    }

    /**
     * @param array{0: string, 1: string, 2: string} $couleurs
     */
    private function construire(?FormeAssiette $forme, array $couleurs, string $graine, string $libelle): string
    {
        $this->amorcer($graine);
        [$c1, $c2, $c3] = $couleurs;
        $d1 = self::nuancer($c1, -0.22);
        $l1 = self::nuancer($c1, 0.35);

        $g = match ($forme) {
            null => $this->neutre(),
            FormeAssiette::Soupe => $this->soupe($c1, $c2, $c3),
            FormeAssiette::Creme => $this->creme($c1, $c2, $c3, $l1),
            FormeAssiette::CremeBrulee => $this->cremeBrulee($c1, $c2, $c3),
            FormeAssiette::Pot => $this->petitPot($c1, $c2, $c3),
            FormeAssiette::Mijote => $this->mijote($c1, $c2, $c3),
            FormeAssiette::Rapee => $this->rapee($c1, $c2, $c3),
            FormeAssiette::Salade => $this->salade($c1, $c2, $c3),
            FormeAssiette::Graine => $this->graines($c1, $c2, $c3),
            FormeAssiette::Puree => $this->puree($c1, $c2, $c3),
            FormeAssiette::Pates => $this->pates($c1, $c2, $c3),
            FormeAssiette::Frites => $this->frites($c1, $c2, $c3),
            FormeAssiette::LegumeLong => $this->legumesLongs($c1, $c2, $c3),
            FormeAssiette::LegumeRond => $this->legumesRonds($c1, $c2, $c3),
            FormeAssiette::LegumeMix => $this->legumesVaries($c1, $c2, $c3),
            FormeAssiette::Poisson => $this->poisson($c1, $c2, $c3),
            FormeAssiette::Viande => $this->viande($c1, $c2, $c3),
            FormeAssiette::Volaille => $this->volaille($c1, $c2, $c3),
            FormeAssiette::Boulettes => $this->boulettes($c1, $c2, $c3, $d1, $l1),
            FormeAssiette::Gratin => $this->gratin($c1, $c2, $c3),
            FormeAssiette::TarteSalee => $this->quiche($c1, $c2, $c3),
            FormeAssiette::Tarte => '<path d="M100 100 L156 76 A60 60 0 0 1 152 132 Z" fill="'.$c2.'" stroke="'.$c3.'" stroke-width="3"/><path d="M100 100 L60 58 A58 58 0 0 1 154 74Z" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="5" stroke-linejoin="round"/>'
                .$this->repeter(5, static fn (int $i): string => '<path d="M'.(76 + $i * 13).' '.(66 - $i * 2).'q8 8 4 20" stroke="'.$c3.'" stroke-width="3" fill="none" opacity=".7"/>')
                .'<path d="M60 128c10 6 26 6 34 0" stroke="#6F8A3C" stroke-width="3" fill="none"/>',
            FormeAssiette::Gateau => $this->gateau($c1, $c2, $c3),
            FormeAssiette::Fromage => $this->fromagePart($c1, $c2, $c3),
            FormeAssiette::FromageRond => $this->fromageRond($c1, $c2, $c3),
            FormeAssiette::FruitAgrume => $this->agrumes($c1, $c2, $c3, $d1, $l1),
            FormeAssiette::FruitPomme => $this->pomme($c1, $c2, $c3, $d1),
            FormeAssiette::FruitPoire => $this->poire($c1, $c2, $c3, $d1),
            FormeAssiette::SaladeFruits => $this->saladeFruits($c1, $c2, $c3),
            FormeAssiette::Oeuf => $this->oeufs($c1, $c2, $c3),
            FormeAssiette::Omelette => $this->omelette($c1, $c2, $c3),
            FormeAssiette::Terrine => $this->terrine($c1, $c2, $c3),
            FormeAssiette::Charcuterie => $this->charcuterie($c1, $c2, $c3),
        };

        $assiette = ($forme?->estUnBol() ?? false)
            ? '<circle cx="104" cy="108" r="84" fill="#000" opacity=".07"/><circle cx="100" cy="100" r="84" fill="#FBF8F1"/><circle cx="100" cy="100" r="84" fill="none" stroke="#E3DACB" stroke-width="1.5"/><circle cx="100" cy="100" r="64" fill="#F1EBDD"/>'
            : '<circle cx="104" cy="108" r="90" fill="#000" opacity=".07"/><circle cx="100" cy="100" r="90" fill="#FBF8F1"/><circle cx="100" cy="100" r="90" fill="none" stroke="#E3DACB" stroke-width="1.5"/><circle cx="100" cy="100" r="66" fill="none" stroke="#ECE4D4" stroke-width="1.5"/>';

        return '<svg class="plate" viewBox="0 0 200 200" role="img" aria-label="'.htmlspecialchars($libelle, \ENT_QUOTES | \ENT_HTML5).'">'.$assiette.$g.'</svg>';
    }

    /**
     * Assiette neutre (plat sans forme choisie) : sur un disque crème, une fourchette, une toque de cuisinier et un
     * couteau, en gris. Le même dessin pour tous, quelles que soient les couleurs.
     */
    private function neutre(): string
    {
        $gris = '#9EA6AE';
        $creme = '#FBEFDD';

        return '<circle cx="100" cy="100" r="52" fill="'.$creme.'"/>'
            // Fourchette : quatre dents (les fentes sont creusées couleur crème), col resserré, manche arrondi.
            .'<path d="M56.6 86V72.8Q56.6 71.8 57.6 71.8H70.6Q71.6 71.8 71.6 72.8V86Q71.6 92 66.6 96L67.2 128Q67.2 131.4 64.1 131.4Q61 131.4 61 128L61.6 96Q56.6 92 56.6 86Z" fill="'.$gris.'"/>'
            .'<g fill="'.$creme.'"><rect x="58.7" y="70" width="2.1" height="14.4" rx="1.05"/><rect x="63.05" y="70" width="2.1" height="14.4" rx="1.05"/><rect x="67.4" y="70" width="2.1" height="14.4" rx="1.05"/></g>'
            // Couteau : dos droit, lame bombée à gauche, manche arrondi.
            .'<path d="M139.6 71.4Q141 71.4 141 73V108L141.4 127.6Q141.4 130.8 137.7 130.8Q134 130.8 134.1 127.6L134.8 109Q129.4 103 129.4 92Q129.4 80 137.4 72Q138.3 71.4 139.6 71.4Z" fill="'.$gris.'"/>'
            // Toque : trois bouffants et un bandeau, au trait épais (silhouette grise, intérieur crème), deux plis.
            .'<g fill="'.$gris.'"><circle cx="86" cy="94.5" r="13"/><circle cx="100.6" cy="87" r="13.8"/><circle cx="115.2" cy="94.5" r="13"/>'
            .'<rect x="84" y="90" width="32.4" height="16" rx="2"/><path d="M83.6 102L83 120.8Q83 123.6 85.8 123.2Q100.2 120.8 114.6 123.2Q117.4 123.6 117.4 120.8L116.8 102Z"/></g>'
            .'<g fill="'.$creme.'"><circle cx="86" cy="94.5" r="9"/><circle cx="100.6" cy="87" r="9.8"/><circle cx="115.2" cy="94.5" r="9"/>'
            .'<rect x="88" y="91" width="24.4" height="14" rx="1"/><path d="M87.8 102L87.4 117.6Q100.2 115.6 113 117.6L112.6 102Z"/></g>'
            .'<path d="M95.4 98.6V107.4M106.6 101.4L105.8 107.6" stroke="'.$gris.'" stroke-width="2.4" stroke-linecap="round"/>'
            .'<path d="M91.2 80.4L93.4 82.8M110 80.4L107.8 82.8" stroke="'.$gris.'" stroke-width="2" stroke-linecap="round"/>';
    }

    /**
     * Salade composée : feuilles frisées en deux verts (couleurs principale et secondaire) avec leurs nervures, rondelles
     * de concombre, quartiers de tomate (accent) et bâtonnets de carotte. Composition fixe, légèrement décalée d'un plat à
     * l'autre.
     */
    private function salade(string $c1, string $c2, string $c3): string
    {
        $bouge = fn (): float => ($this->hasard() - 0.5) * 3;
        // Feuille frisée : ellipse bordée d'une couronne de petites bosses, nervure en Y plus claire.
        $feuille = function (float $cx, float $cy, float $r, string $couleur, ?float $nervure = null) use ($bouge): string {
            [$cx, $cy] = [$cx + $bouge(), $cy + $bouge()];
            $n = max(7, (int) round($r * 0.75));
            $svg = '<circle cx="'.self::n($cx).'" cy="'.self::n($cy).'" r="'.self::n($r).'" fill="'.$couleur.'"/>';
            for ($i = 0; $i < $n; ++$i) {
                $a = ($i + $this->hasard() * 0.3) * 2 * \M_PI / $n;
                $svg .= '<circle cx="'.self::n($cx + cos($a) * $r).'" cy="'.self::n($cy + sin($a) * $r).'" r="'.self::n(3 + $r * 0.12 + $this->hasard() * 1.5).'" fill="'.$couleur.'"/>';
            }
            if (null !== $nervure) {
                $g = 'translate('.self::n($cx).' '.self::n($cy).') rotate('.self::n($nervure).')';
                $svg .= '<path d="M0 '.self::n($r * 0.7).'V'.self::n(-$r * 0.3).'M0 '.self::n($r * 0.1).'L'.self::n(-$r * 0.4).' '.self::n(-$r * 0.45).'M0 '.self::n($r * 0.1).'L'.self::n($r * 0.4).' '.self::n(-$r * 0.45).'" stroke="'.self::nuancer($couleur, 0.3).'" stroke-width="1.3" fill="none" stroke-linecap="round" transform="'.$g.'"/>';
            }

            return $svg;
        };
        $concombre = static function (float $x, float $y, float $r) use ($bouge): string {
            [$x, $y] = [$x + $bouge(), $y + $bouge()];
            $svg = '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r).'" fill="#5E9E2E"/><circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r * 0.8).'" fill="#E2F0B4"/>';
            for ($i = 0; $i < 5; ++$i) {
                $a = $i * 2 * \M_PI / 5 - \M_PI / 2;
                $svg .= '<ellipse cx="'.self::n($x + cos($a) * $r * 0.3).'" cy="'.self::n($y + sin($a) * $r * 0.3).'" rx="'.self::n($r * 0.09).'" ry="'.self::n($r * 0.15).'" fill="#BCD98A" transform="rotate('.self::n(rad2deg($a) + 90).' '.self::n($x + cos($a) * $r * 0.3).' '.self::n($y + sin($a) * $r * 0.3).')"/>';
            }

            return $svg;
        };
        // Quartier de tomate : demi-disque, côté plat le long de l'axe x avant rotation.
        $tomate = function (float $x, float $y, float $r, float $angle) use ($c3, $bouge): string {
            $chair = self::nuancer($c3, -0.08);
            $pepins = self::nuancer($c3, 0.25);
            $i = $r * 0.74;

            return '<g transform="translate('.self::n($x + $bouge()).' '.self::n($y + $bouge()).') rotate('.self::n($angle + ($this->hasard() - 0.5) * 10).')">'
                .'<path d="M'.self::n(-$r).' 0A'.self::n($r).' '.self::n($r).' 0 0 0 '.self::n($r).' 0Z" fill="'.$c3.'"/>'
                .'<path d="M'.self::n(-$i).' 1.2A'.self::n($i).' '.self::n($i).' 0 0 0 '.self::n($i).' 1.2Z" fill="'.$chair.'"/>'
                .'<path d="M'.self::n(-$i * 0.5).' 2.5v'.self::n($r * 0.22).'M0 2.5v'.self::n($r * 0.3).'M'.self::n($i * 0.5).' 2.5v'.self::n($r * 0.22).'" stroke="'.$c3.'" stroke-width="'.self::n($r * 0.2).'" stroke-linecap="round"/>'
                .'<circle cx="'.self::n(-$i * 0.5).'" cy="'.self::n($r * 0.3).'" r="'.self::n($r * 0.08).'" fill="'.$pepins.'"/><circle cy="'.self::n($r * 0.38).'" r="'.self::n($r * 0.08).'" fill="'.$pepins.'"/><circle cx="'.self::n($i * 0.5).'" cy="'.self::n($r * 0.3).'" r="'.self::n($r * 0.08).'" fill="'.$pepins.'"/>'
                .'</g>';
        };
        $carotte = static fn (string $d): string => '<path d="'.$d.'" stroke="#F59A1E" stroke-width="3.6" fill="none" stroke-linecap="round"/>';

        $fonce = self::nuancer($c1, -0.15);

        return $feuille(100, 101, 42, $fonce)
            .$feuille(98, 64, 17, $c1, 0).$feuille(64, 90, 16, $c1, 25).$feuille(134, 86, 16, $c1, -20).$feuille(132, 120, 15, $c1, 0)
            .$feuille(76, 122, 16, $c2, 10).$feuille(104, 89, 15, $c2, 0).$feuille(130, 103, 14, $c2, -10).$feuille(102, 138, 13, $c1)
            .$carotte('M68 61L77 68').$carotte('M80 102Q94 98 103 89').$carotte('M129 117Q134 108 141.5 103').$carotte('M96 126L109 141')
            .$concombre(86, 77, 13).$concombre(110, 110, 13).$concombre(91, 142, 11.5)
            .$tomate(124, 76, 19, 35).$tomate(62, 106, 19, -55).$tomate(121, 129, 19, 18);
    }

    /**
     * Nid de crudités râpées : fins brins légèrement courbés en plusieurs nuances (des plus sombres, dessous, aux plus
     * clairs, dessus), quelques brins pâles, ciboulette ciselée, graines de courge et un brin de persil au centre.
     */
    private function rapee(string $c1, string $c2, string $c3): string
    {
        // Fond du tas, rond et doux : les brins le débordent, ce qui donne au nid un contour effiloché.
        $svg = '<circle cx="100" cy="101" r="36" fill="'.self::nuancer($c1, 0.3).'"/>';

        // Couches successives : la profondeur vient de l'ordre de dessin.
        foreach ([[self::nuancer($c1, -0.1), 46, 38], [$c1, 50, 37], [$c2, 40, 35], [self::nuancer($c2, 0.6), 18, 33], [self::nuancer($c1, 0.2), 16, 30]] as [$couleur, $nombre, $rayon]) {
            $svg .= $this->repeter($nombre, function () use ($couleur, $rayon): string {
                [$x, $y] = $this->dansCercle($rayon);
                $a = $this->hasard() * 3.1416;
                $l = 7 + $this->hasard() * 7;
                $dx = cos($a) * $l;
                $dy = sin($a) * $l;
                $courbure = ($this->hasard() - 0.5) * 6;

                return '<path d="M'.self::n($x - $dx).' '.self::n($y - $dy).'Q'.self::n($x - $dy * $courbure / $l).' '.self::n($y + $dx * $courbure / $l).' '.self::n($x + $dx).' '.self::n($y + $dy).'" stroke="'.$couleur.'" stroke-width="'.self::n(1.7 + $this->hasard() * 0.9).'" fill="none" stroke-linecap="round"/>';
            });
        }

        // Ciboulette ciselée.
        $svg .= $this->repeter(16, function () use ($c3): string {
            [$x, $y] = $this->dansCercle(38);
            $a = $this->hasard() * 3.1416;

            return '<path d="M'.self::n($x).' '.self::n($y).'l'.self::n(cos($a) * 4).' '.self::n(sin($a) * 4).'" stroke="'.$c3.'" stroke-width="1.6" stroke-linecap="round"/>';
        });

        // Graines de courge.
        $graine = self::nuancer($c3, 0.15);
        $bord = self::nuancer($c3, -0.35);
        $svg .= $this->repeter(3, function (int $i) use ($graine, $bord): string {
            $angle = $i * 2.09 + $this->hasard() * 0.8;
            $distance = 16 + $this->hasard() * 14;
            $x = self::n(100 + cos($angle) * $distance);
            $y = self::n(101 + sin($angle) * $distance);

            return '<ellipse cx="'.$x.'" cy="'.$y.'" rx="6" ry="3.6" fill="'.$graine.'" stroke="'.$bord.'" stroke-width=".9" transform="rotate('.self::n($this->hasard() * 180).' '.$x.' '.$y.')"/>';
        });

        [$x, $y] = $this->dansCercle(6);

        return $svg.$this->persil($x + 3, $y - 6, -20 + $this->hasard() * 40, 1.25, $c3);
    }

    /** Brin de persil : tige et trois folioles dentelées, la tige vers le bas avant rotation. */
    private function persil(float $x, float $y, float $angle, float $echelle, string $couleur): string
    {
        $foliole = '<path d="M0 0C-4-2-7-6-5-10L-3-9-3-13-1-11 0-15 1-11 3-13 3-9 5-10C7-6 4-2 0 0Z" fill="'.$couleur.'"/><path d="M0 0V-10" stroke="'.self::nuancer($couleur, 0.35).'" stroke-width=".7"/>';

        return '<g transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n($angle).') scale('.self::n($echelle).')"><path d="M0 0q-3 8-2 15" stroke="'.$couleur.'" stroke-width="1.4" fill="none" stroke-linecap="round"/>'
            .'<g transform="rotate(-62)">'.$foliole.'</g><g transform="rotate(58)">'.$foliole.'</g><g transform="translate(0 -1)">'.$foliole.'</g></g>';
    }

    /**
     * Tas de macaronis : un fond de sauce, puis des coudes de plus en plus clairs (ceux du dessous teintés par la sauce,
     * couleur d'accent), certains montrant leur ouverture, et de la ciboulette. La sauce est la
     * couleur d'accent : la ciboulette a son propre vert.
     */
    private function pates(string $c1, string $c2, string $c3): string
    {
        $vert = '#5E8C3A';
        $svg = '<circle cx="100" cy="101" r="41" fill="'.self::melanger($c1, $c3, 0.7).'"/>';

        foreach ([[0.6, 28, 37, false], [0.3, 18, 34, true], [0, 18, 30, true]] as [$sauce, $nombre, $rayon, $ouverture]) {
            $svg .= $this->repeter($nombre, function () use ($c1, $c2, $c3, $sauce, $rayon, $ouverture): string {
                [$x, $y] = $this->dansCercle($rayon);
                $teinte = self::melanger($this->hasard() > 0.5 ? $c1 : $c2, $c3, $sauce);
                $bord = self::nuancer($teinte, -0.18);
                $courbe = self::n(-8 - $this->hasard() * 6);
                $coude = 'M-13 5Q0 '.$courbe.' 13 5';
                $tube = '<g transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n($this->hasard() * 360).')" fill="none" stroke-linecap="round">'
                    .'<path d="'.$coude.'" stroke="'.$bord.'" stroke-width="10.6"/><path d="'.$coude.'" stroke="'.$teinte.'" stroke-width="8.6"/>'
                    .'<path d="M-9 0Q0 '.self::n((float) $courbe - 3).' 9 0" stroke="#FFF" stroke-width="1.8" opacity=".35"/>';

                return $tube.($ouverture && $this->hasard() > 0.55
                    ? '<ellipse cx="13.4" cy="5.6" rx="4.3" ry="3.9" fill="'.$teinte.'" stroke="'.$bord.'"/><ellipse cx="13.7" cy="5.9" rx="2" ry="1.7" fill="'.self::nuancer($teinte, -0.3).'" stroke="none"/>'
                    : '').'</g>';
            });
        }

        $svg .= $this->repeter(12, function () use ($vert): string {
            [$x, $y] = $this->dansCercle(36);

            return '<rect x="'.self::n($x - 1.6).'" y="'.self::n($y - 1.3).'" width="3.2" height="2.6" rx=".7" fill="'.$vert.'" transform="rotate('.self::n($this->hasard() * 180).' '.self::n($x).' '.self::n($y).')"/>';
        });

        return $svg;
    }

    /**
     * Trois agrumes en triangle (deux derrière, un devant), chacun avec sa queue et sa feuille, une feuille posée à
     * gauche et deux quartiers pelés devant à droite. Pas de dégradé : plusieurs SVG d'une page partageraient ses
     * identifiants ; le volume vient de disques superposés.
     */
    private function agrumes(string $c1, string $c2, string $c3, string $d1, string $l1): string
    {
        $svg = $this->agrume(74, 84, 25.5, 28, $c1, $c3, $d1, $l1);
        $svg .= $this->agrume(123, 87, 25, 34, $c1, $c3, $d1, $l1);
        $svg .= $this->feuille(73, 135, -140, 19, $c3);
        $svg .= $this->agrume(94, 120, 24, 22, $c1, $c3, $d1, $l1);

        // Quartiers : écorce pâle sur l'arrondi, chair plus claire striée depuis le cœur.
        $chair = self::nuancer($c1, 0.25);
        $quartier = '<path d="M-15 0Q0-4 15 0A15 15 0 0 1-15 0Z" fill="'.$chair.'" stroke="'.$c2.'" stroke-width="2.2" stroke-linejoin="round"/>'
            .'<path d="M0-1.5 0 12M0-1.5-7 10M0-1.5 7 10M0-1.5-11.5 6M0-1.5 11.5 6" stroke="'.$c2.'" stroke-width=".8" opacity=".8"/>';

        return $svg.'<g transform="translate(119 128) rotate(-28)"><ellipse cx="1" cy="6" rx="15" ry="9" fill="#000" opacity=".06"/>'.$quartier.'</g>'
            .'<g transform="translate(101 140) rotate(4)"><ellipse cx="1" cy="6" rx="15" ry="9" fill="#000" opacity=".06"/>'.$quartier.'</g>';
    }

    /** Un agrume : ombre, peau à reflet, pores, queue et feuille tournée de $angleFeuille degrés. */
    private function agrume(float $x, float $y, float $r, float $angleFeuille, string $c1, string $c3, string $d1, string $l1): string
    {
        $svg = '<circle cx="'.self::n($x + 3).'" cy="'.self::n($y + 4).'" r="'.self::n($r).'" fill="#000" opacity=".07"/>'
            .'<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r).'" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="1.6"/>'
            .'<circle cx="'.self::n($x - $r * 0.12).'" cy="'.self::n($y - $r * 0.14).'" r="'.self::n($r * 0.78).'" fill="'.$l1.'" opacity=".15"/>'
            .'<ellipse cx="'.self::n($x - $r * 0.4).'" cy="'.self::n($y - $r * 0.42).'" rx="'.self::n($r * 0.24).'" ry="'.self::n($r * 0.17).'" fill="#FFF" opacity=".4" transform="rotate(-30 '.self::n($x - $r * 0.4).' '.self::n($y - $r * 0.42).')"/>'
            .'<circle cx="'.self::n($x - $r * 0.08).'" cy="'.self::n($y - $r * 0.5).'" r="'.self::n($r * 0.07).'" fill="#FFF" opacity=".4"/>';

        $svg .= $this->repeter(9, function () use ($x, $y, $r, $d1): string {
            $angle = $this->hasard() * 6.283;
            $distance = (0.3 + $this->hasard() * 0.6) * $r;

            return '<circle cx="'.self::n($x + cos($angle) * $distance).'" cy="'.self::n($y + sin($angle) * $distance).'" r=".7" fill="'.$d1.'" opacity=".45"/>';
        });

        $qx = $x + $r * 0.1;
        $qy = $y - $r * 0.8;

        return $svg.'<path d="M'.self::n($qx).' '.self::n($qy + 2).'l-.8-3.5" stroke="'.self::nuancer($c3, -0.3).'" stroke-width="2" stroke-linecap="round"/>'
            .$this->feuille($qx - 0.3, $qy - 1.8, -$angleFeuille, 19, $c3);
    }

    /** Feuille en amande avec sa nervure, la pointe vers $angle degrés (0 : vers la droite). */
    private function feuille(float $x, float $y, float $angle, float $longueur, string $c3): string
    {
        $k = $longueur / 20;

        return '<g transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n($angle).') scale('.self::n($k).')">'
            .'<path d="M0 0C5-6 13-7 20 0 13 7 5 6 0 0Z" fill="'.$c3.'"/><path d="M1 0Q10-1 18 0" stroke="'.self::nuancer($c3, 0.3).'" stroke-width=".9" fill="none"/></g>';
    }

    /**
     * Pomme entière (peau : couleur principale) avec sa queue (accent), sa feuille et son reflet, et un quartier coupé
     * devant à droite (chair : secondaire) avec ses pépins.
     */
    private function pomme(string $c1, string $c2, string $c3, string $d1): string
    {
        $forme = 'M93 83C86 79 74 77 66 82C56 89 55 104 58 114C62 127 72 136 82 135C88 134 90 133 93 134C97 133 99 134 104 135C114 134 124 122 125 108C126 94 124 84 114 80C106 77 100 80 93 83Z';

        return '<ellipse cx="94" cy="139" rx="32" ry="5.5" fill="#000" opacity=".08"/>'
            .'<path d="'.$forme.'" fill="'.$c1.'"/>'
            .'<path d="M74 87Q66 92 66 104" stroke="#FFF" stroke-width="4" fill="none" stroke-linecap="round" opacity=".4"/>'
            .'<path d="M93 86Q92 74 97 68" stroke="'.$c3.'" stroke-width="3.6" fill="none" stroke-linecap="round"/>'
            .$this->feuille(98, 79, -28, 32, '#7A9A3A')
            // Quartier coupé.
            .'<ellipse cx="116" cy="146" rx="26" ry="4.5" fill="#000" opacity=".08"/>'
            .'<path d="M87 118L136 101C146 114 144 134 128 142C114 149 96 146 89 134C86 129 86 123 87 118Z" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="1" stroke-linejoin="round"/>'
            .'<path d="M90 119L134 104C141 116 139 131 126 138C113 144 98 141 92 132C89 128 89 123 90 119Z" fill="'.$c2.'"/>'
            .'<ellipse cx="108" cy="122" rx="1.9" ry="3.6" fill="#8A5428" transform="rotate(10 108 122)"/>'
            .'<ellipse cx="116" cy="118.5" rx="1.9" ry="3.6" fill="#8A5428" transform="rotate(-40 116 118.5)"/>';
    }

    /**
     * Cinq boulettes en grappe (trois derrière, deux devant) près d'une flaque de sauce en bas à droite, semée
     * d'herbes : boulettes en couleur principale, sauce en secondaire, herbes en accent.
     */
    private function boulettes(string $c1, string $c2, string $c3, string $d1, string $l1): string
    {
        $svg = $this->flaque(125, 122, 29, 21, 0.16, $c2)
            .'<path d="M108 133q8 4 18 1M132 108q6 0 10 4" stroke="'.self::nuancer($c2, 0.35).'" stroke-width="2.2" fill="none" stroke-linecap="round" opacity=".8"/>'
            .$this->repeter(4, function (int $i) use ($c3): string {
                $x = [127, 136, 122, 116][$i] + $this->hasard() * 3;
                $y = [111, 116, 121, 127][$i] + $this->hasard() * 3;

                return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="2.6" ry="1.4" fill="'.$c3.'" transform="rotate('.self::n(-40 + $this->hasard() * 80).' '.self::n($x).' '.self::n($y).')"/>';
            });

        foreach ([[66, 76, 18], [96, 69, 19], [114, 94, 19.5], [62, 107, 19], [93, 118, 19.5]] as [$x, $y, $r]) {
            $svg .= '<ellipse cx="'.self::n($x + 3).'" cy="'.self::n($y + 5).'" rx="'.self::n($r).'" ry="'.self::n($r * 0.9).'" fill="#000" opacity=".08"/>'
                .$this->flaque($x, $y, $r, $r, 0.05, $c1, $d1);
            // Grain de la viande : taches claires et sombres, reflet, deux brins d'herbe.
            $svg .= $this->repeter(13, function (int $i) use ($x, $y, $r, $d1, $l1): string {
                $angle = $this->hasard() * 6.283;
                $distance = sqrt($this->hasard()) * $r * 0.75;
                $sombre = 0 === $i % 3;

                return '<ellipse cx="'.self::n($x + cos($angle) * $distance).'" cy="'.self::n($y + sin($angle) * $distance).'" rx="'.self::n(1.6 + $this->hasard() * 1.6).'" ry="'.self::n(1.2 + $this->hasard() * 1.2).'" fill="'.($sombre ? $d1 : $l1).'" opacity="'.($sombre ? '.35' : '.6').'"/>';
            });
            $svg .= '<ellipse cx="'.self::n($x - $r * 0.35).'" cy="'.self::n($y - $r * 0.42).'" rx="'.self::n($r * 0.3).'" ry="'.self::n($r * 0.2).'" fill="#FFF" opacity=".3" transform="rotate(-25 '.self::n($x - $r * 0.35).' '.self::n($y - $r * 0.42).')"/>'
                .$this->repeter(2, function () use ($x, $y, $r, $c3): string {
                    $hx = $x - $r * 0.4 + $this->hasard() * $r * 0.9;
                    $hy = $y - $r * 0.2 + $this->hasard() * $r * 0.6;

                    return '<ellipse cx="'.self::n($hx).'" cy="'.self::n($hy).'" rx="1.6" ry="1" fill="'.$c3.'" transform="rotate('.self::n(-60 + $this->hasard() * 120).' '.self::n($hx).' '.self::n($hy).')"/>';
                });
        }

        return $svg;
    }

    /**
     * Crème lisse remplissant le bol : bord plus soutenu (couleur secondaire), volutes claires et ombrées, reflets
     * brillants le long du bord, et une pincée d'épice (accent) en traînée oblique.
     */
    private function creme(string $c1, string $c2, string $c3, string $l1): string
    {
        $svg = '<circle cx="100" cy="100" r="58" fill="'.$c2.'"/><circle cx="100" cy="100" r="56" fill="'.$c1.'"/>'
            .'<circle cx="97" cy="96" r="47" fill="'.$l1.'" opacity=".35"/>'
            // Volutes : bandes claires et ombrées, larges et transparentes.
            .'<g fill="none" stroke-linecap="round">'
            .'<path d="M62 118C66 96 86 84 108 82S140 70 146 58" stroke="'.$l1.'" stroke-width="9" opacity=".45"/>'
            .'<path d="M70 136C90 140 112 132 124 118S138 96 150 92" stroke="'.$l1.'" stroke-width="7" opacity=".4"/>'
            .'<path d="M60 102C64 120 80 128 100 126" stroke="'.$c2.'" stroke-width="6" opacity=".35"/>'
            .'<path d="M96 70C112 64 130 66 140 76" stroke="'.$c2.'" stroke-width="5" opacity=".3"/>'
            // Reflets brillants.
            .'<path d="M56 96Q60 72 80 60" stroke="#FFF" stroke-width="2.6" opacity=".6"/>'
            .'<path d="M108 140Q122 138 132 130" stroke="#FFF" stroke-width="2.4" opacity=".55"/>'
            .'<path d="M96 116Q114 110 126 96" stroke="#FFF" stroke-width="1.8" opacity=".4"/>'
            .'<path d="M140 108Q144 116 140 122" stroke="#FFF" stroke-width="2" opacity=".5"/>'
            .'</g>'
            .'<ellipse cx="74" cy="64" rx="4" ry="1.6" fill="#FFF" opacity=".55" transform="rotate(-25 74 64)"/>'
            .'<ellipse cx="51" cy="82" rx="1.5" ry="3.2" fill="#FFF" opacity=".5" transform="rotate(20 51 82)"/>'
            .'<circle cx="128" cy="131" r="1.6" fill="#FFF" opacity=".55"/>';

        // Épice : traînée oblique de points de tailles variées.
        return $svg.$this->repeter(28, function () use ($c3): string {
            $t = $this->hasard();
            $ecart = ($this->hasard() - 0.5) * (26 - $t * 10);
            $x = 70 + $t * 54 + $ecart * 0.5;
            $y = 102 - $t * 22 + $ecart * 0.8;
            $r = $this->hasard() > 0.75 ? 1.6 + $this->hasard() * 0.8 : 0.5 + $this->hasard() * 0.9;

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r).'" fill="'.$c3.'" opacity=".85"/>';
        });
    }

    /**
     * Crème brûlée : crème (couleur principale) dorée au centre (secondaire), grain de sucre, éclats de caramel brûlé
     * (accent) plus serrés au milieu, quelques-uns brillants, et des reflets sur le bord.
     */
    private function cremeBrulee(string $c1, string $c2, string $c3): string
    {
        $caramel = self::melanger($c2, $c3, 0.5);
        $svg = '<circle cx="100" cy="100" r="57" fill="'.$c1.'"/><circle cx="100" cy="100" r="55.5" fill="none" stroke="'.self::nuancer($c1, 0.35).'" stroke-width="1.5" opacity=".7"/>'
            .'<g opacity=".35">'.$this->flaque(101, 100, 45, 43, 0.12, $c2).'</g>';

        // Marbrure dorée puis caramélisée : taches qui se chevauchent, plus foncées vers le centre.
        foreach ([[$c2, 34, 40, 5, 9, '.3'], [$caramel, 20, 28, 4, 8, '.35']] as [$couleur, $nombre, $rayon, $min, $ecart, $opacite]) {
            $svg .= $this->repeter($nombre, function () use ($couleur, $rayon, $min, $ecart, $opacite): string {
                [$x, $y] = $this->dansCercle($rayon);
                $rx = $min + $this->hasard() * $ecart;

                return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n($rx).'" ry="'.self::n($rx * (0.6 + $this->hasard() * 0.4)).'" fill="'.$couleur.'" opacity="'.$opacite.'" transform="rotate('.self::n($this->hasard() * 180).' '.self::n($x).' '.self::n($y).')"/>';
            });
        }

        // Grain du sucre.
        $svg .= $this->repeter(55, function () use ($c2): string {
            [$x, $y] = $this->dansCercle(53);

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(0.5 + $this->hasard() * 0.7).'" fill="'.$c2.'" opacity=".6"/>';
        });

        // Éclats de caramel, plus nombreux au centre.
        $svg .= $this->repeter(38, function () use ($c3, $caramel): string {
            [$x, $y] = $this->dansCercle(40 * (0.3 + $this->hasard() * 0.7));
            $rx = 1.6 + $this->hasard() * 2.6;
            $ry = $rx * (0.5 + $this->hasard() * 0.4);
            $a = self::n($this->hasard() * 180);
            $eclat = $this->flaque($x, $y, $rx, $ry * 1.3, 0.7, $this->hasard() > 0.4 ? $c3 : $caramel);

            return $eclat.($rx > 3 ? '<ellipse cx="'.self::n($x - $rx * 0.3).'" cy="'.self::n($y - $ry * 0.4).'" rx="'.self::n($rx * 0.4).'" ry=".5" fill="#FFF" opacity=".6" transform="rotate('.$a.' '.self::n($x).' '.self::n($y).')"/>' : '');
        });

        return $svg.'<ellipse cx="82" cy="53" rx="9" ry="2.2" fill="#FFF" opacity=".55" transform="rotate(-12 82 53)"/>'
            .'<path d="M58 76Q61 66 69 60" stroke="#FFF" stroke-width="2.6" fill="none" stroke-linecap="round" opacity=".5"/>'
            .'<ellipse cx="128" cy="124" rx="5.5" ry="2" fill="#FFF" opacity=".5" transform="rotate(-25 128 124)"/>';
    }

    /**
     * Tas de frites en volume : longs bâtonnets entrecroisés en trois couches (les plus cuites dessous), chacun avec
     * son ombre, une face éclairée (principale ou secondaire), un flanc et un bout plus cuits (vers l'accent) et une
     * surface légèrement marbrée.
     */
    private function frites(string $c1, string $c2, string $c3): string
    {
        $svg = '';

        foreach ([[self::melanger($c1, $c3, 0.15), 6, 32], [$c1, 6, 27], [$c2, 5, 20]] as [$couleur, $nombre, $rayon]) {
            $svg .= $this->repeter($nombre, function () use ($couleur, $c1, $c3, $rayon): string {
                [$x, $y] = $this->dansCercle($rayon);
                $l = 56 + $this->hasard() * 20;
                $e = 10 + $this->hasard() * 1.6;
                $angle = self::n($this->hasard() * 180);
                $dessus = $this->hasard() > 0.7 ? $c1 : $couleur;
                $flanc = self::melanger($dessus, $c3, 0.4);
                $demi = self::n($l / 2);
                $haut = self::n(-$e / 2);
                $cadre = '" width="'.self::n($l).'" height="'.self::n($e).'" rx="1.8"';

                return '<g transform="translate('.self::n($x + 2).' '.self::n($y + 3).') rotate('.$angle.')"><rect x="-'.$demi.'" y="'.$haut.$cadre.' fill="#000" opacity=".07"/></g>'
                    .'<g transform="translate('.self::n($x).' '.self::n($y).') rotate('.$angle.')">'
                    .'<rect x="-'.$demi.'" y="'.$haut.$cadre.' fill="'.$flanc.'" stroke="'.self::melanger($dessus, $c3, 0.65).'" stroke-width=".8"/>'
                    .'<rect x="-'.self::n($l / 2 - 0.6).'" y="'.self::n(-$e / 2 + 0.6).'" width="'.self::n($l - 3.6).'" height="'.self::n($e * 0.64).'" rx="1.4" fill="'.$dessus.'"/>'
                    .'<rect x="'.self::n($l / 2 - 2.8).'" y="'.self::n(-$e / 2 + 0.5).'" width="2.3" height="'.self::n($e - 1).'" rx=".8" fill="'.self::melanger($dessus, $c3, 0.6).'"/>'
                    .'<ellipse cx="'.self::n(-$l * 0.2).'" cy="'.self::n(-$e * 0.2).'" rx="'.self::n($l * 0.12).'" ry="1" fill="#FFF" opacity=".3"/>'
                    .'<ellipse cx="'.self::n($l * 0.18).'" cy="'.self::n(-$e * 0.12).'" rx="'.self::n($l * 0.07).'" ry=".9" fill="'.$flanc.'" opacity=".35"/>'
                    .'</g>';
            });
        }

        return $svg;
    }

    /**
     * Part de fromage vue de dessus : pâte (couleur principale) avec un biseau clair le long de la coupe (secondaire)
     * et une tranche plus soutenue en bas, croûte en volume à droite (accent), trous, reflets, ombre portée et un brin
     * de ciboulette sur l'assiette.
     */
    private function fromagePart(string $c1, string $c2, string $c3): string
    {
        $creux = self::melanger($c1, $c3, 0.35);
        $svg = '<path d="M52 126L141 126 150 120Z" fill="#000" opacity=".07"/><path d="M50 125H143L146 128H54Z" fill="#000" opacity=".06"/>'
            // Croûte : flanc et dessus arrondi.
            .'<path d="M133 63Q137 60 141 61.5L148.5 118Q147 124 142 124.5Z" fill="'.$c3.'" stroke="'.self::nuancer($c3, -0.15).'" stroke-width=".8" stroke-linejoin="round"/>'
            .'<ellipse cx="137" cy="62.2" rx="4" ry="1.8" fill="'.self::melanger($c3, $c2, 0.45).'" transform="rotate(-8 137 62.2)"/>'
            // Pâte, biseau le long de la coupe, tranche du bas.
            .'<path d="M49.8 122Q49 121 51 120L134 62.5 141.5 124.4 52 124.4Q49.6 124 49.8 122Z" fill="'.$c1.'"/>'
            .'<path d="M51 120L134 62.5 135 67 58 120.5Z" fill="'.$c2.'" opacity=".85"/>'
            .'<path d="M52 121.2H141.2L141.5 124.4H52Z" fill="'.self::melanger($c1, $c3, 0.22).'"/>'
            // Reflets le long de la coupe.
            .'<g stroke="#FFF" stroke-linecap="round" opacity=".6"><path d="M112 80l8-5.5" stroke-width="1.8"/><path d="M94 92.5l6-4" stroke-width="1.5"/><path d="M75 105l3-2" stroke-width="1.3"/></g>';

        // Trous : creux plus soutenu, lèvre claire en bas.
        foreach ([[127, 82, 1.6], [114, 94, 2], [121, 106, 2.6], [104, 106, 1.4], [97, 114, 1.8], [83, 110, 1.7], [130, 112, 1.7], [110, 116, 1.2], [70, 118, 1.3], [124, 96, 1.1], [93, 105, 1]] as [$x, $y, $r]) {
            $x += $this->hasard() * 2 - 1;
            $y += $this->hasard() * 2 - 1;
            $svg .= '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n($r * 1.15).'" ry="'.self::n($r).'" fill="'.$creux.'"/>'
                .'<path d="M'.self::n($x - $r).' '.self::n($y + $r * 0.4).'Q'.self::n($x).' '.self::n($y + $r * 1.3).' '.self::n($x + $r).' '.self::n($y + $r * 0.4).'" stroke="'.$c2.'" stroke-width=".6" fill="none"/>';
        }

        // Ciboulette.
        return $svg.'<path d="M110 139Q124 130 138 138" stroke="#5E9A3A" stroke-width="2.4" fill="none" stroke-linecap="round"/>';
    }

    /**
     * Fromage rond entamé, en volume : meule (croûte fleurie marbrée, couleur secondaire ; talon et liseré en accent),
     * une part découpée à droite qui montre la pâte (couleur principale) et ses trous, ombre portée et brin de
     * ciboulette.
     */
    private function fromageRond(string $c1, string $c2, string $c3): string
    {
        [$cx, $cy, $rx, $ry, $h] = [96, 86, 42, 36, 13];
        [$a1, $a2] = [deg2rad(10), deg2rad(62)];
        $p = static fn (float $a, float $dy = 0, float $dx = 0): string => self::n($cx + $dx + cos($a) * $rx).' '.self::n($cy + $dy + sin($a) * $ry);
        $bord = self::nuancer($c3, -0.1);
        $talon = self::melanger($c2, $c3, 0.45);

        $svg = '<ellipse cx="'.($cx + 4).'" cy="'.($cy + $h + 4).'" rx="'.($rx + 1).'" ry="'.$ry.'" fill="#000" opacity=".07"/>'
            // Talon visible devant, de part et d'autre de l'entame.
            .'<path d="M'.$p($a2).'A'.$rx.' '.$ry.' 0 0 1 '.$p(\M_PI).'V'.($cy + $h).'A'.$rx.' '.$ry.' 0 0 0 '.$p($a2, $h).'Z" fill="'.$talon.'" stroke="'.$bord.'" stroke-width="1.2" stroke-linejoin="round"/>'
            .'<path d="M'.$p(0).'A'.$rx.' '.$ry.' 0 0 1 '.$p($a1).'V'.self::n($cy + $h + sin($a1) * $ry).'A'.$rx.' '.$ry.' 0 0 0 '.$p(0, $h).'Z" fill="'.$talon.'" stroke="'.$bord.'" stroke-width="1.2" stroke-linejoin="round"/>'
            // Coupe de la meule face à l'entame : la pâte.
            .'<path d="M'.$cx.' '.$cy.'L'.$p($a2).'V'.self::n($cy + $h + sin($a2) * $ry).'L'.$cx.' '.($cy + $h).'Z" fill="'.self::melanger($c1, $c3, 0.2).'" stroke="'.$bord.'" stroke-width="1" stroke-linejoin="round"/>';

        // Grain du talon.
        $svg .= $this->repeter(16, function () use ($cx, $cy, $rx, $ry, $h, $a2, $bord): string {
            $a = $a2 + 0.15 + $this->hasard() * (\M_PI - $a2 - 0.3);
            $x = $cx + cos($a) * $rx;
            $y = $cy + sin($a) * $ry + 3 + $this->hasard() * ($h - 6);

            return '<path d="M'.self::n($x).' '.self::n($y).'v'.self::n(2 + $this->hasard() * 3).'" stroke="'.$bord.'" stroke-width="1" stroke-linecap="round" opacity=".3"/>';
        });

        // Dessus : croûte fleurie marbrée, sans la part.
        $svg .= '<path d="M'.$cx.' '.$cy.'L'.$p($a2).'A'.$rx.' '.$ry.' 0 1 1 '.$p($a1).'Z" fill="'.$c2.'" stroke="'.$c3.'" stroke-width="1.6" stroke-linejoin="round"/>';
        $svg .= $this->repeter(26, function (int $i) use ($cx, $cy, $rx, $ry, $a1, $a2, $c2, $c3): string {
            do {
                $a = $this->hasard() * 6.283;
            } while ($a > $a1 - 0.15 && $a < $a2 + 0.15);
            $d = 0.15 + sqrt($this->hasard()) * 0.7;
            $x = $cx + cos($a) * $rx * $d;
            $y = $cy + sin($a) * $ry * $d;
            $clair = 0 !== $i % 3;

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(3 + $this->hasard() * 5).'" ry="'.self::n(1.5 + $this->hasard() * 2).'" fill="'.($clair ? '#FFF' : self::melanger($c2, $c3, 0.3)).'" opacity="'.($clair ? '.5' : '.35').'" transform="rotate('.self::n(-20 + $this->hasard() * 40).' '.self::n($x).' '.self::n($y).')"/>';
        });
        $svg .= $this->repeter(12, function () use ($cx, $cy, $rx, $ry, $a1, $a2, $c3): string {
            do {
                $a = $this->hasard() * 6.283;
            } while ($a > $a1 - 0.2 && $a < $a2 + 0.2);
            $d = 0.15 + $this->hasard() * 0.65;

            return '<circle cx="'.self::n($cx + cos($a) * $rx * $d).'" cy="'.self::n($cy + sin($a) * $ry * $d).'" r="'.self::n(0.6 + $this->hasard() * 0.7).'" fill="'.$c3.'" opacity=".7"/>';
        });

        // La part, un peu sortie de la meule : dessus en pâte, croûte en arc, talon dessous.
        [$dx, $dy] = [4, 5];
        $svg .= '<path d="M'.$p($a1, $dy, $dx).'A'.$rx.' '.$ry.' 0 0 1 '.$p($a2, $dy, $dx).'V'.self::n($cy + $dy + $h + sin($a2) * $ry).'A'.$rx.' '.$ry.' 0 0 0 '.$p($a1, $dy + $h, $dx).'Z" fill="'.$talon.'" stroke="'.$bord.'" stroke-width="1.2" stroke-linejoin="round"/>'
            .'<path d="M'.($cx + $dx).' '.($cy + $dy).'L'.$p($a1, $dy, $dx).'A'.$rx.' '.$ry.' 0 0 1 '.$p($a2, $dy, $dx).'Z" fill="'.$c1.'" stroke="'.$c3.'" stroke-width="1.4" stroke-linejoin="round"/>'
            .'<path d="M'.$p($a1 + 0.02, $dy - 0.4, $dx - 1.6).'A'.($rx - 2).' '.($ry - 2).' 0 0 1 '.$p($a2 - 0.02, $dy - 1.2, $dx - 0.6).'" stroke="'.$c2.'" stroke-width="2.4" fill="none"/>';
        foreach ([[0.55, 0.3], [0.7, 0.55], [0.45, 0.62], [0.8, 0.25], [0.62, 0.8], [0.35, 0.45]] as [$d, $t]) {
            $a = $a1 + ($a2 - $a1) * $t;
            $svg .= '<ellipse cx="'.self::n($cx + $dx + cos($a) * $rx * $d).'" cy="'.self::n($cy + $dy + sin($a) * $ry * $d).'" rx="1.2" ry="1" fill="'.self::melanger($c1, $c3, 0.35).'"/>';
        }

        return $svg.'<path d="M112 141Q122 134 132 140" stroke="#5E9A3A" stroke-width="2.4" fill="none" stroke-linecap="round"/>';
    }

    /**
     * Part de gâteau carrée en volume, façon brownie : dessus craquelé et nuancé (couleur principale), flancs alvéolés
     * plus sombres (secondaire), éclats clairs parsemés au centre (accent), ombre portée. Le dessus est un
     * parallélogramme : un point (u, v) de [0, 1]² y est placé par $sur().
     */
    private function gateau(string $c1, string $c2, string $c3): string
    {
        [$ox, $oy, $ux, $uy, $vx, $vy, $prof] = [55, 63, 68, -12.5, 15, 60, 14];
        $sur = static fn (float $u, float $v, float $dy = 0): string => self::n($ox + $u * $ux + $v * $vx).' '.self::n($oy + $u * $uy + $v * $vy + $dy);
        $faces = static fn (string $points, string $couleur, string $bord): string => '<path d="M'.$points.'Z" fill="'.$couleur.'" stroke="'.$bord.'" stroke-width="3" stroke-linejoin="round"/>';
        $sombre = self::nuancer($c2, -0.12);
        $fissure = self::nuancer($c1, -0.3);

        // Ombre, flanc gauche, flanc avant, dessus.
        $svg = '<path d="M'.$sur(0, 0, 6).'L'.$sur(0, 1, $prof + 4).' '.$sur(1, 1, $prof + 4).' '.$sur(1, 0, 6).'Z" fill="#000" opacity=".08" transform="translate(5 2)"/>'
            .$faces($sur(0, 0).'L'.$sur(0, 1).' '.$sur(0, 1, $prof).' '.$sur(0, 0, $prof), $sombre, $sombre)
            .$faces($sur(0, 1).'L'.$sur(1, 1).' '.$sur(1, 1, $prof).' '.$sur(0, 1, $prof), $c2, $c2);

        // Alvéoles des flancs.
        $svg .= $this->repeter(26, function (int $i) use ($sur, $prof, $c2): string {
            $gauche = $i < 7;
            [$x, $y] = explode(' ', $gauche ? $sur(0, 0.06 + $this->hasard() * 0.9, 2.5 + $this->hasard() * ($prof - 4)) : $sur(0.04 + $this->hasard() * 0.92, 1, 2.5 + $this->hasard() * ($prof - 4)));

            return '<ellipse cx="'.$x.'" cy="'.$y.'" rx="'.self::n(0.7 + $this->hasard() * 0.9).'" ry="'.self::n(0.6 + $this->hasard() * 0.7).'" fill="'.self::nuancer($c2, -0.4).'" opacity=".6"/>';
        });

        $svg .= $faces($sur(0, 0).'L'.$sur(1, 0).' '.$sur(1, 1).' '.$sur(0, 1), $c1, self::nuancer($c1, -0.08));

        // Nuances du dessus.
        $svg .= $this->repeter(12, function (int $i) use ($sur, $c1): string {
            [$x, $y] = explode(' ', $sur(0.1 + $this->hasard() * 0.8, 0.1 + $this->hasard() * 0.8));

            return '<ellipse cx="'.$x.'" cy="'.$y.'" rx="'.self::n(5 + $this->hasard() * 6).'" ry="'.self::n(3 + $this->hasard() * 3).'" fill="'.self::nuancer($c1, 0 === $i % 3 ? -0.12 : 0.12).'" opacity=".45" transform="rotate(-10 '.$x.' '.$y.')"/>';
        });

        // Craquelures : lignes brisées entre deux bords ou jusqu'à une autre fissure.
        foreach ([[[0.02, 0.3], [0.62, 0.2]], [[0.05, 0.58], [0.98, 0.48]], [[0.4, 0.02], [0.48, 0.98]], [[0.62, 0.2], [0.98, 0.14]], [[0.2, 0.3], [0.3, 0.58]], [[0.72, 0.48], [0.8, 0.98]]] as [[$u1, $v1], [$u2, $v2]]) {
            $chemin = 'M'.$sur($u1, $v1);
            for ($k = 1; $k <= 6; ++$k) {
                $t = $k / 6;
                $bruit = $k < 6 ? ($this->hasard() - 0.5) * 0.09 : 0;
                $chemin .= 'L'.$sur($u1 + ($u2 - $u1) * $t + $bruit, $v1 + ($v2 - $v1) * $t - $bruit);
            }
            $svg .= '<path d="'.$chemin.'" stroke="'.$fissure.'" stroke-width="1.1" fill="none" stroke-linejoin="round" stroke-linecap="round" opacity=".85"/>';
        }

        // Éclats clairs.
        return $svg.$this->repeter(15, function () use ($sur, $c3): string {
            [$x, $y] = explode(' ', $sur(0.28 + $this->hasard() * 0.5, 0.18 + $this->hasard() * 0.62));
            $c = self::n(1.4 + $this->hasard() * 1.1);

            return '<rect x="'.self::n((float) $x - (float) $c).'" y="'.self::n((float) $y - (float) $c).'" width="'.self::n(2 * (float) $c).'" height="'.self::n(2 * (float) $c).'" rx=".6" fill="'.$c3.'" transform="rotate('.self::n($this->hasard() * 90).' '.$x.' '.$y.')"/>';
        });
    }

    /**
     * Assiette de féculents en trois secteurs : mélange de graines (accent, avec ses nuances claires, des graines de
     * courge et quelques grains pâles) en haut, riz (couleur secondaire) en bas à gauche, semoule (principale) en bas à
     * droite. Les grains sont tirés à l'intérieur de leur secteur, sans clipPath (identifiants partagés entre SVG).
     */
    private function graines(string $c1, string $c2, string $c3): string
    {
        [$cx, $cy, $r] = [97, 98, 54];
        $secteurs = ['graines' => [204, 334], 'riz' => [90, 204], 'semoule' => [334, 450]];
        $beige = self::melanger(self::melanger($c3, $c1, 0.65), '#FFFFFF', 0.35);
        $fonds = ['graines' => self::nuancer($beige, -0.06), 'riz' => self::melanger($c2, $c1, 0.12), 'semoule' => $c1];

        $svg = '';
        foreach ($secteurs as $nom => [$de, $a]) {
            $p1 = self::n($cx + cos(deg2rad($de)) * $r).' '.self::n($cy + sin(deg2rad($de)) * $r);
            $p2 = self::n($cx + cos(deg2rad($a)) * $r).' '.self::n($cy + sin(deg2rad($a)) * $r);
            $svg .= '<path d="M'.$cx.' '.$cy.'L'.$p1.'A'.$r.' '.$r.' 0 0 1 '.$p2.'Z" fill="'.$fonds[$nom].'"/>';
        }

        // Point au hasard dans un secteur, à au moins $marge de ses bords.
        $point = function (int $de, int $a, float $marge) use ($cx, $cy, $r): array {
            do {
                $angle = deg2rad($de + $this->hasard() * ($a - $de));
                $d = sqrt($this->hasard()) * ($r - $marge);
                $ecart = $d * sin(min($angle - deg2rad($de), deg2rad($a) - $angle));
            } while ($ecart < $marge);

            return [$cx + cos($angle) * $d, $cy + sin($angle) * $d];
        };

        // Semoule : grains fins, clairs et soutenus.
        $svg .= $this->repeter(170, function (int $i) use ($point, $c1): string {
            [$x, $y] = $point(334, 450, 1.4);

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(1 + $this->hasard() * 0.4).'" fill="'.self::nuancer($c1, 0 === $i % 3 ? -0.12 : 0.15).'"/>';
        });

        // Riz : grains allongés, orientés au hasard.
        $bordRiz = self::nuancer($c2, -0.15);
        $svg .= $this->repeter(88, function () use ($point, $c2, $bordRiz): string {
            [$x, $y] = $point(90, 204, 3);

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="4.2" ry="1.7" fill="'.$c2.'" stroke="'.$bordRiz.'" stroke-width=".45" transform="rotate('.self::n(-60 + $this->hasard() * 120).' '.self::n($x).' '.self::n($y).')"/>';
        });

        // Graines : billes beiges, brunes et sombres, puis graines de courge et grains pâles.
        $teintes = [$beige, $beige, $c3, self::nuancer($c3, -0.3)];
        $svg .= $this->repeter(160, function (int $i) use ($point, $teintes): string {
            [$x, $y] = $point(204, 334, 2);
            $teinte = $teintes[$i % 4];

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(1.8 + $this->hasard() * 0.5).'" fill="'.$teinte.'"/>';
        });
        $svg .= $this->repeter(9, function (int $i) use ($point, $c2): string {
            [$x, $y] = $point(204, 334, 5);
            $courge = $i < 4;

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.($courge ? '3.6' : '3.4').'" ry="'.($courge ? '1.9' : '1.4').'" fill="'.($courge ? '#6F8A3C' : $c2).'" stroke="'.($courge ? '#4E6A2A' : self::nuancer($c2, -0.15)).'" stroke-width=".5" transform="rotate('.self::n(-50 + $this->hasard() * 100).' '.self::n($x).' '.self::n($y).')"/>';
        });

        return $svg;
    }

    /**
     * Part de gratin en volume : dessus fondant (couleur principale) aux taches gratinées (secondaire), deux flancs
     * étagés où alternent couches claires de pomme de terre (accent) et sauce, bords coulants. Le dessus est un
     * quadrilatère ; un point (u, v) de [0, 1]² y est placé par interpolation bilinéaire.
     */
    private function gratin(string $c1, string $c2, string $c3): string
    {
        [$g, $f, $d, $b] = [[48, 86], [111, 103], [151, 80], [102, 57]];
        $prof = 26;
        $sur = static fn (float $u, float $v): array => [
            $g[0] + $u * ($f[0] - $g[0]) + $v * ($b[0] - $g[0]) + $u * $v * ($d[0] - $f[0] - $b[0] + $g[0]),
            $g[1] + $u * ($f[1] - $g[1]) + $v * ($b[1] - $g[1]) + $u * $v * ($d[1] - $f[1] - $b[1] + $g[1]),
        ];
        $pt = static fn (array $p, float $dy = 0): string => self::n($p[0]).' '.self::n($p[1] + $dy);
        $sauce = self::melanger($c1, $c2, 0.2);

        // Flancs : fond de sauce, puis couches ondulées de pomme de terre.
        $svg = '<ellipse cx="104" cy="118" rx="44" ry="16" fill="#000" opacity=".05"/>';
        foreach ([[$g, $f], [$f, $d]] as [$a, $z]) {
            $svg .= '<path d="M'.$pt($a).'L'.$pt($z).' '.$pt($z, $prof).' '.$pt($a, $prof).'Z" fill="'.$sauce.'" stroke="'.$sauce.'" stroke-width="3" stroke-linejoin="round"/>';
            foreach ([3, 11.5, 19] as $k => $haut) {
                $phase = $this->hasard() * 6.283;
                $ligne = static function (float $dy) use ($a, $z, $phase, $pt): array {
                    $points = [];
                    for ($i = 0; $i <= 8; ++$i) {
                        $t = $i / 8;
                        $points[] = $pt([$a[0] + ($z[0] - $a[0]) * $t, $a[1] + ($z[1] - $a[1]) * $t], $dy + sin($t * 7.5 + $phase) * 2.2);
                    }

                    return $points;
                };
                $epaisseur = 5.2 + ($k % 2) * 0.8;
                $svg .= '<path d="M'.implode('L', $ligne($haut)).'L'.implode('L', array_reverse($ligne($haut + $epaisseur))).'Z" fill="'.$c3.'" opacity=".9"/>';
            }
        }

        // Dessus, aux bords qui débordent un peu sur les flancs.
        $contour = [];
        foreach ([[0, 0], [1, 0], [1, 1], [0, 1]] as $i => [$u0, $v0]) {
            [$u1, $v1] = [[1, 0], [1, 1], [0, 1], [0, 0]][$i];
            for ($k = 0; $k < 5; ++$k) {
                $t = $k / 5;
                $p = $sur($u0 + ($u1 - $u0) * $t, $v0 + ($v1 - $v0) * $t);
                $contour[] = $pt($p, $i < 2 && $k > 0 ? 1.2 * $this->hasard() : 0);
            }
        }
        $svg .= '<path d="M'.implode('L', $contour).'Z" fill="'.self::nuancer($c1, 0.1).'" stroke="'.self::nuancer($c1, 0.1).'" stroke-width="4" stroke-linejoin="round"/>';
        foreach ([0.2, 0.5, 0.8] as $t) {
            $p = $sur($t, 0);
            $svg .= '<ellipse cx="'.self::n($p[0]).'" cy="'.self::n($p[1] + 2.5).'" rx="3.2" ry="2.4" fill="'.$c1.'"/>';
        }

        // Taches gratinées et reflets crémeux.
        $svg .= $this->repeter(6, function () use ($sur, $c3): string {
            [$x, $y] = $sur(0.15 + $this->hasard() * 0.7, 0.15 + $this->hasard() * 0.7);

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(6 + $this->hasard() * 5).'" ry="'.self::n(2.5 + $this->hasard() * 2).'" fill="'.$c3.'" opacity=".45" transform="rotate(-20 '.self::n($x).' '.self::n($y).')"/>';
        });

        return $svg.$this->repeter(12, function () use ($sur, $c2): string {
            [$x, $y] = $sur(0.1 + $this->hasard() * 0.8, 0.1 + $this->hasard() * 0.8);
            $rx = 3 + $this->hasard() * 3.6;
            $ry = self::n($rx * 0.6);
            $tache = '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n($rx).'" ry="'.$ry.'" fill="'.$c2.'" opacity=".9" transform="rotate(-20 '.self::n($x).' '.self::n($y).')"/>';

            return $tache.($rx > 3.6 ? '<ellipse cx="'.self::n($x + $rx * 0.7).'" cy="'.self::n($y + 0.6).'" rx="'.self::n($rx * 0.6).'" ry="'.$ry.'" fill="'.$c2.'" opacity=".9" transform="rotate(-20 '.self::n($x).' '.self::n($y).')"/>' : '');
        });
    }

    /**
     * Tas de haricots (ou autres légumes longs) presque parallèles, en biais : une couche foncée (principale) puis une
     * couche claire par-dessus (secondaire), chaque gousse légèrement courbée avec son ombre, et des points d'accent
     * (dés de carotte, piment…) parsemés.
     */
    private function legumesLongs(string $c1, string $c2, string $c3): string
    {
        $svg = '';
        foreach ([[$c1, 30, 44], [$c2, 12, 38]] as $couche => [$couleur, $nombre, $rayon]) {
            $ombre = self::nuancer($c1, -0.3);
            $svg .= $this->repeter($nombre, function () use ($couleur, $ombre, $rayon, $couche): string {
                [$x, $y] = $this->dansCercle($rayon);
                $a = deg2rad(18 + $this->hasard() * 20 + ($this->hasard() > 0.85 ? 14 : 0));
                $l = (38 + $this->hasard() * 18) / 2;
                // Les deux bouts restent dans un disque de rayon 50 : le tas garde un contour rond.
                [$ux, $uy, $px, $py] = [cos($a), sin($a), $x - 100, $y - 100];
                $projection = $px * $ux + $py * $uy;
                $marge = sqrt(max(0, $projection ** 2 - $px ** 2 - $py ** 2 + 2500));
                $l = max(7, min($l, $marge - $projection, $marge + $projection));
                [$dx, $dy] = [$ux * $l, $uy * $l];
                $courbe = ($this->hasard() - 0.5) * 8;
                $d = 'M'.self::n($x - $dx).' '.self::n($y - $dy).'Q'.self::n($x - $dy * $courbe / $l).' '.self::n($y + $dx * $courbe / $l).' '.self::n($x + $dx).' '.self::n($y + $dy);

                return '<path d="'.$d.'" stroke="'.$ombre.'" stroke-width="9" opacity=".18" transform="translate(1.4 2.4)"/>'
                    .'<path d="'.$d.'" stroke="'.$couleur.'" stroke-width="'.(0 === $couche ? '8.6' : '8').'"/>';
            });
        }

        $svg = '<g fill="none" stroke-linecap="round">'.$svg.'</g>';

        return $svg.$this->repeter(12, function () use ($c3): string {
            [$x, $y] = $this->dansCercle(42);

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="3" fill="'.$c3.'"/>';
        });
    }

    /**
     * Tas rond de petits légumes ronds (petits pois…) : fond sombre (accent) qui comble les creux, une couche de grains
     * dessous, puis une couche serrée sur une grille hexagonale bousculée (principale et secondaire), chaque grain avec
     * son ombre et son reflet.
     */
    private function legumesRonds(string $c1, string $c2, string $c3): string
    {
        $grain = static fn (float $x, float $y, float $r, string $couleur): string => '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r).'" fill="'.$couleur.'" stroke="'.self::nuancer($couleur, -0.18).'" stroke-width=".6"/>'
            .'<circle cx="'.self::n($x - $r * 0.32).'" cy="'.self::n($y - $r * 0.34).'" r="'.self::n($r * 0.28).'" fill="#FFF" opacity=".45"/>';

        $svg = '<circle cx="100" cy="100" r="44" fill="'.$c3.'"/>';
        $svg .= $this->repeter(30, function () use ($grain, $c1, $c3): string {
            [$x, $y] = $this->dansCercle(44);

            return $grain($x, $y, 6.2, self::melanger($c1, $c3, 0.5));
        });

        // Couche du dessus : grille hexagonale bousculée.
        for ($ligne = -5; $ligne <= 5; ++$ligne) {
            for ($colonne = -5; $colonne <= 5; ++$colonne) {
                $x = 100 + $colonne * 12.4 + (0 === $ligne % 2 ? 0 : 6.2) + ($this->hasard() - 0.5) * 4;
                $y = 100 + $ligne * 10.8 + ($this->hasard() - 0.5) * 4;
                if (($x - 100) ** 2 + ($y - 100) ** 2 > 49 ** 2) {
                    continue;
                }
                $svg .= $grain($x, $y, 6.3 + $this->hasard() * 0.6, $this->hasard() > 0.45 ? $c2 : $c1);
            }
        }

        return $svg;
    }

    /**
     * Jardinière de légumes : rondelles de carotte (couleur principale), bouquets de brocoli (secondaire), bouquets de
     * chou-fleur (accent), rondelles et demi-rondelles de courgette, haricots verts et petits pois. La composition est
     * fixe, chaque pièce légèrement décalée d'un plat à l'autre.
     */
    private function legumesVaries(string $c1, string $c2, string $c3): string
    {
        $vertClair = self::melanger($c2, '#A8CF3C', 0.55);
        $haricot = self::melanger($c2, '#7CB342', 0.4);
        $chair = self::melanger($c3, '#F5E07A', 0.45);
        $bouge = fn (): float => ($this->hasard() - 0.5) * 3;

        $carotte = static function (float $x, float $y, float $r) use ($c1, $bouge): string {
            [$x, $y] = [$x + $bouge(), $y + $bouge()];

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n($r).'" ry="'.self::n($r * 0.9).'" fill="'.self::nuancer($c1, -0.08).'"/>'
                .'<ellipse cx="'.self::n($x).'" cy="'.self::n($y - 0.6).'" rx="'.self::n($r * 0.8).'" ry="'.self::n($r * 0.7).'" fill="'.$c1.'"/>'
                .'<ellipse cx="'.self::n($x).'" cy="'.self::n($y - 0.6).'" rx="'.self::n($r * 0.38).'" ry="'.self::n($r * 0.32).'" fill="'.self::nuancer($c1, 0.12).'"/>';
        };
        $courgette = static function (float $x, float $y, float $r, ?float $angle) use ($c2, $chair, $bouge): string {
            [$x, $y] = [$x + $bouge(), $y + $bouge()];
            if (null === $angle) {
                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r).'" fill="'.$c2.'"/><circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r * 0.8).'" fill="'.$chair.'"/>';
            }
            $p = self::n($r);
            $i = self::n($r * 0.8);

            return '<g transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n($angle).')"><path d="M-'.$p.' 0A'.$p.' '.$p.' 0 0 0 '.$p.' 0Z" fill="'.$c2.'"/><path d="M-'.$i.' 0A'.$i.' '.$i.' 0 0 0 '.$i.' 0Z" fill="'.$chair.'"/>'
                .'<path d="M0 2v3M-3 2l-1.6 2.4M3 2l1.6 2.4" stroke="'.self::nuancer($chair, -0.12).'" stroke-width=".7" stroke-linecap="round"/></g>';
        };
        $haricotVert = static function (float $x1, float $y1, float $x2, float $y2) use ($haricot, $bouge): string {
            $d = 'M'.self::n($x1 + $bouge()).' '.self::n($y1).'L'.self::n($x2).' '.self::n($y2 + $bouge());

            return '<path d="'.$d.'" stroke="'.self::nuancer($haricot, -0.12).'" stroke-width="7.4" stroke-linecap="round"/><path d="'.$d.'" stroke="'.$haricot.'" stroke-width="5.6" stroke-linecap="round"/>';
        };
        // Bouquet (brocoli ou chou-fleur) : tige claire, puis une grappe de boules avec leurs reflets.
        $bouquet = static function (float $x, float $y, float $s, string $tete, string $tige) use ($bouge): string {
            [$x, $y] = [$x + $bouge(), $y + $bouge()];
            $svg = '<path d="M'.self::n($x - $s * 0.2).' '.self::n($y).'L'.self::n($x - $s * 0.28).' '.self::n($y + $s * 0.85).'Q'.self::n($x).' '.self::n($y + $s).' '.self::n($x + $s * 0.28).' '.self::n($y + $s * 0.85).'L'.self::n($x + $s * 0.2).' '.self::n($y).'Z" fill="'.$tige.'"/>'
                .'<path d="M'.self::n($x - $s * 0.1).' '.self::n($y + $s * 0.35).'L'.self::n($x - $s * 0.4).' '.self::n($y + $s * 0.05).'M'.self::n($x + $s * 0.1).' '.self::n($y + $s * 0.35).'L'.self::n($x + $s * 0.4).' '.self::n($y + $s * 0.05).'" stroke="'.$tige.'" stroke-width="'.self::n($s * 0.14).'" stroke-linecap="round"/>';
            foreach ([[-0.55, -0.05, 0.4], [-0.22, -0.45, 0.44], [0.25, -0.42, 0.42], [0.56, -0.02, 0.38], [0.02, -0.08, 0.42], [-0.32, 0.2, 0.28], [0.34, 0.2, 0.28]] as [$dx, $dy, $r]) {
                $cx = self::n($x + $dx * $s);
                $cy = self::n($y + $dy * $s);
                $svg .= '<circle cx="'.$cx.'" cy="'.$cy.'" r="'.self::n($r * $s).'" fill="'.$tete.'" stroke="'.self::nuancer($tete, -0.15).'" stroke-width=".6"/>';
            }
            foreach ([[-0.35, -0.15], [0.12, -0.5], [0.45, -0.1], [-0.05, -0.12]] as [$dx, $dy]) {
                $svg .= '<path d="M'.self::n($x + $dx * $s - 1.8).' '.self::n($y + $dy * $s).'q1.8-1.8 3.6 0" stroke="'.self::nuancer($tete, 0.2).'" stroke-width="1" fill="none" stroke-linecap="round"/>';
            }

            return $svg;
        };
        $pois = static function (float $x, float $y) use ($vertClair, $bouge): string {
            [$x, $y] = [$x + $bouge() / 2, $y + $bouge() / 2];

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="5.2" fill="'.$vertClair.'" stroke="'.self::nuancer($vertClair, -0.2).'" stroke-width=".6"/><circle cx="'.self::n($x - 1.6).'" cy="'.self::n($y - 1.7).'" r="1.4" fill="#FFF" opacity=".4"/>';
        };

        $brocoli = self::nuancer($c2, -0.05);
        $tigeBrocoli = self::melanger($c2, '#A8CF3C', 0.7);
        $tigeChou = self::melanger($c3, '#FFFFFF', 0.4);

        return '<g transform="translate(97 95) scale(1.14) translate(-97 -95)"><g fill="none">'.$haricotVert(105, 57, 136, 53).$haricotVert(92, 76, 118, 89).'</g>'
            .$carotte(97, 51, 13.5).$courgette(139, 70, 11, null)
            .$bouquet(74, 62, 25, $brocoli, $tigeBrocoli)
            .$courgette(84, 90, 14, -35).$carotte(61, 87, 13.5).$carotte(148, 90, 10.5)
            .$bouquet(124, 74, 21, $c3, $tigeChou)
            .$carotte(103, 105, 14).'<g fill="none">'.$haricotVert(41, 105, 63, 98).'</g>'.$carotte(53, 117, 9)
            .$bouquet(69, 112, 20, $c3, $tigeChou).$bouquet(132, 102, 22, $brocoli, $tigeBrocoli)
            .$courgette(100, 138, 13, 160).'<g fill="none">'.$haricotVert(79, 139, 112, 119).'</g>'.$carotte(119, 132, 14.5)
            .$pois(114, 48).$pois(49, 77).$pois(44, 93).$pois(100, 67).$pois(105, 88).$pois(85, 107).$pois(90, 119).$pois(153, 101).$pois(141, 127).$pois(70, 138).'</g>';
    }

    /**
     * Trois demi-œufs durs en triangle : blanc (couleur principale) en forme d'œuf avec son liseré et son ombre, jaune
     * (secondaire) ombré en bas à droite et brillant en haut à gauche, ciboulette ciselée (accent) autour.
     */
    private function oeufs(string $c1, string $c2, string $c3): string
    {
        $lisere = self::melanger($c1, '#E3CE96', 0.5);
        $demiOeuf = function (float $x, float $y, float $rx, float $ry, float $angle, float $jx, float $jy, float $r) use ($c1, $c2, $lisere): string {
            // Œuf un peu plus étroit vers le haut (avant rotation).
            $forme = 'M0 '.self::n(-$ry).'C'.self::n($rx * 0.6).' '.self::n(-$ry).' '.self::n($rx).' '.self::n(-$ry * 0.25).' '.self::n($rx).' '.self::n($ry * 0.2)
                .'C'.self::n($rx).' '.self::n($ry * 0.75).' '.self::n($rx * 0.55).' '.self::n($ry).' 0 '.self::n($ry)
                .'C'.self::n(-$rx * 0.55).' '.self::n($ry).' '.self::n(-$rx).' '.self::n($ry * 0.75).' '.self::n(-$rx).' '.self::n($ry * 0.2)
                .'C'.self::n(-$rx).' '.self::n(-$ry * 0.25).' '.self::n(-$rx * 0.6).' '.self::n(-$ry).' 0 '.self::n(-$ry).'Z';
            $angle = self::n($angle + ($this->hasard() - 0.5) * 6);
            $p = self::n($r);

            // Le jaune est dessiné hors de la rotation ($jx, $jy : décalage dans le repère de l'assiette), pour que son
            // ombre et son reflet soient du même côté sur les trois œufs.
            return '<path d="'.$forme.'" fill="#000" opacity=".08" transform="translate('.self::n($x + 3).' '.self::n($y + 4).') rotate('.$angle.')"/>'
                .'<path d="'.$forme.'" fill="'.$c1.'" stroke="'.$lisere.'" stroke-width="1.8" transform="translate('.self::n($x).' '.self::n($y).') rotate('.$angle.')"/>'
                .'<g transform="translate('.self::n($x + $jx).' '.self::n($y + $jy).')">'
                .'<circle r="'.$p.'" fill="'.self::nuancer($c2, -0.1).'"/>'
                .'<circle cx="'.self::n(-$r * 0.1).'" cy="'.self::n(-$r * 0.12).'" r="'.self::n($r * 0.86).'" fill="'.$c2.'"/>'
                .'<path d="M'.self::n(-$r * 0.62).' '.self::n(-$r * 0.05).'A'.self::n($r * 0.62).' '.self::n($r * 0.62).' 0 0 1 '.self::n(-$r * 0.05).' '.self::n(-$r * 0.62).'" stroke="#FFF" stroke-width="'.self::n($r * 0.14).'" fill="none" stroke-linecap="round" opacity=".45"/>'
                .'</g>';
        };

        $svg = '<g transform="translate(97 95) scale(1.1) translate(-97 -95)">'
            .$demiOeuf(96.5, 67, 25.5, 29.5, -4, 2, 3, 16.5)
            .$demiOeuf(69, 112, 24, 28, -84, 2, -2, 16.5)
            .$demiOeuf(127, 113, 24.5, 28.5, 96, 2, 0, 16.2);

        // Ciboulette ciselée, chaque brin avec son ombre.
        foreach ([[89, 51, -35], [63, 75, -35], [79, 75, 60], [68, 83, 80], [59, 85, 25], [131, 77, -35], [139, 88, -55], [120, 96, -15], [106, 104, -55], [110, 108, -45], [50, 108, -40], [100, 133, 40], [91, 138, -25]] as [$x, $y, $a]) {
            $x += ($this->hasard() - 0.5) * 2;
            $a = self::n($a + ($this->hasard() - 0.5) * 20);
            $svg .= '<rect x="-3.2" y="-1.3" width="6.4" height="2.6" rx="1.2" fill="'.self::nuancer($c3, -0.3).'" opacity=".35" transform="translate('.self::n($x + 0.6).' '.self::n($y + 0.8).') rotate('.$a.')"/>'
                .'<rect x="-3.2" y="-1.3" width="6.4" height="2.6" rx="1.2" fill="'.$c3.'" transform="translate('.self::n($x).' '.$y.') rotate('.$a.')"/>';
        }

        return $svg.'</g>';
    }

    /**
     * Omelette roulée en demi-lune : dessous visible en bas (couleur principale assombrie), dessus jaune (principale) au
     * bord ondulé, marbré de taches dorées (secondaire), ciboulette ciselée et brin de persil (accent).
     */
    private function omelette(string $c1, string $c2, string $c3): string
    {
        $bord = self::melanger($c1, $c2, 0.6);
        $svg = '<path d="M34 104Q36 118 54 126Q74 136 96 136Q122 135 142 122Q160 108 162 84Q163 66 155 52Z" fill="#000" opacity=".07" transform="translate(3 4)"/>'
            .'<path d="M32 101Q30 114 50 123Q72 133 94 133Q120 132 140 120Q158 106 161 84Q162 66 154 52Z" fill="'.self::melanger($c1, $c2, 0.25).'" stroke="'.$bord.'" stroke-width="1.4" stroke-linejoin="round"/>'
            .'<path d="M40 112Q66 126 96 127Q124 126 144 110" stroke="'.$c2.'" stroke-width="1.4" fill="none" opacity=".6"/>'
            .'<path d="M32 101C36 86 70 72 108 61C130 55 146 48 152 49C160 50 160 62 158 74C156 92 146 104 128 110Q120 113 112 112Q100 116 88 114Q74 117 60 113Q44 112 36 108Q31 105 32 101Z" fill="'.$c1.'" stroke="'.$bord.'" stroke-width="1.4" stroke-linejoin="round"/>';

        // Point au hasard sur le dessus : entre ses bords haut et bas, interpolés par morceaux.
        $dessus = function (): array {
            $x = 44 + $this->hasard() * 106;
            $haut = $x < 108 ? 101 - ($x - 32) * 0.53 : 61 - ($x - 108) * 0.29;
            $bas = $x < 90 ? 108 + ($x - 40) * 0.12 : ($x < 128 ? 114 - ($x - 90) * 0.1 : 110 - ($x - 128) * 0.7);

            return [$x, $haut + 5 + $this->hasard() * max(0, $bas - $haut - 10)];
        };

        // Marbrure dorée et reflets clairs.
        $svg .= $this->repeter(30, function (int $i) use ($dessus, $c2): string {
            [$x, $y] = $dessus();
            $clair = 0 === $i % 4;

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(3 + $this->hasard() * 5).'" ry="'.self::n(2 + $this->hasard() * 2.4).'" fill="'.($clair ? '#FFF' : $c2).'" opacity="'.($clair ? '.35' : '.6').'" transform="rotate(-20 '.self::n($x).' '.self::n($y).')"/>';
        });

        // Ciboulette.
        $svg .= $this->repeter(16, function () use ($dessus, $c3): string {
            [$x, $y] = $dessus();

            return '<rect x="-3.2" y="-1.3" width="6.4" height="2.6" rx="1.2" fill="'.$c3.'" transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n($this->hasard() * 180).')"/>';
        });

        return $svg.$this->persil(134, 121, 40, 1.1, $c3);
    }

    /**
     * Petit pot (yaourt, compote…) vu de dessus avec sa cuillère : pot en volume (couleur secondaire), contenu lisse aux
     * volutes claires (principale), trait de coulis (accent, absent quand l'accent est la couleur du contenu).
     */
    private function petitPot(string $c1, string $c2, string $c3): string
    {
        $bordPot = self::nuancer($c2, -0.12);
        $svg = '<circle cx="102" cy="99" r="43.5" fill="#000" opacity=".08"/>'
            .'<circle cx="98" cy="95" r="43.5" fill="'.$bordPot.'"/>'
            .'<circle cx="97.6" cy="92" r="43.5" fill="'.$c2.'"/>'
            .'<circle cx="96.8" cy="90" r="37.5" fill="'.$bordPot.'"/>'
            .'<circle cx="96.5" cy="90.6" r="36.2" fill="'.$c1.'"/>'
            .'<g fill="none" stroke-linecap="round">'
            .'<path d="M72 104Q80 116 96 118" stroke="#FFF" stroke-width="3" opacity=".45"/>'
            .'<path d="M76 96Q82 104 92 106" stroke="#FFF" stroke-width="2.2" opacity=".4"/>'
            .'<path d="M84 122Q100 126 112 120" stroke="'.self::nuancer($c1, -0.06).'" stroke-width="3" opacity=".6"/>'
            .'<path d="M72 74Q80 64 92 62" stroke="#FFF" stroke-width="2.6" opacity=".6"/>'
            .'<path d="M68 80l1.5-2.4" stroke="#FFF" stroke-width="2.6" opacity=".6"/>'
            .($c3 !== $c1 ? '<path d="M80 91Q97 72 118 87" stroke="'.$c3.'" stroke-width="5.4"/>' : '')
            .'</g>';

        // Cuillère : ombre, manche, cuilleron et reflets.
        $argent = '#C9CCC6';
        $bord = '#9EA19B';

        return $svg.'<g transform="translate(2.5 3)" opacity=".12"><path d="M118 106L146 133" stroke="#000" stroke-width="7" stroke-linecap="round"/><ellipse cx="113" cy="101" rx="11" ry="9" transform="rotate(40 113 101)"/></g>'
            .'<path d="M118 106L146 133" stroke="'.$bord.'" stroke-width="7" stroke-linecap="round"/><path d="M118 106L146 133" stroke="'.$argent.'" stroke-width="5.4" stroke-linecap="round"/>'
            .'<ellipse cx="113" cy="101" rx="11" ry="9" fill="'.$argent.'" stroke="'.$bord.'" stroke-width="1" transform="rotate(40 113 101)"/>'
            .'<ellipse cx="111" cy="98.5" rx="6" ry="4" fill="#E6E8E3" opacity=".8" transform="rotate(40 111 98.5)"/>'
            .'<path d="M124 113L141 129" stroke="#FFF" stroke-width="1.3" stroke-linecap="round" opacity=".6"/>';
    }

    /**
     * Mijoté dans son bol : sauce brillante (couleur secondaire), gros morceaux de viande en volume (principale),
     * rondelles épaisses de carotte, pommes de terre, demi-champignons, persil ciselé et un brin de persil (accent).
     * La composition est fixe, chaque pièce légèrement décalée et tournée d'un plat à l'autre.
     */
    private function mijote(string $c1, string $c2, string $c3): string
    {
        $bouge = fn (): float => ($this->hasard() - 0.5) * 3;
        $tourne = fn (float $a): string => self::n($a + ($this->hasard() - 0.5) * 16);

        $svg = '<circle cx="100" cy="100" r="58" fill="'.self::nuancer($c2, -0.2).'"/><circle cx="99.5" cy="99" r="55" fill="'.$c2.'"/>';
        // Coulures plus sombres et reflets de la sauce.
        foreach ([[56, 84, 6, 9], [60, 120, 5, 7], [140, 70, 7, 5], [146, 112, 5, 8], [96, 150, 8, 4], [118, 48, 7, 4]] as [$x, $y, $rx, $ry]) {
            $svg .= '<ellipse cx="'.$x.'" cy="'.$y.'" rx="'.$rx.'" ry="'.$ry.'" fill="'.self::nuancer($c2, -0.15).'"/>';
        }
        $svg .= '<g fill="none" stroke="#FFF" stroke-linecap="round" opacity=".45"><path d="M54 92l2-5" stroke-width="2.4"/><path d="M122 51l5 1" stroke-width="2"/><path d="M148 120l-2 4" stroke-width="2"/><path d="M78 145l4 1" stroke-width="2"/></g>';

        $viande = static function (float $x, float $y, float $l, float $h, float $angle) use ($c1, $bouge, $tourne): string {
            $l2 = $l / 2;
            $h2 = $h / 2;
            $sombre = self::nuancer($c1, -0.15);
            $base = self::n(-$l2).' '.self::n(-$h2 + 2).' '.self::n($l2 - 3).' '.self::n(-$h2).' '.self::n($l2).' '.self::n($h2 - 2).' '.self::n(-$l2 + 3).' '.self::n($h2);
            $dessus = self::n(-$l2 + 1).' '.self::n(-$h2 + 2).' '.self::n($l2 - 3).' '.self::n(-$h2 + 0.5).' '.self::n($l2 - 1).' '.self::n($h2 * 0.25).' '.self::n(-$l2 + 2).' '.self::n($h2 * 0.4);

            return '<g transform="translate('.self::n($x + $bouge()).' '.self::n($y + $bouge()).') rotate('.$tourne($angle).')">'
                .'<polygon points="'.$base.'" fill="#000" opacity=".18" stroke="#000" stroke-width="5" stroke-linejoin="round" transform="translate(1.5 2.5)"/>'
                .'<polygon points="'.$base.'" fill="'.$sombre.'" stroke="'.$sombre.'" stroke-width="5" stroke-linejoin="round"/>'
                .'<polygon points="'.$dessus.'" fill="'.self::nuancer($c1, 0.1).'" stroke="'.self::nuancer($c1, 0.1).'" stroke-width="4" stroke-linejoin="round"/>'
                .'<path d="M'.self::n(-$l2 + 3).' '.self::n(-$h2 + 3).'l'.self::n($l * 0.25).' -1.5M'.self::n(-$l2 * 0.1).' '.self::n(-$h2 + 2.5).'l'.self::n($l * 0.12).' -.6" stroke="#FFF" stroke-width="1.6" stroke-linecap="round" opacity=".45"/>'
                .'<ellipse cx="'.self::n($l * 0.15).'" cy="'.self::n($h2 * 0.55).'" rx="2.2" ry="1.2" fill="'.self::nuancer($c1, -0.4).'" opacity=".7"/>'
                .'<ellipse cx="'.self::n(-$l * 0.22).'" cy="'.self::n($h2 * 0.65).'" rx="1.6" ry=".9" fill="'.self::nuancer($c1, -0.4).'" opacity=".6"/>'
                .'</g>';
        };
        $pommeDeTerre = function (float $x, float $y, float $r) use ($bouge): string {
            [$x, $y] = [$x + $bouge(), $y + $bouge()];

            return $this->flaque($x, $y, $r, $r * 0.9, 0.3, '#EFA332', '#D9822A')
                .$this->flaque($x - $r * 0.12, $y - $r * 0.15, $r * 0.72, $r * 0.62, 0.25, '#F8C451')
                .'<path d="M'.self::n($x - $r * 0.5).' '.self::n($y - $r * 0.35).'q'.self::n($r * 0.2).' '.self::n(-$r * 0.25).' '.self::n($r * 0.5).' '.self::n(-$r * 0.3).'" stroke="#FFF" stroke-width="1.5" fill="none" stroke-linecap="round" opacity=".5"/>';
        };
        $carotte = static function (float $x, float $y, float $r, float $angle) use ($bouge, $tourne): string {
            $ry = $r * 0.82;

            return '<g transform="translate('.self::n($x + $bouge()).' '.self::n($y + $bouge()).') rotate('.$tourne($angle).')">'
                .'<ellipse cx="1.5" cy="7.5" rx="'.self::n($r).'" ry="'.self::n($ry).'" fill="#000" opacity=".15"/>'
                .'<ellipse cy="5.5" rx="'.self::n($r).'" ry="'.self::n($ry).'" fill="#D85A16"/><rect x="'.self::n(-$r).'" width="'.self::n($r * 2).'" height="5.5" fill="#D85A16"/>'
                .'<ellipse rx="'.self::n($r).'" ry="'.self::n($ry).'" fill="#F57F22"/>'
                .'<ellipse rx="'.self::n($r * 0.6).'" ry="'.self::n($ry * 0.6).'" fill="none" stroke="#FA9A44" stroke-width="1.4"/>'
                .'<path d="M'.self::n(-$r * 0.7).' '.self::n(-$ry * 0.35).'q'.self::n($r * 0.3).' '.self::n(-$ry * 0.5).' '.self::n($r * 0.8).' '.self::n(-$ry * 0.6).'" stroke="#FFF" stroke-width="1.4" fill="none" stroke-linecap="round" opacity=".4"/>'
                .'</g>';
        };
        $champignon = static function (float $x, float $y, float $angle) use ($bouge, $tourne): string {
            return '<g transform="translate('.self::n($x + $bouge()).' '.self::n($y + $bouge()).') rotate('.$tourne($angle).')">'
                .'<path d="M-12.5 2Q-13 -12 0 -12.5Q13 -12 12.5 2Q12 5 8 5L4 5L4.5 13Q0 15 -4.5 13L-4 5L-8 5Q-12 5 -12.5 2Z" fill="#000" opacity=".15" transform="translate(1.5 2)"/>'
                .'<path d="M-12.5 2Q-13 -12 0 -12.5Q13 -12 12.5 2Q12 5 8 5L-8 5Q-12 5 -12.5 2Z" fill="#C89361" stroke="#9C6B3E" stroke-width=".9"/>'
                .'<path d="M-9.5 2.5Q-9.5 -8.5 0 -9Q9.5 -8.5 9.5 2.5Z" fill="#EBD3AC"/>'
                .'<path d="M-4.2 2.5L-4.5 13Q0 15 4.5 13L4.2 2.5Z" fill="#E6CA9E" stroke="#B08A5E" stroke-width=".9" stroke-linejoin="round"/>'
                .'<path d="M-9 3.2Q-6 1 -4.2 2.6M9 3.2Q6 1 4.2 2.6" stroke="#6E4A2A" stroke-width="1.6" fill="none" stroke-linecap="round"/>'
                .'<path d="M-8 -6Q-5 -10 0 -10.5" stroke="#FFF" stroke-width="1.3" fill="none" stroke-linecap="round" opacity=".5"/>'
                .'</g>';
        };

        $svg .= $viande(101, 80, 36, 27, -12).$viande(69, 103, 32, 27, 28).$viande(102, 115, 36, 26, -8)
            .$pommeDeTerre(100, 57, 11).$pommeDeTerre(68, 83, 11).$pommeDeTerre(133, 117, 11.5).$pommeDeTerre(69, 126, 11)
            .$carotte(77, 62, 11, -25).$carotte(130, 92, 12, 15).$carotte(115, 133, 11.5, -10)
            .$champignon(131, 72, 20).$champignon(87, 133, -25);

        // Persil ciselé puis un brin au centre.
        foreach ([[107, 61, 30], [118, 64, -20], [63, 76, 70], [56, 100, 10], [74, 109, -40], [101, 96, 50], [124, 102, 20], [134, 121, -50], [108, 130, 10], [78, 129, 60], [147, 109, 0], [88, 74, -30]] as [$x, $y, $a]) {
            $svg .= '<rect x="-2.2" y="-1.6" width="4.4" height="3.2" rx=".8" fill="'.$c3.'" transform="translate('.self::n($x + $bouge()).' '.$y.') rotate('.$tourne($a).')"/>';
        }

        return $svg.$this->persil(98, 96, -15, 0.9, $c3);
    }

    /**
     * Poire entière (peau : couleur principale) avec sa queue (accent), sa feuille, ses reflets et ses points, et un
     * quartier coupé devant à droite (chair : secondaire) avec son cœur et ses pépins.
     */
    private function poire(string $c1, string $c2, string $c3, string $d1): string
    {
        $ombre = self::nuancer($c1, -0.1);
        $svg = '<ellipse cx="90" cy="146" rx="34" ry="6.5" fill="#000" opacity=".08"/>'
            .'<path d="M96 57C104 57 108 64 110 74C112 84 122 92 122 110C122 132 106 145 88 145C68 145 54 132 54 114C54 98 68 92 76 80C82 70 86 57 96 57Z" fill="'.$ombre.'" stroke="'.$d1.'" stroke-width="1.2"/>'
            .'<path d="M95 59C101 59 104 66 105 76C106 86 112 96 112 110C112 128 100 138 85 138C69 138 58 128 58 113C58 99 70 93 77 82C83 71 87 59 95 59Z" fill="'.$c1.'"/>'
            .'<ellipse cx="80" cy="95" rx="3.2" ry="9" fill="#FFF" opacity=".55" transform="rotate(28 80 95)"/>'
            .'<ellipse cx="68" cy="112" rx="2.8" ry="5" fill="#FFF" opacity=".5" transform="rotate(20 68 112)"/>';

        // Points sur la peau.
        $svg .= $this->repeter(26, function () use ($c1): string {
            $haut = $this->hasard() < 0.25;
            $x = $haut ? 86 + $this->hasard() * 18 : 62 + $this->hasard() * 54;
            $y = $haut ? 66 + $this->hasard() * 20 : 96 + $this->hasard() * 40;

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r=".8" fill="'.self::nuancer($c1, -0.3).'" opacity=".55"/>';
        });

        $svg .= '<path d="M95 59Q93.5 48 100 41.5" stroke="'.$c3.'" stroke-width="3.6" fill="none" stroke-linecap="round"/>'
            .$this->feuille(100, 46, 28, 38, '#4F8F2C');

        // Quartier coupé.
        return $svg.'<ellipse cx="118" cy="150" rx="30" ry="5" fill="#000" opacity=".08"/>'
            .'<path d="M80 128L142 97C150 112 150 132 136 143C124 152 102 152 88 144C82 140 79 134 80 128Z" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="1.2" stroke-linejoin="round"/>'
            .'<path d="M84 127L139 100C145 113 144 130 133 139C122 147 103 147 91 141C86 138 83 133 84 127Z" fill="'.$c2.'"/>'
            .'<ellipse cx="112" cy="121" rx="12" ry="7" fill="'.self::melanger($c2, $c1, 0.22).'" transform="rotate(-27 112 121)"/>'
            .'<ellipse cx="108.5" cy="121" rx="1.9" ry="3.8" fill="#6B3A1E" transform="rotate(-20 108.5 121)"/>'
            .'<ellipse cx="116" cy="117.5" rx="1.9" ry="3.8" fill="#6B3A1E" transform="rotate(-40 116 117.5)"/>';
    }

    /**
     * Filet de poisson moelleux : chair nacrée aux feuillets arrondis (couleur principale), nappage doré (secondaire)
     * semé de persil, demi-rondelle de citron (accent) derrière et brin de persil posé dessus.
     */
    private function poisson(string $c1, string $c2, string $c3): string
    {
        // Demi-rondelle de citron : diamètre de (54, 100) à (107, 66), bombée vers le haut à gauche.
        [$cx, $cy] = [80.5, 83.0];
        $svg = '<path d="M54 100A31.5 31.5 0 0 1 107 66Z" fill="'.$c3.'"/>';
        $debut = 147.3;
        $pulpe = '';
        $quartiers = '';
        for ($k = 0; $k <= 5; ++$k) {
            $a = deg2rad($debut + $k * 36);
            $pulpe .= (0 === $k ? 'M' : 'L').self::n($cx + cos($a) * 28).' '.self::n($cy + sin($a) * 28);
            if ($k > 0 && $k < 5) {
                $quartiers .= 'M'.self::n($cx - 0.8).' '.self::n($cy - 1.2).'L'.self::n($cx + cos($a) * 26.5).' '.self::n($cy + sin($a) * 26.5);
            }
        }
        $svg .= '<path d="M'.self::n($cx + cos(deg2rad($debut)) * 28).' '.self::n($cy + sin(deg2rad($debut)) * 28).'A28 28 0 0 1 '.self::n($cx + cos(deg2rad($debut + 180)) * 28).' '.self::n($cy + sin(deg2rad($debut + 180)) * 28).'Z" fill="'.self::melanger($c3, '#FFFFFF', 0.35).'"/>'
            .'<path d="'.$quartiers.'" stroke="#FFF" stroke-width="1.6" stroke-linecap="round" opacity=".9"/>';

        // Filet.
        $corps = 'M48 112C46 100 56 96 66 92C86 85 110 78 132 76C146 75 156 82 154 94C153 104 156 112 150 118C144 124 132 124 124 130C114 138 104 140 92 141C78 142 66 140 56 132C48 126 48 120 48 112Z';
        $bord = self::nuancer($c1, -0.08);
        $svg .= '<path d="'.$corps.'" fill="#000" opacity=".08" transform="translate(2 5)"/>'
            .'<path d="'.$corps.'" fill="'.$c1.'" stroke="'.$bord.'" stroke-width="1"/>';
        $feuillets = '';
        foreach ([[60, 116, 132], [74, 112, 138], [88, 110, 139], [102, 106, 137], [116, 104, 131], [130, 100, 123], [143, 96, 116]] as [$x, $y1, $y2]) {
            $feuillets .= 'M'.$x.' '.$y1.'Q'.($x + 5).' '.self::n(($y1 + $y2) / 2).' '.($x + 1).' '.$y2;
        }
        $svg .= '<path d="'.$feuillets.'" stroke="'.self::nuancer($c1, -0.12).'" stroke-width="1.4" fill="none" stroke-linecap="round" opacity=".8"/>';

        // Nappage doré au bord ondulé, avec ses marbrures.
        $svg .= '<path d="M50 108C52 98 60 94 70 90C90 83 112 77 132 76C146 75 154 82 153 92C148 96 142 94 136 99C128 104 118 100 110 106C100 112 92 106 82 112C72 117 64 110 56 116C52 117 50 113 50 108Z" fill="'.self::melanger($c1, $c2, 0.5).'"/>'
            .'<path d="M52 104C60 94 90 84 132 77C146 76 153 82 153 90" stroke="'.$c2.'" stroke-width="2.4" fill="none" stroke-linecap="round" opacity=".8"/>';
        $svg .= $this->repeter(8, function () use ($c2): string {
            $x = 62 + $this->hasard() * 82;
            $y = 98 - ($x - 62) * 0.2 + $this->hasard() * 6;

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(3 + $this->hasard() * 4).'" ry="'.self::n(1.2 + $this->hasard()).'" fill="'.$c2.'" opacity=".5" transform="rotate(-15 '.self::n($x).' '.self::n($y).')"/>';
        });

        // Persil haché : petites touffes de trois points.
        $svg .= $this->repeter(15, function (): string {
            $x = 60 + $this->hasard() * 84;
            $y = 99 - ($x - 60) * 0.2 + $this->hasard() * 7;
            $r = 0.9 + $this->hasard() * 0.6;

            return '<g fill="#5BA03A"><circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n($r).'"/><circle cx="'.self::n($x + $r).'" cy="'.self::n($y - $r * 0.6).'" r="'.self::n($r * 0.8).'"/><circle cx="'.self::n($x - $r * 0.6).'" cy="'.self::n($y - $r * 0.9).'" r="'.self::n($r * 0.7).'"/></g>';
        });

        return $svg.$this->persil(118, 84, 5, 1.15, '#4E9A2E');
    }

    /**
     * Dôme de purée aux bords bouillonnés : couches de plus en plus claires vers le sommet (de la couleur principale à la
     * secondaire), creux et volutes laissés par la cuillère, ciboulette ciselée (accent) au sommet.
     */
    private function puree(string $c1, string $c2, string $c3): string
    {
        $milieu = self::melanger($c1, $c2, 0.5);
        // Masse bouillonnée : ellipse bordée d'une couronne de bosses rondes.
        $nuage = function (float $cx, float $cy, float $rx, float $ry, int $n, float $r, string $couleur): string {
            $svg = '<ellipse cx="'.self::n($cx).'" cy="'.self::n($cy).'" rx="'.self::n($rx).'" ry="'.self::n($ry).'" fill="'.$couleur.'"/>';
            for ($i = 0; $i < $n; ++$i) {
                $a = ($i + $this->hasard() * 0.4) * 2 * \M_PI / $n;
                $k = $r * (0.8 + $this->hasard() * 0.4);
                $svg .= '<circle cx="'.self::n($cx + cos($a) * ($rx - 1)).'" cy="'.self::n($cy + sin($a) * ($ry - 1)).'" r="'.self::n($k).'" fill="'.$couleur.'"/>';
            }

            return $svg;
        };
        $svg = '<ellipse cx="102" cy="107" rx="50" ry="40" fill="#000" opacity=".09"/>'
            .$nuage(99, 100, 40, 32, 10, 15, $c1)
            .$nuage(98, 95, 31, 24, 9, 12, $milieu)
            .$nuage(97, 90, 21, 15, 7, 10, $c2);

        // Creux (couleur principale) et crêtes claires des volutes.
        $svg .= '<g fill="none" stroke-linecap="round">'
            .'<path d="M64 112Q96 130 130 110" stroke="'.$c1.'" stroke-width="5" opacity=".8"/>'
            .'<path d="M72 84Q90 68 114 73" stroke="'.$c1.'" stroke-width="4" opacity=".7"/>'
            .'<path d="M122 84Q134 96 126 112" stroke="'.$c1.'" stroke-width="4" opacity=".7"/>'
            .'<path d="M60 98Q58 86 68 78" stroke="'.$c1.'" stroke-width="3.6" opacity=".7"/>'
            .'<path d="M84 136Q100 140 118 132" stroke="'.$milieu.'" stroke-width="4"/>'
            .'<path d="M70 106Q94 120 122 104" stroke="#FFF" stroke-width="2.4" opacity=".55"/>'
            .'<path d="M80 80Q94 72 108 76" stroke="#FFF" stroke-width="2" opacity=".5"/>'
            .'</g>';

        return $svg.$this->repeter(12, function () use ($c3): string {
            [$x, $y] = $this->dansCercle(15);

            return '<rect x="-3" y="-1.3" width="6" height="2.6" rx="1" fill="'.$c3.'" transform="translate('.self::n($x - 3).' '.self::n($y - 8).') rotate('.self::n($this->hasard() * 180).')"/>';
        });
    }

    /**
     * Salade de fruits dans un bol au liseré doré : fraises (couleur principale), dés de mangue et morceaux d'orange
     * (secondaire), demi-rondelles de kiwi (accent), rondelles de banane et grains de raisin. Composition fixe,
     * légèrement décalée d'un plat à l'autre.
     */
    private function saladeFruits(string $c1, string $c2, string $c3): string
    {
        $bouge = fn (): float => ($this->hasard() - 0.5) * 3;
        // Les pièces sont agrandies et rapprochées du centre pour remplir le bol.
        $place = fn (float $x, float $y, float $angle): string => 'translate('.self::n(100 + ($x - 100) * 0.88 + $bouge()).' '.self::n(100 + ($y - 100) * 0.88 + $bouge()).') rotate('.self::n($angle + ($this->hasard() - 0.5) * 14).') scale(1.28)';

        $kiwi = static fn (string $t): string => '<g transform="'.$t.'"><path d="M-15 0A15 15 0 0 0 15 0Z" fill="'.self::nuancer($c3, -0.15).'"/><path d="M-13 .8A13 13 0 0 0 13 .8Z" fill="'.$c3.'"/>'
            .'<path d="M-5.5 .8A5.5 4.5 0 0 0 5.5 .8Z" fill="#E9F0BE"/>'
            .'<path d="M-8.5 4.5l-2 1.5M-5 8l-1.2 2.2M0 9.5v2.5M5 8l1.2 2.2M8.5 4.5l2 1.5" stroke="#2E3A1A" stroke-width="1.4" stroke-linecap="round"/></g>';
        $fraise = static function (string $t) use ($c1): string {
            $pepin = self::nuancer($c1, 0.35);
            $svg = '<g transform="'.$t.'"><path d="M0 -15C8 -10 14 0 12 7C10 13 -10 13 -12 7C-14 0 -8 -10 0 -15Z" fill="'.$c1.'"/>';
            foreach ([[-4, -5], [3, -6], [-7, 2], [0, 1], [7, 1], [-3, 7], [4, 7]] as [$x, $y]) {
                $svg .= '<ellipse cx="'.$x.'" cy="'.$y.'" rx=".9" ry="1.5" fill="'.$pepin.'"/>';
            }

            return $svg.'</g>';
        };
        $banane = static function (string $t, float $r): string {
            $svg = '<g transform="'.$t.'"><circle r="'.self::n($r).'" fill="#F8EDC8" stroke="#EAD69E" stroke-width="1"/>';
            for ($i = 0; $i < 5; ++$i) {
                $svg .= '<ellipse cy="-2.4" rx="1" ry="2.2" fill="#E6C97E" transform="rotate('.($i * 72).')"/>';
            }

            return $svg.'</g>';
        };
        $de = static fn (string $t, string $c): string => '<g transform="'.$t.'"><rect x="-9" y="-9" width="18" height="18" rx="3" fill="'.self::nuancer($c, -0.08).'"/>'
            .'<path d="M-9 -6Q-9 -9 -6 -9H6Q9 -9 9 -6L3 0H-3L-9 6Z" fill="'.self::nuancer($c, 0.12).'"/><path d="M-3 0H3V9H-3Z" fill="'.$c.'" opacity=".6"/></g>';
        $raisin = static fn (string $t): string => '<g transform="'.$t.'"><circle r="9" fill="#A62C3A"/><ellipse cx="-3" cy="-3" rx="2.4" ry="1.6" fill="#FFF" opacity=".35"/></g>';
        $orange = self::melanger($c2, '#F07A10', 0.6);

        return '<circle cx="100" cy="100" r="61" fill="#FBF1D8"/><circle cx="100" cy="100" r="61" fill="none" stroke="#F2C230" stroke-width="3"/>'
            .$raisin($place(100, 58, 0)).$banane($place(144, 100, 0), 11).$raisin($place(58, 104, 0)).$fraise($place(120, 142, 160))
            .$fraise($place(114, 66, 10)).$de($place(136, 82, 12), $c2).$de($place(64, 82, -10), $orange).$kiwi($place(82, 70, 20))
            .$raisin($place(84, 98, 0)).$banane($place(102, 90, 0), 12).$banane($place(70, 112, 0), 11)
            .$raisin($place(138, 112, 0)).$fraise($place(86, 124, -15)).$kiwi($place(120, 110, -25))
            .$de($place(102, 136, 5), $c2).$de($place(136, 128, -20), $orange);
    }

    /**
     * Soupe de légumes : velouté (couleur principale) bordé d'un liseré crème (secondaire), dés jaunes et orange, petits
     * pois et dés verts (accent). Composition fixe, chaque pièce légèrement décalée et tournée d'un plat à l'autre.
     */
    private function soupe(string $c1, string $c2, string $c3): string
    {
        $jaune = self::melanger($c1, '#FFD83A', 0.75);
        $orange = self::melanger($c1, '#E8501A', 0.45);
        $svg = '<circle cx="100" cy="100" r="61" fill="'.$c2.'"/><circle cx="100" cy="101" r="55" fill="'.self::nuancer($c1, -0.05).'"/><circle cx="100" cy="100" r="54" fill="'.$c1.'"/>'
            .'<path d="M58 84Q64 64 84 54" stroke="#FFF" stroke-width="2.4" fill="none" stroke-linecap="round" opacity=".3"/>';

        $de = function (float $x, float $y, float $cote, string $couleur): string {
            $x += ($this->hasard() - 0.5) * 2;
            $y += ($this->hasard() - 0.5) * 2;
            $m = self::n(-$cote / 2);

            return '<rect x="'.$m.'" y="'.$m.'" width="'.self::n($cote).'" height="'.self::n($cote).'" rx="'.self::n($cote * 0.2).'" fill="'.$couleur.'" transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n(($this->hasard() - 0.5) * 50).')"/>';
        };
        foreach ([[96.6, 63], [117.6, 87], [59.6, 104], [89.6, 119], [132.6, 117]] as [$x, $y]) {
            $svg .= $de($x, $y, 11, $jaune);
        }
        foreach ([[88.6, 82], [65.6, 91], [134.6, 80], [111.6, 108], [71.6, 124], [108.6, 136]] as [$x, $y]) {
            $svg .= $de($x, $y, 10, $orange);
        }
        foreach ([[114.6, 67], [78, 101.6]] as [$x, $y]) {
            $svg .= $de($x, $y, 6.5, $c3);
        }
        foreach ([[74, 73.6], [103.6, 95], [135.6, 99], [117.6, 124], [90.6, 136]] as [$x, $y]) {
            $svg .= '<ellipse rx="4.8" ry="3.4" fill="'.$c3.'" transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n(-20 + ($this->hasard() - 0.5) * 30).')"/>';
        }

        return $svg;
    }

    /**
     * Part de quiche vue de biais : dessus de l'appareil (couleur principale) doré par endroits, bord de pâte cannelé
     * et fond de pâte (secondaire), tranche de coupe visible devant, dés de jambon et ciboulette (accent).
     */
    private function quiche(string $c1, string $c2, string $c3): string
    {
        $jambon = '#EE8C7E';
        $pate = self::nuancer($c2, -0.12);
        // Pointe T, coin arrière gauche A, coin arrière droit B ; la tranche descend de 17 sous T–B.
        $svg = '<path d="M56 139L150 119L152 103L56 122Z" fill="#000" opacity=".1" transform="translate(2 3)"/>'
            .'<path d="M55 118L150 99L149 116L55 136Z" fill="'.self::melanger($c1, '#FFFFFF', 0.25).'"/>'
            .'<path d="M55 132L149 112L149 116L55 136Z" fill="'.$c2.'"/>';

        // Dés de jambon et ciboulette dans la tranche.
        foreach ([[66, 128], [93, 123], [128, 115]] as [$x, $y]) {
            $svg .= '<rect x="'.$x.'" y="'.$y.'" width="7" height="5" rx="1" fill="'.$jambon.'"/>';
        }
        foreach ([[80, 125], [110, 119], [140, 113]] as [$x, $y]) {
            $svg .= '<path d="M'.$x.' '.$y.'l4 -1.5" stroke="'.$c3.'" stroke-width="1.6" stroke-linecap="round"/>';
        }

        // Bord de pâte cannelé le long de l'arc A–B.
        $cannelures = '';
        for ($i = 0; $i <= 9; ++$i) {
            $t = $i / 9;
            $x = (1 - $t) ** 2 * 93 + 2 * (1 - $t) * $t * 140 + $t ** 2 * 151;
            $y = (1 - $t) ** 2 * 55 + 2 * (1 - $t) * $t * 50 + $t ** 2 * 99;
            $cannelures .= '<circle cx="'.self::n($x + 2.4).'" cy="'.self::n($y - 2.4).'" r="4.6" fill="'.$pate.'"/>';
        }
        $svg .= $cannelures
            .'<path d="M93 55Q140 50 151 99" stroke="'.$pate.'" stroke-width="11" fill="none" stroke-linecap="round"/>'
            .'<path d="M93 55Q140 50 151 99" stroke="'.$c2.'" stroke-width="8" fill="none" stroke-linecap="round"/>'
            .'<path d="M96 57Q134 54 146 92" stroke="'.self::nuancer($c2, 0.2).'" stroke-width="1.6" fill="none" stroke-linecap="round" opacity=".8"/>';

        // Dessus de l'appareil, puis taches dorées.
        $svg .= '<path d="M55 118L92 60Q134 57 147 99Z" fill="'.$c1.'" stroke="'.self::nuancer($c1, -0.06).'" stroke-width=".8" stroke-linejoin="round"/>'
            .'<path d="M55 118L66 101Q62 112 70 112Z" fill="'.$c2.'" opacity=".7"/>';
        // Point au hasard sur le dessus (coordonnées barycentriques resserrées vers le centre).
        $dessus = function (): array {
            $a = $this->hasard();
            $b = $this->hasard();
            if ($a + $b > 1) {
                [$a, $b] = [1 - $a, 1 - $b];
            }
            $x = 55 + $a * (94 - 55) + $b * (144 - 55);
            $y = 118 + $a * (63 - 118) + $b * (97 - 118);

            return [101 + ($x - 101) * 0.8, 93 + ($y - 93) * 0.8];
        };
        $svg .= $this->repeter(7, function () use ($dessus, $c1): string {
            [$x, $y] = $dessus();

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(3 + $this->hasard() * 4).'" ry="'.self::n(2 + $this->hasard() * 2).'" fill="'.self::nuancer($c1, $this->hasard() > 0.5 ? 0.18 : -0.08).'" opacity=".8"/>';
        });
        $svg .= $this->repeter(7, function () use ($dessus, $jambon): string {
            [$x, $y] = $dessus();

            return '<rect x="-4" y="-3.2" width="8" height="6.4" rx="1.2" fill="'.$jambon.'" transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n(($this->hasard() - 0.5) * 50).')"/>';
        });

        return $svg.$this->repeter(12, function () use ($dessus, $c3): string {
            [$x, $y] = $dessus();

            return '<path d="M'.self::n($x - 2.2).' '.self::n($y).'h4.4" stroke="'.$c3.'" stroke-width="1.6" stroke-linecap="round" transform="rotate('.self::n($this->hasard() * 180).' '.self::n($x).' '.self::n($y).')"/>';
        });
    }

    /**
     * Deux tranches de terrine qui se chevauchent : bordure dorée (couleur principale), farce rosée marbrée (secondaire)
     * semée de dés de gras et de pistaches, feuilles de salade (accent) derrière et un cornichon devant.
     */
    private function terrine(string $c1, string $c2, string $c3): string
    {
        // Feuille de salade frisée : disque bordé de petites bosses, nervure claire.
        $salade = function (float $cx, float $cy, float $r, string $couleur): string {
            $svg = '<circle cx="'.self::n($cx).'" cy="'.self::n($cy).'" r="'.self::n($r).'" fill="'.$couleur.'"/>';
            for ($i = 0; $i < 9; ++$i) {
                $a = ($i + $this->hasard() * 0.3) * 2 * \M_PI / 9;
                $svg .= '<circle cx="'.self::n($cx + cos($a) * $r).'" cy="'.self::n($cy + sin($a) * $r).'" r="'.self::n(4 + $r * 0.14).'" fill="'.$couleur.'"/>';
            }

            return $svg.'<path d="M'.self::n($cx + 2).' '.self::n($cy + $r * 0.8).'Q'.self::n($cx - 2).' '.self::n($cy).' '.self::n($cx + 1).' '.self::n($cy - $r * 0.6).'M'.self::n($cx).' '.self::n($cy + $r * 0.3).'L'.self::n($cx - $r * 0.5).' '.self::n($cy - $r * 0.1).'" stroke="'.self::nuancer($couleur, 0.35).'" stroke-width="1.6" fill="none" stroke-linecap="round"/>';
        };
        $tranche = function (float $cx, float $cy) use ($c1, $c2, $c3): string {
            $svg = '<g transform="translate('.self::n($cx).' '.self::n($cy).') rotate('.self::n(-10 + ($this->hasard() - 0.5) * 4).') skewX(-12)">'
                .'<rect x="-42" y="-18" width="84" height="36" rx="5" fill="'.self::nuancer($c1, -0.15).'" transform="translate(1.5 3)"/>'
                .'<rect x="-42" y="-18" width="84" height="36" rx="5" fill="'.$c1.'"/>'
                .'<rect x="-38.5" y="-14.5" width="77" height="29" rx="3.5" fill="'.$c2.'"/>';
            // Marbrure de la farce.
            for ($i = 0; $i < 22; ++$i) {
                $x = -34 + $this->hasard() * 68;
                $y = -11 + $this->hasard() * 22;
                $svg .= '<rect x="'.self::n($x - 3).'" y="'.self::n($y - 2.5).'" width="'.self::n(4 + $this->hasard() * 4).'" height="'.self::n(3 + $this->hasard() * 3).'" rx="1.5" fill="'.self::nuancer($c2, $this->hasard() > 0.35 ? -0.1 : 0.12).'" transform="rotate('.self::n(($this->hasard() - 0.5) * 60).' '.self::n($x).' '.self::n($y).')"/>';
            }
            // Dés de gras.
            for ($i = 0; $i < 3; ++$i) {
                $x = -28 + $i * 26 + ($this->hasard() - 0.5) * 10;
                $y = ($this->hasard() - 0.5) * 14;
                $svg .= '<rect x="'.self::n($x - 3.5).'" y="'.self::n($y - 3).'" width="7" height="6" rx="1.2" fill="#FBE5CC" transform="rotate('.self::n(($this->hasard() - 0.5) * 40).' '.self::n($x).' '.self::n($y).')"/>';
            }
            // Pistaches.
            $vert = self::melanger($c3, '#FFFFFF', 0.15);
            for ($i = 0; $i < 6; ++$i) {
                $svg .= '<rect x="'.self::n(-34 + $this->hasard() * 66).'" y="'.self::n(-11 + $this->hasard() * 20).'" width="3.4" height="1.8" rx=".9" fill="'.$vert.'"/>';
            }

            return $svg.'</g>';
        };

        $cornichon = self::melanger($c3, '#A8A82A', 0.55);
        $svg = $salade(78, 66, 15, $c3).$salade(56, 88, 13, self::nuancer($c3, -0.1))
            .$tranche(106, 87).$tranche(98, 113)
            .'<g transform="translate(115 132) rotate(-14)"><ellipse cx="1" cy="2.5" rx="21" ry="8.5" fill="#000" opacity=".1"/>'
            .'<ellipse rx="21" ry="8.5" fill="'.$cornichon.'"/><ellipse cx="-2" cy="-2.5" rx="15" ry="3.5" fill="'.self::nuancer($cornichon, 0.15).'"/>';
        foreach ([[-14, -1], [-8, 3], [-2, -3], [4, 2], [10, -2], [15, 2], [-17, 3]] as [$x, $y]) {
            $svg .= '<circle cx="'.$x.'" cy="'.$y.'" r="1.2" fill="'.self::nuancer($cornichon, -0.2).'"/>';
        }

        return $svg.'</g>';
    }

    /**
     * Pièce de viande grillée : épaisseur (couleur principale), dessus (secondaire) marqué par le gril et ourlé d'un
     * liseré clair, feuille de salade (accent) derrière et deux quartiers de tomate devant.
     */
    private function viande(string $c1, string $c2, string $c3): string
    {
        $svg = $this->laitue(80, 72, 18, $c3);

        // Pièce : épaisseur extrudée, puis dessus.
        $dessus = 'M50 112C48 100 58 92 70 88C80 84 86 82 90 80C98 74 108 66 122 64C138 62 152 70 154 82C155 92 150 98 142 101C130 106 124 104 116 110C106 118 96 122 84 125C72 128 56 126 50 112Z';
        $svg .= '<path d="'.$dessus.'" fill="#000" opacity=".1" transform="translate(2 13)"/>';
        foreach ([9, 6, 3] as $dy) {
            $svg .= '<path d="'.$dessus.'" fill="'.$c1.'" transform="translate(0 '.$dy.')"/>';
        }
        $svg .= '<path d="M60 126V133M76 129V136" stroke="'.self::nuancer($c1, -0.2).'" stroke-width="1.4" stroke-linecap="round" opacity=".6"/>'
            .'<path d="'.$dessus.'" fill="'.$c2.'"/>'
            .'<g fill="none" stroke-linecap="round">'
            .'<path d="M54 113C60 123 74 124 84 121C96 118 106 114 116 106C124 100 132 101 142 97C148 95 151 92 152 88" stroke="'.self::nuancer($c2, 0.25).'" stroke-width="2.4"/>'
            .'<path d="M56 98Q64 90 78 87M100 73Q108 67 118 66" stroke="'.self::nuancer($c2, 0.25).'" stroke-width="2" opacity=".8"/>'
            .'<g stroke="'.self::nuancer($c1, -0.3).'" stroke-width="4.6">';
        foreach ([[56, 113, 65.6, 121], [63, 102, 80, 116], [74, 95, 94, 112], [87, 89, 108, 106], [99, 82, 120, 99], [112, 74, 133, 89], [126, 71, 142, 83]] as [$x1, $y1, $x2, $y2]) {
            $svg .= '<path d="M'.$x1.' '.$y1.'L'.$x2.' '.$y2.'"/>';
        }
        $svg .= '</g></g>';

        return $svg.$this->quartierTomate(134, 118, 34).$this->quartierTomate(112, 129, 14);
    }

    /**
     * Cuisse de volaille rôtie : os (couleur principale), peau dorée (secondaire) striée et mouchetée, feuille de
     * salade (accent) derrière et deux quartiers de tomate devant.
     */
    private function volaille(string $c1, string $c2, string $c3): string
    {
        $svg = $this->laitue(80, 74, 19, $c3);

        // Os : manche et deux têtes arrondies, avec leur contour.
        $bordOs = self::nuancer($c1, -0.2);
        $os = '<path d="M124 86L142 67" stroke="%s" stroke-width="%s" stroke-linecap="round"/><circle cx="140.5" cy="61" r="%s" fill="%s"/><circle cx="148.5" cy="69" r="%s" fill="%s"/>';
        $svg .= \sprintf($os, $bordOs, 9.4, 6.4, $bordOs, 6.4, $bordOs).\sprintf($os, $c1, 7, 5.2, $c1, 5.2, $c1)
            .'<path d="M127 80L138 68" stroke="#FFF" stroke-width="1.6" stroke-linecap="round" opacity=".6"/>';

        // Chair : forme de goutte, dessous plus cuit, dessus doré, stries et mouchetures.
        $cuisse = 'M52 118C48 104 60 88 76 81C92 74 112 72 124 76C132 79 134 88 130 96C124 108 108 118 96 126C84 134 58 136 52 118Z';
        $svg .= '<path d="'.$cuisse.'" fill="#000" opacity=".1" transform="translate(2 4)"/>'
            .'<path d="'.$cuisse.'" fill="'.self::nuancer($c2, -0.14).'"/>'
            .'<path d="M54 112C52 100 62 88 77 83C92 78 110 76 121 79C127 82 128 88 124 95C118 104 106 110 95 116C82 122 58 124 54 112Z" fill="'.$c2.'"/>'
            .'<path d="M58 106Q60 94 72 87" stroke="#FFF" stroke-width="2.4" fill="none" stroke-linecap="round" opacity=".35"/>'
            .'<g stroke="'.self::nuancer($c2, -0.22).'" stroke-width="3.6" fill="none" stroke-linecap="round"><path d="M66 106Q78 98 92 101"/><path d="M74 95Q88 87 102 91"/><path d="M89 86Q102 80 114 85"/></g>';
        $svg .= $this->repeter(16, function () use ($c2): string {
            $t = $this->hasard();
            $x = 60 + $t * 66;
            $y = 112 - $t * 30 + ($this->hasard() - 0.5) * 18;

            return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(0.8 + $this->hasard() * 0.6).'" fill="'.self::nuancer($c2, -0.3).'" opacity=".75"/>';
        });

        return $svg.$this->quartierTomate(136, 112, 34).$this->quartierTomate(114, 125, 14);
    }

    /**
     * Assiette de charcuterie, d'après la maquette fournie : grande feuille de salade (accent) derrière, deux tranches
     * de jambon cru à bord gras (secondaire) à droite, deux tranches de jambon blanc pliées (principale) à gauche, deux
     * rondelles de saucisson devant et deux cornichons. Composition fixe, à peine décalée d'un plat à l'autre.
     */
    private function charcuterie(string $c1, string $c2, string $c3): string
    {
        $bouge = fn (): string => 'translate('.self::n(($this->hasard() - 0.5) * 1.6).' '.self::n(($this->hasard() - 0.5) * 1.6).')';

        // Salade : feuille claire à grands lobes, lobe plus sombre en bas à gauche, nervure en Y.
        $laitue = self::melanger($c3, '#A6C42E', 0.5);
        $svg = '<g transform="translate(0 -4)"><path d="M44 96C38 90 40 80 48 78C48 72 56 70 62 74L70 96Z" fill="'.self::nuancer($laitue, -0.18).'"/>'
            .'<path d="M52 96C46 90 47 80 55 77C53 70 59 64 66 66C66 59 72 54 79 57C81 50 90 48 95 53C100 48 109 50 111 57C118 57 121 64 118 70C122 76 119 83 113 85L100 96Z" fill="'.$laitue.'"/>'
            .'<path d="M58 92C56 86 58 82 63 80" stroke="'.self::nuancer($laitue, -0.12).'" stroke-width="5" fill="none" stroke-linecap="round" opacity=".6"/>'
            .'<g stroke="'.self::melanger($laitue, '#E6F07A', 0.55).'" fill="none" stroke-linecap="round"><path d="M95 92Q92 76 99 60" stroke-width="3.4"/><path d="M94 79Q86 72 80 70" stroke-width="2.6"/><path d="M97 72Q104 67 108 63" stroke-width="2.4"/></g></g>';

        // Jambon cru : deux tranches au contour souple, bord gras épais, marbrure et pli.
        $gras = '#FCD8CB';
        $fonce = self::nuancer($c2, -0.07);
        $svg .= '<g transform="'.$bouge().'">'
            .'<path d="M91 71C97 63 110 59 122 61C131 62 136 68 134 75C133 81 128 86 120 88C111 90 99 91 93 86C88 82 87 76 91 71Z" fill="'.$c2.'" stroke="'.$gras.'" stroke-width="2.2" stroke-linejoin="round"/>'
            .'<path d="M94 70C102 64 114 62 126 64" stroke="'.$gras.'" stroke-width="3.2" fill="none" stroke-linecap="round"/>'
            .'<path d="M98 80Q108 74 118 78M104 86Q114 82 124 84" stroke="'.$fonce.'" stroke-width="2.4" fill="none" stroke-linecap="round"/></g>'
            .'<g transform="'.$bouge().'">'
            .'<path d="M103 84C110 76 127 72 142 74C153 76 159 82 159 91C159 99 154 104 156 112C157 119 150 123 141 119C133 115 125 119 115 117C107 115 101 107 103 99C104 93 99 89 103 84Z" fill="#000" opacity=".08" transform="translate(1.5 3)"/>'
            .'<path d="M103 84C110 76 127 72 142 74C153 76 159 82 159 91C159 99 154 104 156 112C157 119 150 123 141 119C133 115 125 119 115 117C107 115 101 107 103 99C104 93 99 89 103 84Z" fill="'.$c2.'" stroke="'.$gras.'" stroke-width="2.4" stroke-linejoin="round"/>'
            .'<path d="M106 84C116 78 132 76 148 79" stroke="'.$gras.'" stroke-width="3.4" fill="none" stroke-linecap="round"/>'
            .'<path d="M110 96Q122 89 136 94T156 96M112 108Q124 102 138 106M140 110Q148 106 154 110" stroke="'.$fonce.'" stroke-width="2.6" fill="none" stroke-linecap="round"/></g>';

        // Jambon blanc : deux tranches pliées, dessus clair, bande du pli plus soutenue dessous, liseré clair.
        $dessus = self::melanger($c1, '#FFFFFF', 0.25);
        $pli = self::nuancer($c1, -0.1);
        $lisere = self::melanger($c1, '#FFFFFF', 0.55);
        foreach ([
            ['M38 100C40 94 52 88 66 84C76 81 84 78 90 79C95 80 96 86 94 92C92 98 86 100 78 102L50 110C42 112 37 107 38 100Z', 'M38 100C35 107 37 116 45 117L80 107C86 105 91 102 94 92C92 98 86 100 78 102L50 110C42 112 37 107 38 100Z', 'M48 99Q66 90 86 85M52 105Q68 99 84 95'],
            ['M46 112C49 105 64 98 80 93C90 90 98 86 103 87C108 88 109 95 107 102C105 108 99 110 92 112L58 122C50 124 45 119 46 112Z', 'M46 112C43 120 45 129 54 130L94 119C101 117 106 112 107 102C105 108 99 110 92 112L58 122C50 124 45 119 46 112Z', 'M56 110Q76 101 98 93M60 116Q78 109 96 104'],
        ] as [$face, $bande, $reflet]) {
            $svg .= '<g transform="'.$bouge().'">'
                .'<path d="'.$bande.'" fill="#000" opacity=".08" transform="translate(1.5 3)"/>'
                .'<path d="'.$bande.'" fill="'.$pli.'" stroke="'.$lisere.'" stroke-width="1.4" stroke-linejoin="round"/>'
                .'<path d="'.$face.'" fill="'.$dessus.'" stroke="'.$lisere.'" stroke-width="1.6" stroke-linejoin="round"/>'
                .'<path d="'.$reflet.'" stroke="#FFFFFF" stroke-width="3" fill="none" stroke-linecap="round" opacity=".35"/></g>';
        }

        // Saucisson : rondelle de droite derrière, de gauche devant ; grains de gras répartis en spirale.
        $chair = self::melanger($c2, '#D8485A', 0.5);
        foreach ([[121, 119], [98, 126]] as [$x, $y]) {
            $svg .= '<circle cx="'.($x + 1.5).'" cy="'.($y + 3).'" r="19.5" fill="#000" opacity=".1"/>'
                .'<circle cx="'.$x.'" cy="'.$y.'" r="19.5" fill="'.self::nuancer($chair, -0.14).'"/><circle cx="'.$x.'" cy="'.self::n($y - 0.4).'" r="17.6" fill="'.$chair.'"/>';
            $depart = $this->hasard() * 2 * \M_PI;
            for ($i = 0; $i < 16; ++$i) {
                $r = 13.5 * sqrt(($i + 0.5) / 16);
                $a = $depart + $i * 2.39996;
                $svg .= '<rect x="-2.4" y="-1.5" width="4.8" height="3" rx="1.5" fill="#F9CCD0" transform="translate('.self::n($x + cos($a) * $r).' '.self::n($y + sin($a) * $r).') rotate('.self::n($this->hasard() * 180).')"/>';
            }
        }

        // Cornichons, devant le saucisson.
        $cornichon = self::melanger($c3, '#A5A82A', 0.6);
        foreach ([[77, 131], [86, 139]] as [$x, $y]) {
            $svg .= '<g transform="translate('.$x.' '.$y.') rotate(-18)"><ellipse cx="1" cy="2.2" rx="15" ry="5.8" fill="#000" opacity=".1"/>'
                .'<ellipse rx="15" ry="5.8" fill="'.$cornichon.'"/><ellipse cx="-1" cy="-1.8" rx="10.5" ry="2.4" fill="'.self::nuancer($cornichon, 0.18).'"/>';
            foreach ([[-9, 1.5], [-4, -.5], [1, 2.5], [6, 0], [10, 2], [-12, -1]] as [$px, $py]) {
                $svg .= '<circle cx="'.$px.'" cy="'.$py.'" r="1" fill="'.self::nuancer($cornichon, -0.2).'"/>';
            }
            $svg .= '</g>';
        }

        return $svg;
    }

    /**
     * Feuille de salade vert tendre (à partir de $vert) en éventail : bord ondulé en grands lobes, une seconde feuille
     * plus sombre dessous à gauche, nervure centrale claire et ses deux ramifications.
     */
    private function laitue(float $cx, float $cy, float $r, string $vert): string
    {
        $laitue = self::melanger($vert, '#9BC23A', 0.55);
        $r *= 1.15;

        return $this->feuilleLaitue($cx - $r * 0.45, $cy + $r * 0.2, $r * 0.8, self::nuancer($laitue, -0.15), -25)
            .$this->feuilleLaitue($cx, $cy, $r, $laitue, 5)
            .'<path d="M'.self::n($cx).' '.self::n($cy + $r * 0.85).'Q'.self::n($cx - $r * 0.12).' '.self::n($cy).' '.self::n($cx + $r * 0.08).' '.self::n($cy - $r * 0.7)
            .'M'.self::n($cx - $r * 0.03).' '.self::n($cy + $r * 0.25).'Q'.self::n($cx - $r * 0.35).' '.self::n($cy - $r * 0.05).' '.self::n($cx - $r * 0.55).' '.self::n($cy - $r * 0.4)
            .'M'.self::n($cx - $r * 0.02).' '.self::n($cy + $r * 0.3).'Q'.self::n($cx + $r * 0.3).' '.self::n($cy).' '.self::n($cx + $r * 0.5).' '.self::n($cy - $r * 0.35)
            .'" stroke="'.self::melanger($laitue, '#E4F07A', 0.55).'" stroke-width="'.self::n($r * 0.13).'" fill="none" stroke-linecap="round"/>';
    }

    /** Contour d'une feuille de laitue : lobes arrondis du côté gauche au côté droit en passant par le haut, pied resserré. */
    private function feuilleLaitue(float $cx, float $cy, float $r, string $couleur, float $angle): string
    {
        $lobes = 5;
        $debut = deg2rad(155);
        $fin = deg2rad(385);
        $point = static fn (float $a, float $k): string => self::n($cx + cos($a) * $r * $k).' '.self::n($cy + sin($a) * $r * $k);
        $d = 'M'.$point($debut, 0.85);
        for ($i = 0; $i < $lobes; ++$i) {
            $a0 = $debut + ($fin - $debut) * $i / $lobes;
            $a1 = $debut + ($fin - $debut) * ($i + 1) / $lobes;
            $creux = 0.84 + $this->hasard() * 0.06;
            $d .= 'C'.$point($a0 + ($a1 - $a0) * 0.1, 1.18).' '.$point($a1 - ($a1 - $a0) * 0.1, 1.18).' '.$point($a1, $creux);
        }
        $d .= 'Q'.self::n($cx + $r * 0.4).' '.self::n($cy + $r * 0.75).' '.self::n($cx + $r * 0.12).' '.self::n($cy + $r * 0.95)
            .'L'.self::n($cx - $r * 0.12).' '.self::n($cy + $r * 0.95)
            .'Q'.self::n($cx - $r * 0.4).' '.self::n($cy + $r * 0.75).' '.$point($debut, 0.85).'Z';

        return '<path d="'.$d.'" fill="'.$couleur.'" transform="rotate('.self::n($angle).' '.self::n($cx).' '.self::n($cy).')"/>';
    }

    /** Quartier de tomate (côté plat vers le haut avant rotation), avec son ombre, sa chair et ses pépins. */
    private function quartierTomate(float $x, float $y, float $angle): string
    {
        return '<g transform="translate('.self::n($x).' '.self::n($y).') rotate('.self::n($angle + ($this->hasard() - 0.5) * 8).')">'
            .'<path d="M-13.5 0A13.5 13.5 0 0 0 13.5 0Z" fill="#000" opacity=".1" transform="translate(1.5 2)"/>'
            .'<path d="M-13.5 0A13.5 13.5 0 0 0 13.5 0Z" fill="#E2412A"/><path d="M-10.5 .8A10.5 10.5 0 0 0 10.5 .8Z" fill="#F2583A"/>'
            .'<path d="M-5.5 4l-1.5 1.5M-2.5 7v2M2.5 7v2M5.5 4l1.5 1.5M0 3v1.6" stroke="#F4A12E" stroke-width="1.7" stroke-linecap="round"/>'
            .'<path d="M-12 -.4H12" stroke="#FF8A6A" stroke-width="1.2" stroke-linecap="round"/></g>';
    }

    /** Contour arrondi et légèrement bosselé (courbes passant par les milieux de points tirés autour du centre). */
    private function flaque(float $cx, float $cy, float $rx, float $ry, float $irregularite, string $couleur, ?string $bord = null): string
    {
        $points = [];
        for ($i = 0; $i < 10; ++$i) {
            $angle = ($i / 10) * 6.283;
            $k = 1 - $irregularite / 2 + $this->hasard() * $irregularite;
            $points[] = [$cx + cos($angle) * $rx * $k, $cy + sin($angle) * $ry * $k];
        }
        $milieu = static fn (array $a, array $b): string => self::n(($a[0] + $b[0]) / 2).' '.self::n(($a[1] + $b[1]) / 2);
        $chemin = 'M'.$milieu($points[9], $points[0]);
        foreach ($points as $i => $point) {
            $chemin .= 'Q'.self::n($point[0]).' '.self::n($point[1]).' '.$milieu($point, $points[($i + 1) % 10]);
        }

        return '<path d="'.$chemin.'Z" fill="'.$couleur.'"'.(null === $bord ? '' : ' stroke="'.$bord.'" stroke-width="1.4"').'/>';
    }

    /**
     * @param callable(int): string $dessin
     */
    private function repeter(int $nombre, callable $dessin): string
    {
        $svg = '';
        for ($i = 0; $i < $nombre; ++$i) {
            $svg .= $dessin($i);
        }

        return $svg;
    }

    /**
     * Point tiré au hasard dans un disque centré sur l'assiette.
     *
     * @return array{0: float, 1: float}
     */
    private function dansCercle(float $rayon): array
    {
        $angle = $this->hasard() * 6.283;
        $distance = sqrt($this->hasard()) * $rayon;

        return [100 + cos($angle) * $distance, 100 + sin($angle) * $distance];
    }

    private function amorcer(string $graine): void
    {
        $etat = 0;
        foreach (mb_str_split($graine) as $caractere) {
            $etat = ($etat * 31 + mb_ord($caractere)) % self::MODULE;
        }
        $this->etat = 0 === $etat ? 7 : $etat;
    }

    /** Générateur de Park et Miller, comme la maquette : nombre dans ]0, 1[. */
    private function hasard(): float
    {
        $this->etat = ($this->etat * 16807) % self::MODULE;

        return $this->etat / self::MODULE;
    }

    /** Éclaircit (k > 0) ou assombrit (k < 0) une couleur #RRGGBB. */
    private static function nuancer(string $hexa, float $k): string
    {
        $canaux = array_map(hexdec(...), str_split(substr($hexa, 1), 2));
        $canaux = array_map(
            static fn (int|float $v): int => (int) max(0, min(255, round($k < 0 ? $v * (1 + $k) : $v + (255 - $v) * $k))),
            $canaux,
        );

        return \sprintf('#%02X%02X%02X', ...$canaux);
    }

    /** Couleur #RRGGBB entre $a (t = 0) et $b (t = 1). */
    private static function melanger(string $a, string $b, float $t): string
    {
        $ca = array_map(hexdec(...), str_split(substr($a, 1), 2));
        $cb = array_map(hexdec(...), str_split(substr($b, 1), 2));

        return \sprintf('#%02X%02X%02X', ...array_map(static fn (int|float $u, int|float $v): int => (int) round($u + ($v - $u) * $t), $ca, $cb));
    }

    private static function n(float $nombre): string
    {
        return rtrim(rtrim(number_format($nombre, 1, '.', ''), '0'), '.');
    }
}
