<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Service\AccueilClient;
use PHPUnit\Framework\TestCase;

/** Accueil client (F4.1) : salutation selon l'heure de Paris, ordre des plats choisis, illustration du prochain repas. */
final class AccueilClientTest extends TestCase
{
    public function testLaSalutationChangeA18HeuresDeParis(): void
    {
        $paris = new \DateTimeZone('Europe/Paris');

        self::assertSame('bonjour', AccueilClient::salutation(new \DateTimeImmutable('2026-12-17 00:00', $paris)));
        self::assertSame('bonjour', AccueilClient::salutation(new \DateTimeImmutable('2026-12-17 17:59:59', $paris)));
        self::assertSame('bonsoir', AccueilClient::salutation(new \DateTimeImmutable('2026-12-17 18:00', $paris)));
        self::assertSame('bonsoir', AccueilClient::salutation(new \DateTimeImmutable('2026-12-17 23:59', $paris)));
        self::assertSame('bonsoir', AccueilClient::salutation(new \DateTimeImmutable('2026-12-17 17:30', new \DateTimeZone('UTC'))), '17 h 30 UTC = 18 h 30 à Paris.');
    }

    public function testLesPlatsChoisisSuiventLOrdreDeLaCompositionEtLePlatDuJourIllustre(): void
    {
        $entrees = new CategoriePlat()->setLibelle('Entrées')->setPosition(1);
        $plats = new CategoriePlat()->setLibelle('Plats')->setPosition(2);
        $desserts = new CategoriePlat()->setLibelle('Desserts')->setPosition(3);
        $repas = new Repas();
        $tarte = $repas->proposerPlat(new Plat()->setLibelle('Tarte')->setCategorie($desserts), 1);
        $gratin = $repas->proposerPlat(new Plat()->setLibelle('Gratin')->setCategorie($plats), 2);
        $poisson = $repas->proposerPlat(new Plat()->setLibelle('Poisson')->setCategorie($plats), 1);
        $soupe = $repas->proposerPlat(new Plat()->setLibelle('Soupe')->setCategorie($entrees), 1);

        $ordonnes = AccueilClient::ordonner([$tarte, $gratin, $poisson, $soupe]);

        self::assertSame(['Soupe', 'Poisson', 'Gratin', 'Tarte'], array_map(static fn ($p): string => (string) $p->getPlat()->getLibelle(), $ordonnes));
        self::assertSame('Soupe', AccueilClient::illustration($ordonnes)?->getLibelle(), 'Sans plat du jour choisi : le premier plat.');
        $repas->designerPlatDuJour($gratin);
        self::assertSame('Gratin', AccueilClient::illustration($ordonnes)->getLibelle(), 'Le plat du jour, s\'il est choisi.');
        self::assertNull(AccueilClient::illustration([]));
    }
}
