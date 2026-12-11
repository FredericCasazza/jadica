<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\LabelPlat;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Menus de la semaine du client (F4.2), un mercredi, 16 décembre 2026 (semaine 51) : accès, grille et vue « Jour »,
 * seuls les repas de l'établissement du client (critère, D-2), allergènes signalés (RG-20), semaines (RG-4), fiche
 * d'un plat, défilement horizontal sur mobile (critère).
 */
final class MenusTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
    }

    public function testUnVisiteurAnonymeEstEnvoyeALaConnexion(): void
    {
        foreach (['/menus', '/menus/2026-S51', '/menus/plats/1'] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/connexion', message: $adresse);
        }
    }

    public function testUnUtilisateurNonClientEstEnvoyeSurMonCompte(): void
    {
        $plat = PlatFactory::createOne();
        $comptes = [
            UtilisateurFactory::createOne(),
            UtilisateurFactory::new()->client(EtablissementFactory::new()->inactif()->create())->create(),
            UtilisateurFactory::createOne(['roles' => [], 'etablissement' => EtablissementFactory::new()]),
            UtilisateurFactory::new()->admin()->create(),
        ];
        foreach ($comptes as $compte) {
            $this->navigateur->loginUser($compte, 'principal');
            foreach (['/menus', '/menus/2026-S52', '/menus/plats/'.$plat->getId()] as $adresse) {
                $this->navigateur->request('GET', $adresse);
                self::assertResponseRedirects('/mon-compte', message: $adresse);
            }
        }
    }

    public function testLesMenusDeLaSemaine(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);
        $client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten', 'lait')]);
        $entrees = CategoriePlatFactory::createOne(['libelle' => 'Entrées', 'position' => 1]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 2]);
        $daube = PlatFactory::new()->avecLabels(LabelPlat::Maison)->create(['libelle' => 'Daube niçoise', 'categorie' => $entrees]);
        $tarte = PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->avecLabels(LabelPlat::Vegetarien)->create(['libelle' => 'Tarte aux pommes', 'categorie' => $desserts]);
        RepasFactory::new()->publie()->avecPlats($daube, $tarte)->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Pissaladière', 'categorie' => $entrees]))->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);
        RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Brouillon caché', 'categorie' => $entrees]))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-19'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Soupe du soir', 'categorie' => $entrees]))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $diner]);
        $this->navigateur->loginUser($client, 'principal');

        $page = $this->navigateur->request('GET', '/menus');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Menus de la semaine');
        self::assertSelectorTextContains('.page-head .muted', 'Semaine du 14 décembre 2026 · Caserne Magnan');
        self::assertSelectorTextContains('.c-nav a[aria-current="page"]', 'Menus');
        self::assertSelectorTextContains('.weeknav [aria-current="page"]', 'Cette semaine');
        self::assertSelectorNotExists('.weeknav a[title="Semaine précédente"]', 'RG-4 : pas de semaine passée.');
        self::assertSelectorExists('.weeknav button[title="Semaine précédente"][disabled]', 'Flèche affichée, inactive (comme au planning).');
        self::assertSelectorExists('.weeknav a[title="Semaine suivante"][href="/menus/2026-S52?periode='.$dejeuner->getId().'"]', 'Toujours une semaine suivante, même sans menu publié plus loin.');
        self::assertSame(['Déjeuner', 'Dîner'], $page->filter('.seg')->first()->filter('a')->each(static fn (Crawler $a): string => $a->text()));
        self::assertSelectorTextContains('.seg a.on[aria-current="page"]', 'Déjeuner');
        self::assertSelectorTextContains('.note', 'Les plats contenant gluten, lait sont signalés');
        self::assertSelectorExists('.note a[href="/mon-compte"]');

        $grille = $page->filter('.menu-scroll[tabindex="0"][role="region"] table.menu-card');
        self::assertCount(1, $grille, 'Critère : la grille est dans un cadre qui défile horizontalement.');
        self::assertCount(7, $grille->filter('thead th'));
        self::assertSame('date', $grille->filter('thead th')->eq(2)->attr('aria-current'));
        self::assertSame(['Entrées', 'Desserts'], $grille->filter('tbody th')->each(static fn (Crawler $th): string => $th->text()));
        self::assertStringContainsString('À commander', $grille->filter('thead th')->eq(3)->text());
        self::assertStringContainsString('Menu à venir', $grille->filter('thead th')->eq(4)->text(), 'Vendredi : seulement le repas de Nice (D-2).');

        $jeudi = $grille->filter('tbody tr')->eq(0)->filter('td')->eq(3);
        self::assertStringContainsString('Plat du jour', $jeudi->text());
        self::assertStringContainsString('Daube niçoise', $jeudi->text());
        self::assertStringContainsString('Fait maison', $jeudi->filter('.dl-labs')->text());
        $tarteLien = $grille->filter('tbody tr')->eq(1)->filter('td')->eq(3)->filter('a.dl');
        self::assertSame('/menus/plats/'.$tarte->getId(), $tarteLien->attr('href'));
        self::assertSame('fiche-plat', $tarteLien->attr('data-turbo-frame'));
        self::assertStringContainsString('signale', (string) $tarteLien->attr('class'), 'RG-20 : la tarte contient du gluten.');
        self::assertStringContainsString('(contient gluten, signalé dans votre profil)', $tarteLien->text());
        self::assertStringContainsString('Végétarien', $tarteLien->text());
        self::assertStringNotContainsString('signale', (string) $jeudi->filter('a.dl')->attr('class'));

        $texte = $grille->text();
        self::assertStringNotContainsString('Pissaladière', $texte, 'Critère : un repas d\'un autre établissement n\'apparaît pas (D-2).');
        self::assertStringNotContainsString('Brouillon caché', $texte, 'RG-2 : un repas non publié n\'apparaît pas.');
        self::assertStringNotContainsString('Soupe du soir', $texte, 'Une autre période.');

        self::assertSame('Composer jeudi 17 décembre', $grille->filter('tfoot td')->eq(4)->filter('.btn')->text(), 'Le jour est précisé aux lecteurs d\'écran.');
        self::assertSame('/menus/2026-12-17/'.$dejeuner->getId(), $grille->filter('tfoot td')->eq(4)->filter('a.btn')->attr('href'), 'F4.3 : vers la composition.');
        self::assertCount(0, $grille->filter('tfoot td')->eq(5)->filter('.btn'), 'Pas de menu, pas d\'action.');
        self::assertSelectorExists('dialog.fiche-dialog turbo-frame#fiche-plat');
    }

    public function testLeFiltreParPeriodeEtLaVueJour(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne();
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Gratin']))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Soupe du soir']))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $diner]);
        $this->navigateur->loginUser(UtilisateurFactory::new()->client($magnan)->create(), 'principal');

        $page = $this->navigateur->request('GET', '/menus?periode='.$diner->getId());

        self::assertSelectorTextContains('.seg a.on', 'Dîner');
        self::assertStringContainsString('Soupe du soir', $page->filter('.menu-card')->text());
        self::assertStringNotContainsString('Gratin', $page->filter('.menu-card')->text());
        self::assertSelectorNotExists('.note', 'Aucun allergène signalé dans le profil.');
        self::assertSame('/menus/2026-S51?periode='.$diner->getId().'&vue=jour', $page->filter('.seg')->eq(1)->filter('a')->eq(1)->attr('href'), 'La période est conservée.');

        $page = $this->navigateur->request('GET', '/menus/2026-S51?periode='.$diner->getId().'&vue=jour');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.menu-card');
        self::assertSame('Jour', $page->filter('.seg')->eq(1)->filter('a.on')->text());
        $jours = $page->filter('.menu-list article.ml-day');
        self::assertCount(7, $jours);
        self::assertSame('Vendredi 18 décembre', $jours->eq(4)->filter('h2')->text());
        self::assertStringContainsString('Soupe du soir', $jours->eq(4)->text());
        self::assertStringContainsString('Pas de menu ce jour.', $jours->eq(0)->text());
        self::assertSame('/menus/2026-S51?periode='.$diner->getId(), $page->filter('.seg')->eq(1)->filter('a')->eq(0)->attr('href'));

        $this->navigateur->request('GET', '/menus?vue=inconnue');
        self::assertSelectorExists('.menu-card', 'Une vue inconnue vaut la grille.');
    }

    /** RG-4 et décision de F4.2 : de la semaine en cours aux suivantes. */
    public function testLesSemaines(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne();
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Gratin']))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-29'), 'periode' => $dejeuner]);
        $this->navigateur->loginUser(UtilisateurFactory::new()->client($magnan)->create(), 'principal');

        $this->navigateur->request('GET', '/menus');
        self::assertSelectorTextContains('.empty h3', 'Menus pas encore publiés');
        self::assertSelectorNotExists('.empty a', 'Déjà sur la semaine en cours.');
        self::assertSelectorExists('.weeknav a[title="Semaine suivante"][href="/menus/2026-S52?periode='.$dejeuner->getId().'"]');

        $this->navigateur->request('GET', '/menus/2026-S52');
        self::assertSelectorTextContains('.weeknav a.btn', 'Semaine prochaine');
        self::assertSelectorExists('.weeknav a[title="Semaine précédente"][href="/menus/2026-S51?periode='.$dejeuner->getId().'"]');
        self::assertSelectorExists('.weeknav a[title="Semaine suivante"][href="/menus/2026-S53?periode='.$dejeuner->getId().'"]');
        self::assertSelectorExists('.empty a[href="/menus?periode='.$dejeuner->getId().'"]', 'Revenir à cette semaine, sur la même période.');

        $page = $this->navigateur->request('GET', '/menus/2026-S53');
        self::assertSelectorTextContains('.weeknav a.btn', 'Dans 2 semaines');
        self::assertStringContainsString('Gratin', $page->filter('.menu-card')->text());
        self::assertSelectorExists('.weeknav a[title="Semaine suivante"][href="/menus/2027-S1?periode='.$dejeuner->getId().'"]', 'Au-delà du dernier menu publié aussi.');

        $this->navigateur->request('GET', '/menus/2027-S01');
        self::assertResponseIsSuccessful('Une semaine à venir sans menu reste consultable.');
        self::assertSelectorTextContains('.empty h3', 'Menus pas encore publiés');

        $this->navigateur->request('GET', '/menus/2026-S50?vue=jour');
        self::assertResponseRedirects('/menus?vue=jour', message: 'Une semaine passée renvoie à la semaine en cours.');

        foreach (['/menus/2027-S53', '/menus/2026-S00', '/menus/2026-S54'] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame(404, $adresse);
        }
    }

    /** « Aller à la semaine du… » (ajout à F4.5) : au plus tôt la semaine en cours (RG-4), filtres conservés. */
    public function testAllerAUneSemaine(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne();
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Gratin']))->pour($magnan)->create(['date' => new \DateTimeImmutable('2027-02-03'), 'periode' => $dejeuner]);
        $this->navigateur->loginUser(UtilisateurFactory::new()->client($magnan)->create(), 'principal');

        $page = $this->navigateur->request('GET', '/menus/2026-S52?vue=jour');
        $champ = $page->filter('form.weekjump input[type="date"]');
        self::assertSame('2026-12-21', $champ->attr('value'), 'Le lundi affiché.');
        self::assertSame('2026-12-14', $champ->attr('min'), 'RG-4 : pas avant la semaine en cours.');
        self::assertSelectorTextContains('form.weekjump label[for="aller-semaine"]', 'Aller à la semaine du');
        self::assertSelectorExists('form.weekjump[data-controller="aller-a-semaine"] input[data-action="change->aller-a-semaine#choisir"]', 'Affichage dès qu\'un jour est choisi.');
        self::assertSelectorExists('form.weekjump button[data-aller-a-semaine-target="bouton"]', '« Afficher » reste pour qui n\'a pas JavaScript ; le contrôleur le masque.');
        $formulaire = $page->filter('form.weekjump button')->form(['date' => '2027-02-04']);
        self::assertSame('/menus', parse_url($formulaire->getUri(), \PHP_URL_PATH));

        $this->navigateur->submit($formulaire);
        self::assertResponseRedirects('/menus/2027-S5?periode='.$dejeuner->getId().'&vue=jour', message: 'La semaine du jour choisi, filtres conservés.');
        $page = $this->navigateur->followRedirect();
        self::assertStringContainsString('Gratin', $page->filter('main')->text());

        $this->navigateur->request('GET', '/menus?date=2026-12-18');
        self::assertResponseRedirects('/menus', message: 'Un jour de la semaine en cours : la semaine en cours.');
        $this->navigateur->request('GET', '/menus?date=2026-11-02&periode='.$dejeuner->getId());
        self::assertResponseRedirects('/menus?periode='.$dejeuner->getId(), message: 'RG-4 : une date passée ramène à la semaine en cours.');
        $this->navigateur->request('GET', '/menus?date=2026-02-30');
        self::assertResponseRedirects('/menus', message: 'Date invalide : la semaine en cours.');
        $this->navigateur->request('GET', '/menus?date=2028-06-14');
        self::assertResponseRedirects('/menus/2028-S24');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.empty h3', 'Menus pas encore publiés', 'Une semaine lointaine sans menu : l\'état vide.');
    }

    public function testLaFicheDUnPlat(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten')]);
        $tarte = PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->create(['libelle' => 'Tarte aux pommes', 'description' => 'Pommes du verger.', 'calories' => 320]);
        RepasFactory::new()->publie()->avecPlats($tarte)->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        $this->navigateur->loginUser($client, 'principal');

        $page = $this->navigateur->request('GET', '/menus/plats/'.$tarte->getId());

        self::assertResponseIsSuccessful();
        $fiche = $page->filter('turbo-frame#fiche-plat');
        self::assertCount(1, $fiche, 'La trame chargée dans le dialogue des menus.');
        self::assertSame('Tarte aux pommes', $fiche->filter('h1')->text());
        self::assertStringContainsString('Pommes du verger.', $fiche->text());
        self::assertSame('Contient gluten, signalé dans votre profil.', $fiche->filter('.warn')->text(), 'RG-20.');
        self::assertSame(['Gluten : contient', 'Œufs : contient'], $fiche->filter('.allerg li.on')->each(static fn (Crawler $li): string => $li->text()));
        self::assertStringContainsString('320 kcal', $fiche->filter('.nutri')->text());
        self::assertSelectorExists('.fiche-retour a[href="/menus"]', 'Sans JavaScript, la fiche s\'ouvre seule.');
    }

    /**
     * D-2 : seule la fiche d'un plat proposé dans un repas publié de l'établissement du client ; RG-19 : ni d'une période
     * ni d'une catégorie suspendues (revue de F4.2 : un plat d'une catégorie suspendue n'est pas dans la grille).
     */
    public function testLaFicheDUnPlatNonProposeAuClientEstIntrouvable(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne();
        $ailleurs = PlatFactory::createOne();
        $nonPublie = PlatFactory::createOne();
        $periodeSuspendue = PlatFactory::createOne();
        $categorieSuspendue = PlatFactory::createOne(['categorie' => CategoriePlatFactory::new()->inactive()]);
        $jamaisPropose = PlatFactory::createOne();
        RepasFactory::new()->publie()->avecPlats($ailleurs)->pour(EtablissementFactory::createOne())->create(['periode' => $dejeuner]);
        RepasFactory::new()->avecPlats($nonPublie)->pour($magnan)->create(['periode' => $dejeuner]);
        RepasFactory::new()->publie()->avecPlats($periodeSuspendue)->pour($magnan)->create(['periode' => PeriodeFactory::new()->inactive()]);
        RepasFactory::new()->publie()->avecPlats($categorieSuspendue)->pour($magnan)->create(['periode' => $dejeuner, 'date' => new \DateTimeImmutable('2026-12-18')]);
        $this->navigateur->loginUser(UtilisateurFactory::new()->client($magnan)->create(), 'principal');

        foreach ([$ailleurs->getId(), $nonPublie->getId(), $periodeSuspendue->getId(), $categorieSuspendue->getId(), $jamaisPropose->getId(), 999999] as $identifiant) {
            $this->navigateur->request('GET', '/menus/plats/'.$identifiant);
            self::assertResponseStatusCodeSame(404, 'Plat '.$identifiant);
        }
    }

    public function testLAccueilMeneAuxMenus(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertSelectorExists('.next-meal a.btn[href="/menus"]', '« Voir les menus ».');
        self::assertSelectorExists('.sec-head a[href="/menus"]', '« Tous les menus ».');
        self::assertSelectorExists('.c-nav a[href="/menus"]');
        self::assertSelectorExists('.tabbar a[href="/menus"]');
    }
}
