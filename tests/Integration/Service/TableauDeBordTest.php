<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Service\TableauDeBord;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tableau de bord (F5.4), le mercredi 16 décembre 2026 à 9 h (heure de Paris ; semaine du lundi 14) : commandes validées
 * seulement (RG-11), menus retirés écartés (décision de F5.2), périodes suspendues gardées dans l'historique (décision
 * 6), brouillons dont la clôture tombe dans les 24 h (décision 3), échéances dans les 48 h (décision 7), menus de la
 * semaine suivante, demandes en attente, production du jour par période et par établissement (RG-6).
 */
final class TableauDeBordTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private Periode $dejeuner;
    private Periode $diner;
    private Etablissement $magnan;
    private Etablissement $cagnes;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        // Déjeuner à 12 h, clos la veille à 12 h ; dîner à 19 h, clos la veille à 19 h (RG-1).
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->cagnes = EtablissementFactory::createOne(['libelle' => 'Caserne Cagnes']);
    }

    /** Titre, sous-titre et graphique : validées d'un menu publié et proposé, 12 semaines, semaine en cours comprise. */
    public function testLesRepasCommandesEtServisParSemaine(): void
    {
        $lundi = $this->repas('2026-12-14', $this->dejeuner, [$this->magnan, $this->cagnes]);
        $this->commandes($lundi, $this->magnan, 2);
        $this->commandes($lundi, $this->cagnes, 1);
        $this->commandes($this->repas('2026-12-18', $this->diner), $this->magnan, 1);
        $this->commandes($this->repas('2026-12-18', $this->dejeuner), $this->magnan, 2, validee: false);
        CommandeFactory::new()->annulee()->create(['utilisateur' => UtilisateurFactory::new()->client($this->magnan), 'repas' => $lundi]);
        $this->commandes($this->repas('2026-12-17', $this->dejeuner, publie: false), $this->magnan, 4);
        $this->commandes($this->repas('2026-12-15', $this->dejeuner), $this->cagnes, 5); // Repas retiré à Cagnes.
        $this->commandes($this->repas('2026-12-08', $this->dejeuner), $this->magnan, 3);
        $suspendue = PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 3]);
        $this->commandes($this->repas('2026-11-04', $suspendue), $this->magnan, 2);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Brunch', 'position' => 4]);
        $this->commandes($this->repas('2026-09-28', $this->dejeuner), $this->magnan, 1);
        $this->commandes($this->repas('2026-09-27', $this->dejeuner), $this->magnan, 5);

        $tableau = $this->construire();

        self::assertEquals(new \DateTimeImmutable('2026-12-14', new \DateTimeZone('Europe/Paris')), $tableau['lundi']);
        self::assertSame(4, $tableau['commandesSemaine'], 'Lundi (3) et vendredi soir (1) ; ni brouillons, ni annulée, ni menu dépublié, ni repas retiré à l\'établissement de la commande.');
        self::assertSame(3, $tableau['servisSemaineDerniere']);

        $graphique = $tableau['graphique'];
        self::assertSame(['Déjeuner', 'Dîner', 'Goûter'], array_map(static fn (Periode $p): string => (string) $p->getLibelle(), $graphique['periodes']), 'Actives, plus la suspendue qui a des repas servis.');
        self::assertCount(TableauDeBord::SEMAINES, $graphique['semaines']);
        self::assertSame('2026-09-28', $graphique['semaines'][0]['lundi']->format('Y-m-d'), 'Le dimanche 27 septembre est hors des 12 semaines.');
        self::assertSame(1, $graphique['semaines'][0]['total']);
        $courante = $graphique['semaines'][11];
        self::assertTrue($courante['enCours']);
        self::assertFalse($graphique['semaines'][10]['enCours']);
        self::assertSame([(int) $this->dejeuner->getId() => 3, (int) $this->diner->getId() => 1], $this->trie($courante['parPeriode']), 'Semaine en cours : repas à venir compris (décision 5).');
        self::assertSame([(int) $suspendue->getId() => 2], $graphique['semaines'][5]['parPeriode'], 'Semaine du 2 novembre.');
        self::assertSame(4, $graphique['maximum']);
    }

    public function testUnTableauVide(): void
    {
        $tableau = $this->construire();

        self::assertSame(0, $tableau['commandesSemaine']);
        self::assertSame(0, $tableau['servisSemaineDerniere']);
        self::assertSame(0, $tableau['graphique']['maximum']);
        self::assertSame(['nombre' => 0, 'premier' => null], $tableau['brouillons']);
        self::assertSame(0, $tableau['demandes']);
        self::assertSame([], $tableau['echeances']);
        self::assertSame(0, $tableau['production']['couverts']);
        self::assertSame([], $tableau['production']['parEtablissement']);
    }

    /**
     * Décision 3 : brouillons d'un menu en place dont la date limite tombe dans les 24 h, bornes comprises ; ni repas
     * dépublié, ni repas retiré à l'établissement de la commande, ni période suspendue (décision de F5.2).
     */
    public function testLesBrouillonsDontLaClotureApproche(): void
    {
        $this->commandes($this->repas('2026-12-17', $this->dejeuner), $this->magnan, 2, validee: false); // Clos à 12 h aujourd'hui.
        $this->commandes($this->repas('2026-12-17', $this->dejeuner, [$this->cagnes]), $this->cagnes, 1); // Validé.
        $jeudiSoir = $this->repas('2026-12-17', $this->diner);
        $this->commandes($jeudiSoir, $this->magnan, 1, validee: false); // Clos à 19 h aujourd'hui.
        $this->commandes($jeudiSoir, $this->cagnes, 1, validee: false); // Repas retiré à Cagnes : menu retiré.
        $suspendue = PeriodeFactory::new()->inactive()->create(['heureDebut' => new \DateTimeImmutable('15:00'), 'delaiReservation' => 24]);
        $this->commandes($this->repas('2026-12-17', $suspendue), $this->magnan, 1, validee: false); // Période suspendue : menu retiré.
        $this->commandes($this->repas('2026-12-18', $this->dejeuner), $this->magnan, 1, validee: false); // Clos demain à 12 h : 27 h.
        $this->commandes($this->repas('2026-12-16', $this->dejeuner), $this->magnan, 1, validee: false); // Clos hier.
        $this->commandes($this->repas('2026-12-17', $this->dejeuner, [EtablissementFactory::createOne()], publie: false), $this->magnan, 1, validee: false);
        $limite = $this->repas('2026-12-18', PeriodeFactory::createOne(['libelle' => 'Matin', 'heureDebut' => new \DateTimeImmutable('09:00'), 'delaiReservation' => 24, 'position' => 0]));
        $this->commandes($limite, $this->magnan, 1, validee: false); // Clos demain à 9 h : 24 h tout juste.

        $brouillons = $this->construire()['brouillons'];

        self::assertSame(4, $brouillons['nombre'], 'Deux du déjeuner, un du dîner de jeudi, un à 24 h tout juste.');
        self::assertSame('2026-12-17', $brouillons['premier']?->format('Y-m-d'));
    }

    /** Décision 7 : les 5 premières clôtures de repas publiés dans les 48 h, urgentes à moins de 6 h, avec leurs commandes. */
    public function testLesProchainesEcheances(): void
    {
        $jeudiMidi = $this->repas('2026-12-17', $this->dejeuner, [$this->magnan, $this->cagnes]);
        $this->commandes($jeudiMidi, $this->magnan, 2);
        $this->commandes($jeudiMidi, $this->cagnes, 1, validee: false);
        CommandeFactory::new()->annulee()->create(['utilisateur' => UtilisateurFactory::new()->client($this->magnan), 'repas' => $jeudiMidi]);
        $jeudiSoir = $this->repas('2026-12-17', $this->diner);
        $vendrediMidi = $this->repas('2026-12-18', $this->dejeuner);
        $this->repas('2026-12-19', $this->dejeuner); // Clos dans 51 h.
        $this->repas('2026-12-17', $this->dejeuner, [EtablissementFactory::createOne()], publie: false);
        $this->repas('2026-12-17', PeriodeFactory::new()->inactive()->create(['heureDebut' => new \DateTimeImmutable('15:00'), 'delaiReservation' => 24]));
        $this->repas('2026-12-16', $this->diner); // Clos hier soir.

        $echeances = $this->construire()['echeances'];

        self::assertSame([$jeudiMidi->getId(), $jeudiSoir->getId(), $vendrediMidi->getId()], array_map(static fn (array $e): ?int => $e['repas']->getId(), $echeances));
        self::assertSame([180, true, 2, 1], [$echeances[0]['minutes'], $echeances[0]['urgente'], $echeances[0]['validees'], $echeances[0]['brouillons']], 'Clos dans 3 h ; l\'annulée ne compte pas.');
        self::assertSame([600, false, 0, 0], [$echeances[1]['minutes'], $echeances[1]['urgente'], $echeances[1]['validees'], $echeances[1]['brouillons']]);
        self::assertEqualsCanonicalizing(['Caserne Cagnes', 'Caserne Magnan'], array_map(static fn (Etablissement $e): string => (string) $e->getLibelle(), $echeances[0]['repas']->getEtablissements()->toArray()), 'Établissements chargés avec le repas.');

        foreach (range(1, 3) as $rang) {
            $this->repas('2026-12-18', PeriodeFactory::createOne(['heureDebut' => new \DateTimeImmutable(\sprintf('%02d:00', 12 + $rang)), 'delaiReservation' => 24, 'position' => 2 + $rang]));
        }
        self::assertCount(TableauDeBord::ECHEANCES, $this->construire()['echeances'], 'Cinq au plus.');
    }

    /** Menus de la semaine suivante (du lundi 21 au dimanche 27) et demandes client en attente. */
    public function testLesMenusSuivantsEtLesDemandes(): void
    {
        $this->repas('2026-12-21', $this->dejeuner);
        $this->repas('2026-12-27', $this->diner);
        $this->repas('2026-12-23', $this->dejeuner, publie: false);
        $this->repas('2026-12-20', $this->diner, publie: false);
        $this->repas('2026-12-28', $this->dejeuner, publie: false);
        DemandeClientFactory::createMany(2);
        $refusee = DemandeClientFactory::createOne();
        $refusee->refuser(UtilisateurFactory::new()->admin()->create(), null, new \DateTimeImmutable());
        self::getContainer()->get('doctrine')->getManager()->flush();

        $tableau = $this->construire();

        self::assertSame('2026-12-21', $tableau['menusSuivants']['lundi']->format('Y-m-d'));
        self::assertSame(2, $tableau['menusSuivants']['publies']);
        self::assertSame(1, $tableau['menusSuivants']['brouillons']);
        self::assertSame(2, $tableau['demandes']);
    }

    /** Production du jour : couverts de la synthèse (F5.2), par période et par établissement de la commande (RG-6). */
    public function testLaProductionDuJour(): void
    {
        $midi = $this->repas('2026-12-16', $this->dejeuner, [$this->magnan, $this->cagnes]);
        $this->commandes($midi, $this->magnan, 2);
        $this->commandes($midi, $this->cagnes, 1);
        $this->commandes($midi, $this->cagnes, 1, validee: false);
        $this->commandes($this->repas('2026-12-16', $this->diner, [$this->magnan, $this->cagnes]), $this->cagnes, 2);
        $this->commandes($this->repas('2026-12-17', $this->dejeuner), $this->magnan, 5);

        $production = $this->construire()['production'];

        self::assertSame('2026-12-16', $production['jour']->format('Y-m-d'));
        self::assertSame(5, $production['couverts']);
        self::assertSame([['Déjeuner', 3], ['Dîner', 2]], array_map(static fn (array $l): array => [$l['periode']->getLibelle(), $l['couverts']], $production['parPeriode']));
        self::assertSame([['Caserne Cagnes', 3], ['Caserne Magnan', 2]], array_map(static fn (array $l): array => [$l['etablissement']->getLibelle(), $l['couverts']], $production['parEtablissement']), 'Du plus servi au moins servi.');
    }

    /**
     * @return array<string, mixed>
     */
    private function construire(): array
    {
        return self::getContainer()->get(TableauDeBord::class)->construire();
    }

    /**
     * @param list<Etablissement>|null $etablissements
     */
    private function repas(string $date, Periode $periode, ?array $etablissements = null, bool $publie = true): Repas
    {
        return RepasFactory::new()->pour(...($etablissements ?? [$this->magnan]))->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode, 'publie' => $publie]);
    }

    /**
     * @return list<Commande>
     */
    private function commandes(Repas $repas, Etablissement $etablissement, int $nombre, bool $validee = true): array
    {
        $fabrique = $validee ? CommandeFactory::new()->validee() : CommandeFactory::new();

        return array_map(
            static fn (): Commande => $fabrique->create(['utilisateur' => UtilisateurFactory::new()->client($etablissement)->create(), 'repas' => $repas]),
            range(1, $nombre),
        );
    }

    /**
     * @param array<int, int> $valeurs
     *
     * @return array<int, int>
     */
    private function trie(array $valeurs): array
    {
        ksort($valeurs);

        return $valeurs;
    }
}
