<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\Composants\CompteARebours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Texte du compte à rebours (F4.1), le même que celui du contrôleur Stimulus « compte-a-rebours ». */
final class CompteAReboursTest extends TestCase
{
    private const array FORMATS = [
        'jours' => 'dans %j% j %h% h',
        'heures' => 'dans %h% h %m% min',
        'minutes' => 'dans %m% min %s% s',
        'clos' => 'Clos',
    ];

    /** @return iterable<string, array{int, string}> */
    public static function cas(): iterable
    {
        yield 'passé' => [-30, 'Clos'];
        yield 'à zéro' => [0, 'Clos'];
        yield 'une seconde' => [1, 'dans 0 min 1 s'];
        yield 'moins d\'une heure' => [59 * 60 + 59, 'dans 59 min 59 s'];
        yield 'une heure' => [3600, 'dans 1 h 0 min'];
        yield 'moins d\'un jour' => [23 * 3600 + 12 * 60 + 40, 'dans 23 h 12 min'];
        yield 'un jour' => [86400, 'dans 1 j 0 h'];
        yield 'plusieurs jours' => [2 * 86400 + 4 * 3600 + 59 * 60, 'dans 2 j 4 h'];
    }

    #[DataProvider('cas')]
    public function testLeTexte(int $secondes, string $attendu): void
    {
        self::assertSame($attendu, CompteARebours::formater($secondes, self::FORMATS));
    }
}
