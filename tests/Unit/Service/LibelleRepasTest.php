<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Periode;
use App\Entity\Repas;
use App\Service\LibelleRepas;
use PHPUnit\Framework\TestCase;

/**
 * Libellé d'un repas dans les messages, notifications et e-mails (F4.4, F4.6), en français, à l'heure de Paris.
 */
final class LibelleRepasTest extends TestCase
{
    public function testLeJourEtLeRepas(): void
    {
        $repas = (new Repas())
            ->setDate(new \DateTimeImmutable('2026-12-18', new \DateTimeZone('Europe/Paris')))
            ->setPeriode((new Periode())->setLibelle('Déjeuner'));

        self::assertSame('vendredi 18 décembre', LibelleRepas::jour($repas));
        self::assertSame('vendredi 18 décembre · Déjeuner', LibelleRepas::de($repas));
    }

    public function testUnRepasSansDateEstUneErreur(): void
    {
        $this->expectException(\LogicException::class);

        LibelleRepas::jour(new Repas());
    }
}
