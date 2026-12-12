<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig\Composants;

use App\Entity\Periode;
use App\Twig\Composants\GraphiqueSemaines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Graphique des repas servis (F5.4) : échelle « ronde », barres empilées par période, semaine en cours. */
final class GraphiqueSemainesTest extends TestCase
{
    /**
     * @return iterable<string, array{int, array{int, int}}>
     */
    public static function maximums(): iterable
    {
        yield 'aucun repas' => [0, [1, 4]];
        yield 'un repas' => [1, [1, 2]];
        yield 'trois repas' => [3, [1, 4]];
        yield 'quarante' => [40, [20, 60]];
        yield 'mille deux cents' => [1234, [500, 1500]];
    }

    /**
     * @param array{int, int} $attendu pas et haut de l'axe
     */
    #[DataProvider('maximums')]
    public function testLEchelle(int $maximum, array $attendu): void
    {
        $graphique = new GraphiqueSemaines();
        $graphique->maximum = $maximum;

        self::assertSame($attendu, $graphique->echelle());
        $graduations = $graphique->getGraduations();
        self::assertSame(0, $graduations[0]['valeur']);
        self::assertSame((float) $graphique->getBas(), $graduations[0]['y'], 'Zéro en bas de l\'axe.');
        self::assertSame((float) $graphique->getHaut(), end($graduations)['y'], 'Le haut de l\'axe en haut du dessin.');
    }

    public function testLesBarresSontEmpileesParPeriode(): void
    {
        $dejeuner = $this->periode(1);
        $diner = $this->periode(2);
        $graphique = new GraphiqueSemaines();
        $graphique->periodes = [$dejeuner, $diner];
        $graphique->maximum = 3;
        $graphique->semaines = [
            ['lundi' => new \DateTimeImmutable('2026-12-07'), 'parPeriode' => [], 'total' => 0, 'enCours' => false],
            ['lundi' => new \DateTimeImmutable('2026-12-14'), 'parPeriode' => [2 => 1, 1 => 2], 'total' => 3, 'enCours' => true],
        ];

        [$passee, $courante] = $graphique->getColonnes();

        self::assertSame([], $passee['segments'], 'Semaine sans repas : pas de barre.');
        self::assertTrue($passee['impaire'], 'Une semaine sur deux, en partant de la semaine en cours, peut être masquée sur mobile.');
        self::assertFalse($courante['impaire']);
        self::assertTrue($courante['enCours']);
        self::assertSame([0, 1], array_column($courante['segments'], 'serie'), 'Déjeuner en bas, dîner au-dessus, dans l\'ordre des périodes.');
        // Axe de 0 à 4 de y = 232 à y = 24 (208 px) : 52 px par repas.
        self::assertSame([[128.0, 104.0], [76.0, 52.0]], array_map(static fn (array $s): array => [$s['y'], $s['hauteur']], $courante['segments']));
        self::assertSame(76.0, $courante['sommet']);
        self::assertGreaterThan($passee['x'], $courante['x']);
    }

    public function testLesCouleursSeRepetentAuDelaDeQuatrePeriodes(): void
    {
        self::assertSame([0, 1, 2, 3, 0], array_map((new GraphiqueSemaines())->serie(...), range(0, 4)));
    }

    private function periode(int $id): Periode
    {
        $periode = new Periode();
        new \ReflectionProperty(Periode::class, 'id')->setValue($periode, $id);

        return $periode;
    }
}
