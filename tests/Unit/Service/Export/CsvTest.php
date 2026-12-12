<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Export;

use App\Service\Export\Csv;
use PHPUnit\Framework\TestCase;

/** Fichier CSV pour Excel (F5.3, critère : s'ouvre avec les accents) : BOM, point-virgule, CRLF, formules neutralisées. */
final class CsvTest extends TestCase
{
    public function testUnFichierUtf8AvecBomPointVirguleEtCrlf(): void
    {
        $csv = Csv::ecrire([['N°', 'Établissement', 'Remarque'], [9006, 'Caserne Magnan', null]]);

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv, 'BOM UTF-8 : Excel lit les accents.');
        self::assertSame("\u{FEFF}N°;Établissement;Remarque\r\n9006;\"Caserne Magnan\";\r\n", $csv);
    }

    public function testLesGuillemetsPointsVirgulesEtRetoursALaLigneSontEchappes(): void
    {
        $csv = Csv::ecrire([['Il a dit « oui » ; "vraiment"', "Deux\nlignes", '']]);

        self::assertSame("\u{FEFF}\"Il a dit « oui » ; \"\"vraiment\"\"\";\"Deux\nlignes\";\r\n", $csv);
    }

    public function testUneCelluleQuiRessembleAUneFormuleEstNeutralisee(): void
    {
        $csv = Csv::ecrire([['=1+1', '+33 6', '-sans sel', '@SOMME(A1)', "\tTab", 'Sans sel', -3]]);

        self::assertSame("\u{FEFF}'=1+1;\"'+33 6\";\"'-sans sel\";'@SOMME(A1);\"'\tTab\";\"Sans sel\";-3\r\n", $csv, 'Les nombres ne sont pas touchés.');
    }

    public function testUneLigneVideResteVide(): void
    {
        self::assertSame("\u{FEFF}A\r\n\r\nB\r\n", Csv::ecrire([['A'], [], ['B']]));
    }

    public function testLaReponseFaitTelechargerLeFichier(): void
    {
        $reponse = Csv::reponse([['Plat'], ['Daube']], 'production-2026-12-17.csv');

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('text/csv; charset=UTF-8', $reponse->headers->get('Content-Type'));
        self::assertSame('attachment; filename=production-2026-12-17.csv', $reponse->headers->get('Content-Disposition'));
        self::assertSame("\u{FEFF}Plat\r\nDaube\r\n", $reponse->getContent());
    }
}
