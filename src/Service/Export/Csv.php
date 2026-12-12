<?php

declare(strict_types=1);

namespace App\Service\Export;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fichier CSV lisible par Excel (F5.3) : UTF-8 avec BOM (accents), séparateur point-virgule, guillemets doublés, fins de
 * ligne CRLF.
 *
 * Une cellule de texte qui commence par =, +, -, @, une tabulation ou un retour chariot est précédée d'une apostrophe :
 * sans cela, Excel l'exécuterait comme une formule (remarque ou nom saisis par un convive, injection de formule).
 */
final class Csv
{
    public const string BOM = "\u{FEFF}";

    /**
     * @param iterable<list<string|int|null>> $lignes
     */
    public static function ecrire(iterable $lignes): string
    {
        $flux = fopen('php://temp', 'r+');
        \assert(false !== $flux);
        foreach ($lignes as $ligne) {
            fputcsv($flux, array_map(self::cellule(...), $ligne), ';', '"', '', "\r\n");
        }
        rewind($flux);
        $contenu = (string) stream_get_contents($flux);
        fclose($flux);

        return self::BOM.$contenu;
    }

    /**
     * Réponse qui fait télécharger ce fichier.
     *
     * @param iterable<list<string|int|null>> $lignes
     */
    public static function reponse(iterable $lignes, string $nomFichier): Response
    {
        return new Response(self::ecrire($lignes), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nomFichier),
        ]);
    }

    private static function cellule(string|int|null $valeur): string
    {
        if (\is_int($valeur)) {
            return (string) $valeur;
        }
        $texte = (string) $valeur;

        return '' !== $texte && str_contains("=+-@\t\r", $texte[0]) ? "'".$texte : $texte;
    }
}
