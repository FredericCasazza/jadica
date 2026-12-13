<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Illustration;

use App\Enum\FormeAssiette;
use App\Service\Illustration\GenerateurAssiette;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GenerateurAssietteTest extends TestCase
{
    private const array COULEURS = ['#E58B3A', '#F7E3C6', '#6F8A3C'];

    /** @return iterable<string, array{FormeAssiette}> */
    public static function formes(): iterable
    {
        foreach (FormeAssiette::cases() as $forme) {
            yield $forme->value => [$forme];
        }
    }

    #[DataProvider('formes')]
    public function testChaqueFormeDonneUnSvgValide(FormeAssiette $forme): void
    {
        $svg = (new GenerateurAssiette())->dessiner($forme, self::COULEURS, 'Plat', 'Plat');

        $document = simplexml_load_string($svg);
        self::assertNotFalse($document, 'Le SVG doit être un XML bien formé.');
        self::assertSame('svg', $document->getName());
        self::assertSame('Plat', (string) $document['aria-label']);
        self::assertStringNotContainsString('NAN', $svg);
    }

    public function testUneMemeGraineDonneToujoursLeMemeDessin(): void
    {
        $premier = (new GenerateurAssiette())->dessiner(FormeAssiette::Salade, self::COULEURS, 'Salade verte', 'Salade verte');
        $second = (new GenerateurAssiette())->dessiner(FormeAssiette::Salade, self::COULEURS, 'Salade verte', 'Salade verte');

        self::assertSame($premier, $second);
    }

    public function testDeuxGrainesDifferentesDonnentDeuxDessins(): void
    {
        $generateur = new GenerateurAssiette();

        self::assertNotSame(
            $generateur->dessiner(FormeAssiette::Salade, self::COULEURS, 'Salade verte', 'Salade'),
            $generateur->dessiner(FormeAssiette::Salade, self::COULEURS, 'Salade composée', 'Salade'),
        );
    }

    public function testLeLibelleEstEchappe(): void
    {
        $svg = (new GenerateurAssiette())->dessiner(FormeAssiette::Soupe, self::COULEURS, 'x', 'Soupe "maison" <b>');

        self::assertStringContainsString('aria-label="Soupe &quot;maison&quot; &lt;b&gt;"', $svg);
    }

    public function testUneCouleurInvalideEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new GenerateurAssiette())->dessiner(FormeAssiette::Soupe, ['red', '#F7E3C6', '#6F8A3C'], 'x', 'Soupe');
    }

    public function testLesBolsSontServisDansUneAssietteCreuse(): void
    {
        self::assertTrue(FormeAssiette::Soupe->estUnBol());
        self::assertFalse(FormeAssiette::Poisson->estUnBol());
        self::assertStringContainsString('r="64" fill="#F1EBDD"', (new GenerateurAssiette())->dessiner(FormeAssiette::Soupe, self::COULEURS, 'x', 'Soupe'));
    }

    public function testSansFormeLAssietteNeutreEstLaMemeQuellesQueSoientLesCouleurs(): void
    {
        $generateur = new GenerateurAssiette();
        $neutre = $generateur->dessiner(null, self::COULEURS, 'Plat', 'Plat');

        self::assertStringStartsWith('<svg', $neutre);
        self::assertStringContainsString('fill="#9EA6AE"', $neutre);
        self::assertSame($neutre, $generateur->dessiner(null, ['#112233', '#445566', '#778899'], 'Plat', 'Plat'));
    }
}
