<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Enum\StatutCommande;
use App\Form\Donnees\FiltreCommandes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Filtres de la liste des commandes de la gestion (F5.1) : numéro recherché, paramètres d'URL (critère). */
final class FiltreCommandesTest extends TestCase
{
    /** @return iterable<string, array{string|null, int|null}> */
    public static function recherches(): iterable
    {
        yield 'numéro' => ['9006', 9006];
        yield 'dièse' => ['#9006', 9006];
        yield 'n°' => ['N° 9006', 9006];
        yield 'espaces autour' => ['  42 ', 42];
        yield 'nom' => ['Martin', null];
        yield 'chiffres et lettres' => ['9006 Martin', null];
        yield 'vide' => ['   ', null];
        yield 'aucune' => [null, null];
    }

    #[DataProvider('recherches')]
    public function testLeNumeroRecherche(?string $recherche, ?int $numero): void
    {
        $filtre = new FiltreCommandes();
        $filtre->recherche = $recherche;

        self::assertSame($numero, $filtre->getNumeroRecherche());
    }

    public function testLesParametresDUrl(): void
    {
        $filtre = new FiltreCommandes();
        self::assertSame([], $filtre->versParametres());

        $filtre->recherche = ' Martin ';
        $filtre->periode = '3';
        $filtre->etablissement = '16';
        $filtre->statut = StatutCommande::Validee;
        self::assertSame(['q' => 'Martin', 'periode' => '3', 'etablissement' => '16', 'statut' => 'validee'], $filtre->versParametres());
        self::assertSame(['q' => 'Martin', 'periode' => '3', 'etablissement' => '16'], $filtre->versParametres(avecStatut: false));
    }
}
