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
    public function dessiner(FormeAssiette $forme, array $couleurs, string $graine, string $libelle): string
    {
        foreach ($couleurs as $couleur) {
            if (1 !== preg_match('/^#[0-9A-Fa-f]{6}$/', $couleur)) {
                throw new \InvalidArgumentException(\sprintf('Couleur invalide : "%s" (format attendu : #RRGGBB).', $couleur));
            }
        }

        $cle = $forme->value.'|'.implode(',', $couleurs).'|'.$graine.'|'.$libelle;

        return $this->cache[$cle] ??= $this->construire($forme, $couleurs, $graine, $libelle);
    }

    /**
     * @param array{0: string, 1: string, 2: string} $couleurs
     */
    private function construire(FormeAssiette $forme, array $couleurs, string $graine, string $libelle): string
    {
        $this->amorcer($graine);
        [$c1, $c2, $c3] = $couleurs;
        $d1 = self::nuancer($c1, -0.22);
        $l1 = self::nuancer($c1, 0.35);

        $g = match ($forme) {
            FormeAssiette::Soupe => '<circle cx="100" cy="100" r="54" fill="'.$c1.'"/><circle cx="100" cy="100" r="54" fill="none" stroke="'.$d1.'" stroke-width="3" opacity=".35"/><path d="M78 104c8-16 30-18 40-6 6 8-2 16-10 12-6-3-4-10 2-10" fill="none" stroke="'.$c2.'" stroke-width="5" stroke-linecap="round" opacity=".9"/>'.$this->herbes(9, 30, $c3),
            FormeAssiette::Creme => '<circle cx="100" cy="100" r="48" fill="'.$c1.'"/><ellipse cx="88" cy="88" rx="20" ry="12" fill="'.$l1.'" opacity=".5"/>'.$this->repeter(7, function () use ($c3): string {
                [$x, $y] = $this->dansCercle(30);

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(1.5 + $this->hasard() * 2).'" fill="'.$c3.'" opacity=".8"/>';
            }),
            FormeAssiette::CremeBrulee => '<circle cx="100" cy="100" r="50" fill="'.$c1.'"/>'.$this->repeter(9, function () use ($c2): string {
                [$x, $y] = $this->dansCercle(34);

                return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(6 + $this->hasard() * 8).'" ry="'.self::n(4 + $this->hasard() * 5).'" fill="'.$c2.'" opacity=".55"/>';
            }).'<path d="M78 84l10 8m14-12 6 10" stroke="'.$c3.'" stroke-width="2" opacity=".7"/>',
            FormeAssiette::Pot => '<circle cx="100" cy="100" r="40" fill="'.$c2.'"/><circle cx="100" cy="100" r="34" fill="'.$c1.'"/>'
                .($c3 !== $c1 ? '<path d="M84 100c6-10 26-12 32 0" stroke="'.$c3.'" stroke-width="4" fill="none" stroke-linecap="round" opacity=".8"/>' : '')
                .'<rect x="118" y="112" width="40" height="9" rx="4.5" fill="#C9CCC6" transform="rotate(35 118 112)"/><ellipse cx="116" cy="108" rx="10" ry="7" fill="#D8DBD5" transform="rotate(35 116 108)"/>',
            FormeAssiette::Mijote => '<circle cx="100" cy="100" r="56" fill="'.$c2.'"/>'.$this->repeter(9, function () use ($c1, $d1): string {
                [$x, $y] = $this->dansCercle(36);

                return '<rect x="'.self::n($x - 9).'" y="'.self::n($y - 7).'" width="'.self::n(14 + $this->hasard() * 8).'" height="'.self::n(12 + $this->hasard() * 6).'" rx="5" fill="'.($this->hasard() > 0.5 ? $c1 : $d1).'" transform="rotate('.round($this->hasard() * 90).' '.self::n($x).' '.self::n($y).')"/>';
            }).$this->repeter(6, function () use ($c3): string {
                [$x, $y] = $this->dansCercle(40);

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(4 + $this->hasard() * 2).'" fill="'.$c3.'"/>';
            }).$this->herbes(6, 40, $c3),
            FormeAssiette::Rapee => $this->rapee($c1, $c2, $c3),
            FormeAssiette::Salade => $this->salade($c1, $c2, $c3),
            FormeAssiette::Graine => $this->tache(100, 102, 46, $c1).$this->repeter(110, function () use ($c2, $d1): string {
                [$x, $y] = $this->dansCercle(44);

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="'.self::n(1.1 + $this->hasard() * 1.2).'" fill="'.($this->hasard() > 0.5 ? $c2 : $d1).'"/>';
            }).$this->herbes(14, 38, $c3),
            FormeAssiette::Puree => $this->tache(100, 100, 46, $c1, 0.12).'<path d="M70 96c14-14 46-14 60 2M76 112c12-8 34-8 48 0" fill="none" stroke="'.$d1.'" stroke-width="2.5" opacity=".35" stroke-linecap="round"/><rect x="92" y="92" width="14" height="12" rx="2" fill="#F7E7A8" transform="rotate(14 99 98)"/>'.$this->herbes(5, 30, $c3),
            FormeAssiette::Pates => $this->tache(100, 102, 44, $d1, 0.1).$this->repeter(34, function () use ($c1, $c2): string {
                [$x, $y] = $this->dansCercle(40);
                $a = $this->hasard() * 6.28;

                return '<path d="M'.self::n($x).' '.self::n($y).'q'.self::n(cos($a) * 14).' '.self::n(sin($a) * 14).' '.self::n(cos($a + 1) * 24).' '.self::n(sin($a + 1) * 10).'" stroke="'.($this->hasard() > 0.5 ? $c1 : $c2).'" stroke-width="5" fill="none" stroke-linecap="round"/>';
            }).$this->herbes(6, 30, $c3),
            FormeAssiette::Frites => $this->repeter(24, function () use ($c1, $c2, $d1): string {
                [$x, $y] = $this->dansCercle(40);

                return '<rect x="'.self::n($x - 14).'" y="'.self::n($y - 3.5).'" width="'.self::n(24 + $this->hasard() * 10).'" height="7" rx="2.5" fill="'.($this->hasard() > 0.4 ? $c1 : $c2).'" stroke="'.$d1.'" stroke-width=".8" transform="rotate('.self::n($this->hasard() * 180).' '.self::n($x).' '.self::n($y).')"/>';
            }),
            FormeAssiette::LegumeLong => $this->repeter(30, function () use ($c1, $c2): string {
                [$x, $y] = $this->dansCercle(38);

                return '<rect x="'.self::n($x - 16).'" y="'.self::n($y - 2.5).'" width="32" height="5" rx="2.5" fill="'.($this->hasard() > 0.4 ? $c1 : $c2).'" transform="rotate('.self::n(20 + $this->hasard() * 40).' '.self::n($x).' '.self::n($y).')"/>';
            }).$this->repeter(10, function () use ($c3): string {
                [$x, $y] = $this->dansCercle(36);

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="2.4" fill="'.$c3.'"/>';
            }),
            FormeAssiette::LegumeRond => $this->repeter(60, function () use ($c1, $c2, $d1): string {
                [$x, $y] = $this->dansCercle(42);

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="4.2" fill="'.($this->hasard() > 0.4 ? $c1 : $c2).'" stroke="'.$d1.'" stroke-width=".8"/>';
            }).$this->herbes(8, 40, $c3),
            FormeAssiette::LegumeMix => $this->repeter(36, function (int $i) use ($c1, $c2, $c3): string {
                [$x, $y] = $this->dansCercle(44);
                $c = [$c1, $c2, $c3][$i % 3];
                $bord = self::nuancer($c, -0.25);

                return 1 === $i % 2
                    ? '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="6" fill="'.$c.'" stroke="'.$bord.'"/>'
                    : '<rect x="'.self::n($x - 7).'" y="'.self::n($y - 5).'" width="13" height="10" rx="3" fill="'.$c.'" stroke="'.$bord.'" transform="rotate('.self::n($this->hasard() * 90).' '.self::n($x).' '.self::n($y).')"/>';
            }),
            FormeAssiette::Poisson => '<ellipse cx="100" cy="112" rx="58" ry="30" fill="'.$c2.'" opacity=".9"/><path d="M48 98c16-24 74-30 104-6 4 4 2 10-2 12-30 18-82 18-100 4-4-3-4-7-2-10Z" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="1.5"/><path d="M70 92c4 10 4 16 0 24M92 88c4 12 4 20 0 30M114 88c4 12 4 20 0 30" stroke="'.$d1.'" stroke-width="1.5" fill="none" opacity=".45"/><circle cx="140" cy="72" r="15" fill="'.$c3.'"/><circle cx="140" cy="72" r="11" fill="'.self::nuancer($c3, 0.45).'"/><path d="M140 61v22M129 72h22M132 64l16 16M148 64l-16 16" stroke="'.$c3.'" stroke-width="1.2"/>'.$this->herbes(6, 46, $c3),
            FormeAssiette::Viande => '<ellipse cx="104" cy="116" rx="50" ry="22" fill="'.$c2.'" opacity=".8"/>'.$this->repeter(3, static fn (int $i): string => '<ellipse cx="'.(78 + $i * 22).'" cy="'.(96 + $i * 4).'" rx="28" ry="22" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="3"/><path d="M'.(64 + $i * 22).' '.(92 + $i * 4).'l26-6" stroke="'.$d1.'" stroke-width="2" opacity=".4"/>').$this->herbes(5, 40, $c3),
            FormeAssiette::Volaille => '<ellipse cx="104" cy="114" rx="52" ry="26" fill="'.$c2.'" opacity=".55"/><path d="M60 110c-6-30 30-52 58-40 26 10 30 40 6 52-18 9-56 6-64-12Z" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="2"/><path d="M120 120l24 20" stroke="#F3E8D2" stroke-width="9" stroke-linecap="round"/><circle cx="148" cy="143" r="6" fill="#F3E8D2"/>'.$this->repeter(8, function () use ($d1): string {
                [$x, $y] = $this->dansCercle(22);

                return '<ellipse cx="'.self::n($x - 8).'" cy="'.self::n($y - 4).'" rx="5" ry="3" fill="'.$d1.'" opacity=".5"/>';
            }).'<path d="M62 70l18 8m-14-2 4-6m2 10 4-6" stroke="'.$c3.'" stroke-width="2" stroke-linecap="round"/>',
            FormeAssiette::Boulettes => '<ellipse cx="128" cy="118" rx="26" ry="18" fill="'.$c2.'"/>'.$this->herbes(6, 14, $c3, 28).$this->repeter(5, static function (int $i) use ($c1, $d1, $l1): string {
                $a = $i * 1.25;
                $x = 88 + cos($a) * 24;
                $y = 92 + sin($a) * 22;

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="15" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="2"/><circle cx="'.self::n($x - 4).'" cy="'.self::n($y - 5).'" r="5" fill="'.$l1.'" opacity=".45"/>';
            }),
            FormeAssiette::Gratin => '<rect x="46" y="58" width="108" height="84" rx="16" fill="#8A6A52"/><rect x="52" y="64" width="96" height="72" rx="11" fill="'.$c1.'"/>'.$this->repeter(18, function () use ($c3, $d1): string {
                $x = 60 + $this->hasard() * 80;
                $y = 70 + $this->hasard() * 60;

                return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="'.self::n(3 + $this->hasard() * 6).'" ry="'.self::n(2 + $this->hasard() * 4).'" fill="'.($this->hasard() > 0.5 ? $c3 : $d1).'" opacity=".75"/>';
            }),
            FormeAssiette::Tarte, FormeAssiette::TarteSalee => '<path d="M100 100 L156 76 A60 60 0 0 1 152 132 Z" fill="'.$c2.'" stroke="'.$c3.'" stroke-width="3"/><path d="M100 100 L60 58 A58 58 0 0 1 154 74Z" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="5" stroke-linejoin="round"/>'
                .(FormeAssiette::Tarte === $forme
                    ? $this->repeter(5, static fn (int $i): string => '<path d="M'.(76 + $i * 13).' '.(66 - $i * 2).'q8 8 4 20" stroke="'.$c3.'" stroke-width="3" fill="none" opacity=".7"/>')
                    : $this->repeter(10, function () use ($c3): string {
                        return '<rect x="'.self::n(84 + $this->hasard() * 50).'" y="'.self::n(66 + $this->hasard() * 22).'" width="6" height="4" rx="1" fill="'.$c3.'"/>';
                    }))
                .'<path d="M60 128c10 6 26 6 34 0" stroke="#6F8A3C" stroke-width="3" fill="none"/>',
            FormeAssiette::Gateau => '<rect x="64" y="64" width="72" height="72" rx="6" fill="'.$c1.'" transform="rotate(-8 100 100)"/><rect x="70" y="70" width="60" height="60" rx="4" fill="'.$c2.'" transform="rotate(-8 100 100)" opacity=".8"/><path d="M120 138c14 4 24 2 30-6" stroke="'.$c3.'" stroke-width="5" stroke-linecap="round" fill="none" opacity=".9"/>'.$this->repeter(12, function () use ($c3): string {
                [$x, $y] = $this->dansCercle(24);

                return '<circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="1.4" fill="'.$c3.'" opacity=".8"/>';
            }),
            FormeAssiette::Fromage => '<path d="M58 128 L144 70 L150 128 Z" fill="'.$c1.'" stroke="'.$c2.'" stroke-width="6" stroke-linejoin="round"/><path d="M144 70 L150 128" stroke="'.$c3.'" stroke-width="7"/>'.self::FEUILLE_FROMAGE,
            FormeAssiette::FromageRond => '<circle cx="96" cy="100" r="40" fill="'.$c2.'"/><path d="M96 100 L136 100 A40 40 0 0 1 116 134 Z" fill="'.$c1.'"/><circle cx="96" cy="100" r="40" fill="none" stroke="'.$c3.'" stroke-width="2" opacity=".5"/>'.$this->repeter(16, function () use ($c3): string {
                [$x, $y] = $this->dansCercle(30);

                return '<circle cx="'.self::n($x - 4).'" cy="'.self::n($y).'" r="1.5" fill="'.$c3.'" opacity=".4"/>';
            }).self::FEUILLE_FROMAGE,
            FormeAssiette::FruitAgrume, FormeAssiette::FruitPomme, FormeAssiette::FruitPoire => $this->fruits($forme, $c1, $c2, $c3, $d1, $l1),
            FormeAssiette::SaladeFruits => '<circle cx="100" cy="100" r="50" fill="#F6E7C6"/>'.$this->repeter(26, function (int $i) use ($c1, $c2, $c3): string {
                [$x, $y] = $this->dansCercle(40);
                $c = [$c1, $c2, $c3, '#F2C94C'][$i % 4];

                return '<rect x="'.self::n($x - 6).'" y="'.self::n($y - 6).'" width="12" height="12" rx="3.5" fill="'.$c.'" transform="rotate('.self::n($this->hasard() * 90).' '.self::n($x).' '.self::n($y).')"/>';
            }).'<ellipse cx="118" cy="80" rx="7" ry="3.5" fill="#4E8A3E" transform="rotate(-30 118 80)"/>',
            FormeAssiette::Oeuf => $this->repeter(3, static function (int $i) use ($c1, $c2): string {
                $a = $i * 2.09 + 0.4;
                $x = 100 + cos($a) * 26;
                $y = 100 + sin($a) * 26;

                return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="22" ry="16" fill="'.$c1.'" stroke="#E6DCC8" stroke-width="1.5" transform="rotate('.self::n($a * 57).' '.self::n($x).' '.self::n($y).')"/><circle cx="'.self::n($x).'" cy="'.self::n($y).'" r="9" fill="'.$c2.'"/>';
            }).$this->herbes(10, 44, $c3),
            FormeAssiette::Omelette => '<path d="M48 112c0-30 30-44 58-42 30 2 48 20 46 40-2 18-28 28-56 26-28-2-48-10-48-24Z" fill="'.$c1.'" stroke="'.$c2.'" stroke-width="3"/><path d="M64 104c20 6 50 6 74 0" stroke="'.$c2.'" stroke-width="2" fill="none" opacity=".6"/>'.$this->herbes(16, 34, $c3),
            FormeAssiette::Terrine => $this->repeter(2, static fn (int $i): string => '<rect x="'.(56 + $i * 26).'" y="'.(66 + $i * 6).'" width="56" height="44" rx="5" fill="'.$c1.'" stroke="'.$c2.'" stroke-width="3" transform="rotate(-12 100 100)"/>')
                .$this->repeter(20, function () use ($c2): string {
                    return '<circle cx="'.self::n(70 + $this->hasard() * 60).'" cy="'.self::n(74 + $this->hasard() * 36).'" r="1.6" fill="'.$c2.'"/>';
                })
                .$this->repeter(3, static fn (int $i): string => '<ellipse cx="'.(78 + $i * 22).'" cy="136" rx="9" ry="4.5" fill="'.$c3.'" transform="rotate('.($i * 25 - 20).' '.(78 + $i * 22).' 136)"/>'),
        };

        $assiette = $forme->estUnBol()
            ? '<circle cx="104" cy="108" r="84" fill="#000" opacity=".07"/><circle cx="100" cy="100" r="84" fill="#FBF8F1"/><circle cx="100" cy="100" r="84" fill="none" stroke="#E3DACB" stroke-width="1.5"/><circle cx="100" cy="100" r="64" fill="#F1EBDD"/>'
            : '<circle cx="104" cy="108" r="90" fill="#000" opacity=".07"/><circle cx="100" cy="100" r="90" fill="#FBF8F1"/><circle cx="100" cy="100" r="90" fill="none" stroke="#E3DACB" stroke-width="1.5"/><circle cx="100" cy="100" r="66" fill="none" stroke="#ECE4D4" stroke-width="1.5"/>';

        return '<svg class="plate" viewBox="0 0 200 200" role="img" aria-label="'.htmlspecialchars($libelle, \ENT_QUOTES | \ENT_HTML5).'">'.$assiette.$g.'</svg>';
    }

    private const string FEUILLE_FROMAGE = '<path d="M120 148c8-4 18-4 24 2" stroke="#6F8A3C" stroke-width="3" fill="none" stroke-linecap="round"/>';

    private function salade(string $c1, string $c2, string $c3): string
    {
        $svg = $this->tache(100, 102, 44, self::nuancer($c1, 0.15));
        $svg .= $this->repeter(22, function () use ($c1, $c2): string {
            [$x, $y] = $this->dansCercle(42);
            $a = self::n($this->hasard() * 180);

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="12" ry="6" fill="'.($this->hasard() > 0.5 ? $c1 : $c2).'" transform="rotate('.$a.' '.self::n($x).' '.self::n($y).')"/>';
        });

        return $svg.$this->herbes(10, 40, $c3);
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

        // Brin de persil : tige et trois folioles dentelées.
        [$x, $y] = $this->dansCercle(6);
        $x = self::n($x + 3);
        $y = self::n($y - 6);
        $nervure = self::nuancer($c3, 0.35);
        $foliole = '<path d="M0 0C-4-2-7-6-5-10L-3-9-3-13-1-11 0-15 1-11 3-13 3-9 5-10C7-6 4-2 0 0Z" fill="'.$c3.'"/><path d="M0 0V-10" stroke="'.$nervure.'" stroke-width=".7"/>';

        return $svg.'<g transform="translate('.$x.' '.$y.') rotate('.self::n(-20 + $this->hasard() * 40).') scale(1.25)"><path d="M0 0q-3 8-2 15" stroke="'.$c3.'" stroke-width="1.4" fill="none" stroke-linecap="round"/>'
            .'<g transform="rotate(-62)">'.$foliole.'</g><g transform="rotate(58)">'.$foliole.'</g><g transform="translate(0 -1)">'.$foliole.'</g></g>';
    }

    private function fruits(FormeAssiette $forme, string $c1, string $c2, string $c3, string $d1, string $l1): string
    {
        $agrume = FormeAssiette::FruitAgrume === $forme;
        $svg = $this->repeter($agrume ? 3 : 1, static function (int $i) use ($agrume, $c1, $c3, $d1, $l1): string {
            $x = $agrume ? [78, 122, 100][$i] : 100;
            $y = $agrume ? [88, 92, 126][$i] : 102;
            $r = $agrume ? 22 : 40;
            $fx = $x + $r * 0.3;
            $fy = $y - $r * 0.95;

            return '<circle cx="'.$x.'" cy="'.$y.'" r="'.$r.'" fill="'.$c1.'" stroke="'.$d1.'" stroke-width="2"/>'
                .'<ellipse cx="'.self::n($x - $r * 0.35).'" cy="'.self::n($y - $r * 0.38).'" rx="'.self::n($r * 0.3).'" ry="'.self::n($r * 0.18).'" fill="'.$l1.'" opacity=".7"/>'
                .'<ellipse cx="'.self::n($fx).'" cy="'.self::n($fy).'" rx="9" ry="4.5" fill="'.$c3.'" transform="rotate(-30 '.self::n($fx).' '.self::n($fy).')"/>';
        });

        return $svg.(FormeAssiette::FruitPoire === $forme ? '<ellipse cx="100" cy="132" rx="46" ry="14" fill="'.$c2.'" opacity=".5"/>' : '');
    }

    /** Petites feuilles d'herbes éparpillées ; $decalageX déplace le semis (garniture des boulettes). */
    private function herbes(int $nombre, float $rayon, string $couleur, float $decalageX = 0): string
    {
        return $this->repeter($nombre, function () use ($rayon, $couleur, $decalageX): string {
            [$x, $y] = $this->dansCercle($rayon);
            $x += $decalageX;

            return '<ellipse cx="'.self::n($x).'" cy="'.self::n($y).'" rx="2.6" ry="1.3" fill="'.$couleur.'" transform="rotate('.round($this->hasard() * 180).' '.self::n($x).' '.self::n($y).')"/>';
        });
    }

    /** Forme irrégulière (tas de purée, de graines…). */
    private function tache(float $cx, float $cy, float $rayon, string $couleur, float $irregularite = 0.18): string
    {
        $chemin = '';
        for ($i = 0; $i <= 9; ++$i) {
            $angle = ($i / 9) * 6.283;
            $r = $rayon * (1 - $irregularite / 2 + $this->hasard() * $irregularite);
            $chemin .= (0 === $i ? 'M' : 'L').self::n($cx + cos($angle) * $r).' '.self::n($cy + sin($angle) * $r);
        }

        return '<path d="'.$chemin.'Z" fill="'.$couleur.'" stroke="'.$couleur.'" stroke-width="8" stroke-linejoin="round"/>';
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

    private static function n(float $nombre): string
    {
        return rtrim(rtrim(number_format($nombre, 1, '.', ''), '0'), '.');
    }
}
