<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Service\CompositionRepas;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Page de composition d'un repas (F4.3), un mercredi à 9 h (heure de Paris) : repas publié de l'établissement du client
 * seulement (RG-3, D-2), catégories actives dans l'ordre (RG-19), plats choisis et désactivés par la limite (RG-7,
 * décision 3), allergènes signalés (RG-20), plateau, calories, suggestion, clôture proche (moins de 24 h).
 */
final class CompositionRepasTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PARIS = 'Europe/Paris';

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone(self::PARIS)));
    }

    public function testLaPageDUnRepas(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten')]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 3]);
        $entrees = CategoriePlatFactory::new()->obligatoire()->limiteeA(2)->create(['libelle' => 'Entrées', 'position' => 1]);
        $plats = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plats', 'position' => 2]);
        $fromages = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromages', 'position' => 0]);
        $repas = RepasFactory::new()->publie()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Daube', 'categorie' => $plats, 'calories' => 600]),
            PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->create(['libelle' => 'Tarte', 'categorie' => $desserts, 'calories' => 300]),
            PlatFactory::createOne(['libelle' => 'Soupe', 'categorie' => $entrees, 'calories' => 120]),
            PlatFactory::createOne(['libelle' => 'Salade', 'categorie' => $entrees, 'calories' => null]),
            PlatFactory::createOne(['libelle' => 'Pâté', 'categorie' => $entrees]),
            PlatFactory::createOne(['libelle' => 'Brie', 'categorie' => $fromages]),
        )->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);
        $proposes = [];
        foreach ($repas->getPlatsProposes() as $propose) {
            $proposes[$propose->getPlat()->getLibelle()] = $propose;
        }
        $proposes['Salade']->setSuggestionChef(true);
        CommandeFactory::new()->avecPlats($proposes['Soupe'], $proposes['Salade'])->create(['utilisateur' => $client, 'repas' => $repas]);

        $page = $this->page($client, '2026-12-18', $dejeuner);

        self::assertSame($repas->getId(), $page['repas']?->getId());
        self::assertSame(EtatCreneau::Brouillon, $page['etat']);
        self::assertNotNull($page['commande']);
        self::assertFalse($page['annulee']);
        self::assertCount(7, $page['jours']);
        self::assertSame('2026-12-14', $page['lundi']->format('Y-m-d'));
        self::assertSame(['Entrées', 'Plats', 'Desserts'], array_map(static fn (array $g): string => $g['categorie']->getLibelle(), $page['categories']), 'RG-19 : catégories actives, dans l\'ordre.');

        $entreesDuRepas = $page['categories'][0];
        self::assertSame(2, $entreesDuRepas['choisis']);
        self::assertSame(
            [['Soupe', true, false], ['Salade', true, false], ['Pâté', false, true]],
            array_map(static fn (array $p): array => [$p['propose']->getPlat()->getLibelle(), $p['choisi'], $p['desactive']], $entreesDuRepas['plats']),
            'Décision 3 : la limite de deux entrées est atteinte, le pâté est désactivé.',
        );
        self::assertFalse($page['categories'][1]['plats'][0]['desactive'], 'Limite à un plat : le choix remplace, rien n\'est désactivé.');
        self::assertSame(['Gluten'], array_map(static fn ($a): string => $a->getLibelle(), $page['categories'][2]['plats'][0]['signales']), 'RG-20.');

        self::assertSame(
            [['Entrées', ['Soupe', 'Salade']], ['Plats', []]],
            array_map(static fn (array $l): array => [$l['categorie']->getLibelle(), array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $l['plats'])], $page['plateau']),
            'Plateau : les plats choisis, et « À choisir » pour une catégorie obligatoire vide ; pas les desserts facultatifs.',
        );
        self::assertSame(120, $page['calories'], 'Seules les calories connues comptent.');
        self::assertTrue($page['suggestion']);
        self::assertFalse($page['clotureProche'], 'Date limite : jeudi 12 h, dans 27 h.');

        foreach ($page['categories'] as $groupe) {
            foreach ($groupe['plats'] as $plat) {
                $allergenes = $plat['propose']->getPlat()->getAllergenes();
                self::assertTrue(!$allergenes instanceof PersistentCollection || $allergenes->isInitialized(), 'Allergènes chargés en une requête, sans N+1.');
            }
        }
    }

    public function testUnRepasDUnAutreEtablissementOuNonPublieNEstPasMontre(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $client = UtilisateurFactory::new()->client()->create();
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);
        RepasFactory::new()->avecPlats(PlatFactory::createOne())->pour($client->getEtablissement() ?? self::fail())->create(['date' => new \DateTimeImmutable('2026-12-19'), 'periode' => $dejeuner]);

        foreach (['2026-12-18', '2026-12-19'] as $date) {
            $page = $this->page($client, $date, $dejeuner);
            self::assertNull($page['repas'], $date.' : D-2, RG-2.');
            self::assertSame(EtatCreneau::SansMenu, $page['etat']);
            self::assertSame([], $page['categories']);
        }
    }

    public function testUneCommandeAnnuleeNeMontreAucunPlatChoisi(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $client = UtilisateurFactory::new()->client()->create();
        $repas = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['categorie' => CategoriePlatFactory::new()->obligatoire()]))->pour($client->getEtablissement() ?? self::fail())->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);
        CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray())->annulee()->create(['utilisateur' => $client, 'repas' => $repas]);

        $page = $this->page($client, '2026-12-18', $dejeuner);

        self::assertTrue($page['annulee']);
        self::assertNull($page['commande']);
        self::assertFalse($page['categories'][0]['plats'][0]['choisi']);
        self::assertSame([], $page['plateau'][0]['plats']);
        self::assertNull($page['calories']);
        self::assertFalse($page['suggestion'], 'Aucun plat suggéré.');
    }

    /** L'alerte « Clôture dans … » : moins de 24 h avant la date limite, et seulement avant. */
    public function testLaClotureProche(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 0]);
        $client = UtilisateurFactory::new()->client()->create();
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->pour($client->getEtablissement() ?? self::fail())->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);

        foreach (['2026-12-16 11:59' => false, '2026-12-16 12:00' => true, '2026-12-17 11:59' => true, '2026-12-17 12:00' => false] as $instant => $attendu) {
            self::mockTime(new \DateTimeImmutable($instant, new \DateTimeZone(self::PARIS)));
            self::assertSame($attendu, $this->page($client, '2026-12-17', $dejeuner)['clotureProche'], $instant);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function page(Utilisateur $client, string $date, Periode $periode): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return self::getContainer()->get(CompositionRepas::class)->construire($client, new \DateTimeImmutable($date, new \DateTimeZone(self::PARIS)), $periode);
    }
}
