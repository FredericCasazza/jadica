<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\PlatRepas;
use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Service\MenusSemaine;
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
use Zenstruck\Foundry\Persistence\Proxy;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Menus de la semaine du client (F4.2), un mercredi à 9 h (heure de Paris), semaine du 14 au 20 décembre 2026 : repas
 * publiés de l'établissement du client seulement (RG-2, RG-3, D-2), périodes et catégories actives (RG-19), état et
 * action de chaque jour, allergènes du profil (RG-20), semaine suivante, sans N+1.
 */
final class MenusSemaineTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PARIS = 'Europe/Paris';

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone(self::PARIS)));
    }

    public function testLesMenusDeLaSemaine(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24, 'position' => 1]);
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24, 'position' => 2]);
        $gouter = PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 0]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten', 'arachides')]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 3]);
        $entrees = CategoriePlatFactory::createOne(['libelle' => 'Entrées', 'position' => 1]);
        $suspendue = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromages', 'position' => 2]);
        $tarte = PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->create(['libelle' => 'Tarte', 'categorie' => $desserts]);
        $flan = PlatFactory::new()->avecAllergenes('lait')->create(['libelle' => 'Flan', 'categorie' => $desserts]);
        $soupe = PlatFactory::createOne(['libelle' => 'Soupe', 'categorie' => $entrees]);
        $brie = PlatFactory::createOne(['libelle' => 'Brie', 'categorie' => $suspendue]);
        $salade = PlatFactory::createOne(['libelle' => 'Salade', 'categorie' => $entrees]);

        $date = static fn (string $jour): \DateTimeImmutable => new \DateTimeImmutable('2026-12-'.$jour);
        // Déjeuner, délai de 24 h. Lundi : passé. Mardi : validée, passée. Mercredi : brouillon, clos. Jeudi : validée,
        // modifiable. Vendredi : brouillon. Samedi : à commander, commande annulée. Dimanche : non publié.
        RepasFactory::new()->publie()->avecPlats($soupe)->pour($magnan)->create(['date' => $date('14'), 'periode' => $dejeuner]);
        $mardi = RepasFactory::new()->publie()->avecPlats($soupe)->pour($magnan)->create(['date' => $date('15'), 'periode' => $dejeuner]);
        $mercredi = RepasFactory::new()->publie()->avecPlats($soupe)->pour($magnan)->create(['date' => $date('16'), 'periode' => $dejeuner]);
        $jeudi = RepasFactory::new()->publie()->avecPlats($flan, $soupe, $tarte, $brie)->pour($magnan, $nice)->create(['date' => $date('17'), 'periode' => $dejeuner]);
        $vendredi = RepasFactory::new()->publie()->avecPlats($salade, $soupe)->pour($magnan)->create(['date' => $date('18'), 'periode' => $dejeuner]);
        $samedi = RepasFactory::new()->publie()->avecPlats($soupe)->pour($magnan)->create(['date' => $date('19'), 'periode' => $dejeuner]);
        RepasFactory::new()->avecPlats($soupe)->pour($magnan)->create(['date' => $date('20'), 'periode' => $dejeuner]);
        // Autres périodes et autres établissements : hors de la grille du déjeuner.
        RepasFactory::new()->publie()->avecPlats($salade)->pour($nice)->create(['date' => $date('20'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->avecPlats($salade)->pour($magnan)->create(['date' => $date('17'), 'periode' => $diner]);
        RepasFactory::new()->publie()->avecPlats($salade)->pour($magnan)->create(['date' => $date('17'), 'periode' => $gouter]);
        CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $mardi]);
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => $mercredi]);
        CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $jeudi]);
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => $vendredi]);
        CommandeFactory::new()->annulee()->create(['utilisateur' => $client, 'repas' => $samedi]);
        CommandeFactory::createOne(['repas' => $samedi]);
        $client = $this->recharger($client);

        $menus = $this->menus($client, '2026-12-14', $dejeuner->getId());

        self::assertSame(0, $menus['ecart']);
        self::assertSame(['Déjeuner', 'Dîner'], array_map(static fn ($p): string => $p->getLibelle(), $menus['periodes']), 'Le goûter est suspendu (RG-19).');
        self::assertSame('Déjeuner', $menus['periode']?->getLibelle());
        self::assertFalse($menus['vide']);
        self::assertFalse($menus['suivante'], 'Aucun menu publié après dimanche.');
        self::assertSame(
            [
                ['2026-12-14', false, EtatCreneau::Passe, 'voir'],
                ['2026-12-15', false, EtatCreneau::Commande, 'voir'],
                ['2026-12-16', true, EtatCreneau::Clos, 'voir'],
                ['2026-12-17', false, EtatCreneau::Commande, 'modifier'],
                ['2026-12-18', false, EtatCreneau::Brouillon, 'modifier'],
                ['2026-12-19', false, EtatCreneau::ACommander, 'composer'],
                ['2026-12-20', false, EtatCreneau::SansMenu, null],
            ],
            array_map(static fn (array $jour): array => [$jour['date']->format('Y-m-d'), $jour['aujourdhui'], $jour['etat'], $jour['action']], $menus['jours']),
            'Dimanche : non publié pour Magnan, et le repas de Nice n\'est pas montré (D-2).',
        );

        self::assertSame(['Entrées', 'Desserts'], array_map(static fn (array $ligne): string => $ligne['categorie']->getLibelle(), $menus['categories']), 'Dans l\'ordre des positions ; Fromages, suspendue, écartée.');
        $libelles = static fn (array $proposes): array => array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $proposes);
        self::assertSame([['Soupe'], ['Soupe'], ['Soupe'], ['Soupe'], ['Salade', 'Soupe'], ['Soupe'], []], array_map($libelles, $menus['categories'][0]['plats']));
        self::assertSame([[], [], [], ['Flan', 'Tarte'], [], [], []], array_map($libelles, $menus['categories'][1]['plats']));

        self::assertSame(['Arachides', 'Gluten'], array_map(static fn ($a): string => $a->getLibelle(), $menus['allergenesSignales']), 'Par ordre alphabétique.');
        self::assertSame([(int) $tarte->getId()], array_keys($menus['alertes']), 'RG-20 : seul le plat qui contient un allergène signalé.');
        self::assertSame(['gluten'], array_map(static fn ($a): string => $a->getCode(), $menus['alertes'][(int) $tarte->getId()]));
    }

    public function testLaPeriodeParDefautEstLaPremiereQuiAUnMenu(): void
    {
        PeriodeFactory::new()->dejeuner()->create(['position' => 1]);
        $diner = PeriodeFactory::new()->diner()->create(['position' => 2]);
        $suspendue = PeriodeFactory::new()->inactive()->create(['position' => 0]);
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create();
        RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $diner]);
        RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $suspendue]);

        self::assertSame($diner->getId(), $this->menus($client, '2026-12-14')['periode']?->getId(), 'Le déjeuner n\'a pas de menu ; la période suspendue ne compte pas.');
        self::assertSame($diner->getId(), $this->menus($client, '2026-12-14', $suspendue->getId())['periode']?->getId(), 'Une période suspendue demandée vaut la période par défaut.');
        self::assertSame($diner->getId(), $this->menus($client, '2026-12-14', 999999)['periode']?->getId(), 'Une période inconnue aussi.');

        $semaineVide = $this->menus($client, '2026-12-21');
        self::assertSame('Déjeuner', $semaineVide['periode']?->getLibelle(), 'Sans menu, la première période active.');
        self::assertTrue($semaineVide['vide']);
        self::assertSame([], $semaineVide['categories']);
        self::assertSame(1, $semaineVide['ecart']);
    }

    public function testLaSemaineSuivanteEstProposeeTantQuIlResteUnMenuPlusLoin(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $suspendue = PeriodeFactory::new()->inactive()->create();
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create();
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-28'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->pour(EtablissementFactory::createOne())->create(['date' => new \DateTimeImmutable('2026-12-29'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-30'), 'periode' => $suspendue]);

        self::assertFalse($this->menus($client, '2026-12-14')['suivante'], 'Non publié, autre établissement, période suspendue : rien plus loin.');

        RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2027-01-04'), 'periode' => $dejeuner]);

        self::assertTrue($this->menus($client, '2026-12-14')['suivante'], 'Un menu dans trois semaines.');
        self::assertTrue($this->menus($client, '2026-12-28')['suivante']);
        self::assertFalse($this->menus($client, '2027-01-04')['suivante']);
    }

    public function testSansAllergeneSignaleAucuneAlerte(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create();
        RepasFactory::new()->publie()->avecPlats(PlatFactory::new()->avecAllergenes('gluten')->create())->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);

        $menus = $this->menus($this->recharger($client), '2026-12-14');

        self::assertSame([], $menus['allergenesSignales']);
        self::assertSame([], $menus['alertes']);
    }

    /**
     * Sans N+1 : tout ce que la page affiche (période, plats proposés, fiches, catégories, allergènes) est chargé par la
     * construction, quel que soit le nombre de repas et de plats.
     */
    public function testToutEstChargeSansRequeteParPlat(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten')]);
        foreach (['14', '15', '16', '17', '18', '19', '20'] as $jour) {
            $repas = RepasFactory::new()->publie()->avecPlats(...PlatFactory::new()->avecAllergenes('gluten', 'lait')->many(3)->create())->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-'.$jour), 'periode' => $dejeuner]);
            CommandeFactory::createOne(['utilisateur' => $client, 'repas' => $repas]);
        }
        $menus = $this->menus($this->recharger($client), '2026-12-14');
        $entites = self::getContainer()->get(EntityManagerInterface::class);

        self::assertCount(21, $menus['alertes'], 'Les 21 plats contiennent du gluten.');
        foreach ($menus['jours'] as $jour) {
            self::assertNotNull($jour['repas']);
            self::assertFalse($entites->isUninitializedObject($jour['repas']->getPeriode()));
            $proposes = $jour['repas']->getPlatsProposes();
            self::assertInstanceOf(PersistentCollection::class, $proposes);
            self::assertTrue($proposes->isInitialized());
            foreach ($proposes as $propose) {
                self::assertFalse($entites->isUninitializedObject($propose->getPlat()));
                self::assertFalse($entites->isUninitializedObject($propose->getPlat()->getCategorie()));
                $allergenes = $propose->getPlat()->getAllergenes();
                self::assertInstanceOf(PersistentCollection::class, $allergenes);
                self::assertTrue($allergenes->isInitialized(), 'Allergènes chargés en une requête.');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function menus(Utilisateur $client, string $lundi, ?int $periode = null): array
    {
        return self::getContainer()->get(MenusSemaine::class)->construire($client, new \DateTimeImmutable($lundi, new \DateTimeZone(self::PARIS)), $periode);
    }

    /** @param Utilisateur|Proxy<Utilisateur> $client */
    private function recharger(object $client): Utilisateur
    {
        $entites = self::getContainer()->get(EntityManagerInterface::class);
        $entites->clear();
        $recharge = $entites->find(Utilisateur::class, $client->getId());
        self::assertNotNull($recharge);

        return $recharge;
    }
}
