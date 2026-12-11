<?php

declare(strict_types=1);

namespace App\Service;

use App\Kernel;

/**
 * Semaines ISO (lundi à dimanche), heure de Paris : adresses du planning (F3.8) et des menus du client (F4.2),
 * `{annee}-S{semaine}`.
 */
final class SemaineIso
{
    /** Lundi de la semaine ISO, à minuit ; null pour une semaine qui n'existe pas (00, 54, 53 d'une année qui n'en a que 52). */
    public static function lundi(int $annee, int $semaine): ?\DateTimeImmutable
    {
        $lundi = new \DateTimeImmutable('today', new \DateTimeZone(Kernel::FUSEAU))->setISODate($annee, $semaine);

        return $lundi->format('o-W') === \sprintf('%d-%02d', $annee, $semaine) ? $lundi : null;
    }

    /** Lundi, à minuit (heure de Paris), de la semaine qui contient cet instant. */
    public static function lundiDe(\DateTimeImmutable $instant): \DateTimeImmutable
    {
        return $instant->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->setTime(0, 0)->modify('monday this week');
    }

    /**
     * Paramètres de route d'une semaine : ['annee' => 2026, 'semaine' => 51].
     *
     * @return array{annee: int, semaine: int}
     */
    public static function parametres(\DateTimeImmutable $jour): array
    {
        return ['annee' => (int) $jour->format('o'), 'semaine' => (int) $jour->format('W')];
    }

    /** Nombre de semaines entre la semaine de $reference et celle qui commence à $lundi (0 : la même ; -1 : la précédente). */
    public static function ecart(\DateTimeImmutable $lundi, \DateTimeImmutable $reference): int
    {
        return (int) round((self::lundiDe($lundi)->getTimestamp() - self::lundiDe($reference)->getTimestamp()) / (7 * 86400));
    }
}
