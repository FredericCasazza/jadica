<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Enum\StatutCommande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * État d'un créneau de l'accueil client (F4.1) : repas du 17 décembre 2026 à 12 h, date limite le 16 à 12 h (heure de
 * Paris). Ordre : passé, commandé, clos, brouillon, à commander.
 */
final class EtatCreneauTest extends TestCase
{
    /** @return iterable<string, array{string, StatutCommande|null, EtatCreneau}> */
    public static function cas(): iterable
    {
        yield 'ouvert, sans commande' => ['2026-12-15 09:00', null, EtatCreneau::ACommander];
        yield 'ouvert, commande annulée' => ['2026-12-15 09:00', StatutCommande::Annulee, EtatCreneau::ACommander];
        yield 'ouvert, brouillon' => ['2026-12-15 09:00', StatutCommande::Brouillon, EtatCreneau::Brouillon];
        yield 'ouvert, validée' => ['2026-12-15 09:00', StatutCommande::Validee, EtatCreneau::Commande];
        yield 'à l\'instant de la date limite, sans commande' => ['2026-12-16 12:00', null, EtatCreneau::Clos];
        yield 'date limite atteinte, brouillon (RG-11 : non servi)' => ['2026-12-16 12:00', StatutCommande::Brouillon, EtatCreneau::Clos];
        yield 'date limite atteinte, validée' => ['2026-12-17 11:59', StatutCommande::Validee, EtatCreneau::Commande];
        yield 'repas commencé, sans commande' => ['2026-12-17 12:00', null, EtatCreneau::Passe];
        yield 'repas commencé, brouillon' => ['2026-12-17 12:00', StatutCommande::Brouillon, EtatCreneau::Passe];
        yield 'repas commencé, validée' => ['2026-12-18 08:00', StatutCommande::Validee, EtatCreneau::Commande];
    }

    #[DataProvider('cas')]
    public function testLEtatDuCreneau(string $maintenant, ?StatutCommande $statut, EtatCreneau $attendu): void
    {
        $repas = new Repas()
            ->setDate(new \DateTimeImmutable('2026-12-17'))
            ->setPeriode(new Periode()->setHeureDebut(new \DateTimeImmutable('12:00')))
            ->setDateLimite(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));
        $commande = null;
        if (null !== $statut) {
            $commande = new Commande(new Utilisateur()->setEtablissement(new Etablissement()), $repas);
            $commande->setStatut($statut);
        }

        self::assertSame($attendu, EtatCreneau::determiner($repas, $commande, new \DateTimeImmutable($maintenant, new \DateTimeZone('Europe/Paris'))));
    }

    public function testSansRepasPublieLeMenuEstAVenir(): void
    {
        self::assertSame(EtatCreneau::SansMenu, EtatCreneau::determiner(null, null, new \DateTimeImmutable()));
    }
}
