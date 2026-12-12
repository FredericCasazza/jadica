<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\LabelPlat;
use App\Enum\StatutCommande;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Composition d'un repas (F4.3), un mercredi à 9 h (heure de Paris), repas du jeudi 17 décembre 2026 au déjeuner (date
 * limite : mercredi à 12 h) : accès, page, parcours (choisir, remplacer, retirer, suggestion, remarque), limite imposée
 * par le serveur (D-1), lecture seule après la date limite (D-1), plat ou repas non proposé au client refusé (D-2),
 * commande validée qui reste complète, reprise d'une commande annulée.
 */
final class CompositionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string ADRESSE = '/menus/2026-12-17/';

    private KernelBrowser $navigateur;
    private Periode $dejeuner;
    private Utilisateur $client;
    private Repas $repas;
    /** @var array<string, PlatRepas> plats proposés, par libellé */
    private array $proposes = [];

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));

        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten')]);
        $entrees = CategoriePlatFactory::new()->obligatoire()->limiteeA(2)->create(['libelle' => 'Entrées', 'position' => 1]);
        $plats = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plats', 'position' => 2]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 3]);
        $this->repas = RepasFactory::new()->publie()->avecPlats(
            PlatFactory::new()->avecLabels(LabelPlat::Maison)->create(['libelle' => 'Daube niçoise', 'categorie' => $plats, 'calories' => 650]),
            PlatFactory::createOne(['libelle' => 'Gratin', 'categorie' => $plats, 'calories' => 500]),
            PlatFactory::createOne(['libelle' => 'Soupe', 'categorie' => $entrees, 'calories' => 120]),
            PlatFactory::createOne(['libelle' => 'Salade', 'categorie' => $entrees, 'calories' => 80]),
            PlatFactory::createOne(['libelle' => 'Pâté', 'categorie' => $entrees, 'calories' => 200]),
            PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->create(['libelle' => 'Tarte aux pommes', 'categorie' => $desserts, 'calories' => 300]),
        )->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $this->dejeuner]);
        foreach ($this->repas->getPlatsProposes() as $propose) {
            $this->proposes[$propose->getPlat()->getLibelle()] = $propose;
        }
        $this->proposes['Daube niçoise']->setSuggestionChef(true);
        $this->proposes['Soupe']->setSuggestionChef(true);
        $this->proposes['Tarte aux pommes']->setSuggestionChef(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    public function testUnVisiteurAnonymeEstEnvoyeALaConnexion(): void
    {
        $this->navigateur->request('GET', $this->adresse());
        self::assertResponseRedirects('/connexion');

        $this->navigateur->request('POST', $this->action('Soupe', 'choisir'));
        self::assertResponseRedirects('/connexion');
        self::assertNull($this->commande());
    }

    public function testUnUtilisateurNonClientEstEnvoyeSurMonCompte(): void
    {
        foreach ([UtilisateurFactory::createOne(), UtilisateurFactory::new()->admin()->create()] as $compte) {
            $this->navigateur->loginUser($compte, 'principal');
            $this->navigateur->request('GET', $this->adresse());
            self::assertResponseRedirects('/mon-compte');
        }
    }

    public function testLaPageDeComposition(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', $this->adresse());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[name="turbo-refresh-method"][content="morph"]', 'Critère : sélections sans rechargement (Turbo, morphing).');
        self::assertSelectorTextContains('.c-nav a[aria-current="page"]', 'Menus');

        $jours = $page->filter('.rb-days a.rb');
        self::assertCount(7, $jours);
        self::assertSame('/menus/2026-12-14/'.$this->dejeuner->getId(), $jours->eq(0)->attr('href'));
        self::assertSame('page', $jours->eq(3)->attr('aria-current'));
        self::assertStringContainsString('à commander', $jours->eq(3)->text());
        self::assertStringContainsString('off', (string) $jours->eq(4)->attr('class'), 'Pas de menu vendredi.');
        self::assertSelectorNotExists('.ribbon a[title="Semaine précédente"]', 'RG-4.');
        self::assertSelectorExists('.ribbon a.tlink[href="/menus/2026-S51?periode='.$this->dejeuner->getId().'"]', 'Vue semaine.');

        self::assertSelectorTextContains('.day-head h1', 'Jeudi 17 décembre');
        self::assertSelectorTextContains('.day-head h1 span', 'Déjeuner · 12 h 00');
        self::assertSelectorTextContains('.day-meta', 'mercredi 16 décembre à 12 h 00');
        self::assertSelectorTextContains('.banner.hot', 'Clôture dans 3 h 0 min');
        self::assertSelectorExists('.banner.hot time[data-controller="compte-a-rebours"]');

        $categories = $page->filter('.cat-block');
        self::assertSame(['Entrées', 'Plats', 'Desserts'], $categories->filter('h2')->each(static fn (Crawler $h): string => $h->text()));
        self::assertStringContainsString('Obligatoire · 2 choix au plus', $categories->eq(0)->filter('.cb-head')->text());
        self::assertStringContainsString('Obligatoire · 1 choix', $categories->eq(1)->filter('.cb-head')->text());
        self::assertStringContainsString('Facultatif · choix libre', $categories->eq(2)->filter('.cb-head')->text());
        self::assertCount(0, $page->filter('.cb-retirer'), 'Rien à retirer.');

        $daube = $page->filter('#plat-'.$this->proposes['Daube niçoise']->getId());
        self::assertSame('false', $daube->attr('aria-pressed'));
        self::assertNull($daube->attr('disabled'));
        self::assertStringContainsString('Plat du jour', $daube->filter('.pdj-flag')->text());
        self::assertStringContainsString('Fait maison', $daube->text());
        self::assertStringContainsString('650 kcal · Aucun allergène majeur.', $daube->filter('.meta')->text());
        $tarte = $page->filter('#plat-'.$this->proposes['Tarte aux pommes']->getId());
        self::assertStringContainsString('Gluten, Œufs', $tarte->filter('.meta')->text());
        self::assertSame('Contient gluten, signalé dans votre profil.', $tarte->filter('.warn-line')->text(), 'RG-20.');
        self::assertSelectorExists('[data-controller="fiche-plat"] a.pick-info[href="/menus/plats/'.$this->proposes['Tarte aux pommes']->getPlat()->getId().'"][data-turbo-frame="fiche-plat"]');

        self::assertSelectorTextContains('.tray', 'Choisissez vos plats dans la liste, ou laissez le chef composer pour vous.');
        self::assertSelectorTextContains('.tray button', 'Suggestion du chef');
        $remarque = $page->filter('#remarque_'.$this->repas->getId().'_remarque');
        self::assertSame('140', $remarque->attr('maxlength'));
        self::assertNotNull($remarque->attr('data-turbo-permanent'), 'La remarque en cours de saisie est gardée.');
        self::assertNotNull($page->filter('.tray-opts button[type="submit"]')->attr('disabled'), 'Aucun plat choisi.');
        self::assertSelectorTextContains('.tray-opts button[type="submit"]', 'Ajouter au panier');
        self::assertSelectorExists('.m-bar button[form="remarque-'.$this->repas->getId().'"]');
    }

    public function testLesAdresses(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');
        $suspendue = PeriodeFactory::new()->inactive()->create();

        foreach (['/menus/2026-02-30/'.$this->dejeuner->getId(), '/menus/2026-12-17/999999', '/menus/2026-12-17/'.$suspendue->getId()] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame(404, $adresse);
        }

        $this->navigateur->request('GET', '/menus/2026-12-11/'.$this->dejeuner->getId());
        self::assertResponseRedirects('/menus?periode='.$this->dejeuner->getId(), message: 'RG-4 : une semaine passée renvoie aux menus de la semaine en cours.');

        $this->navigateur->request('GET', '/menus/2026-12-19/'.$this->dejeuner->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty', 'Pas de menu pour ce repas');
        self::assertSelectorNotExists('.ribbon a[title="Semaine suivante"]', 'Aucun menu publié après cette semaine.');
    }

    public function testLeParcoursDeComposition(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', $this->adresse());

        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Daube niçoise']->getId())->form());
        self::assertResponseRedirects($this->adresse());
        $commande = $this->commande() ?? self::fail('Le premier plat choisi crée la commande.');
        self::assertSame(StatutCommande::Brouillon, $commande->getStatut());
        self::assertSame('Caserne Magnan', $commande->getEtablissement()->getLibelle(), 'RG-6.');

        $page = $this->navigateur->followRedirect();
        self::assertSame('true', $page->filter('#plat-'.$this->proposes['Daube niçoise']->getId())->attr('aria-pressed'));
        self::assertSame(['Daube niçoise'], $page->filter('.tray-list li:not(.miss)')->each(static fn (Crawler $li): string => $li->filter('span')->last()->filter('small')->count() ? trim(str_replace($li->filter('small')->text(), '', $li->filter('span')->last()->text())) : ''));
        self::assertSame('EntréesÀ choisir', $page->filter('.tray-list li.miss')->text());
        self::assertSelectorTextContains('.tray', '650 kcal au total');
        self::assertNull($page->filter('.tray-opts button[type="submit"]')->attr('disabled'));

        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Gratin']->getId())->form());
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Gratin'], $this->libelles(), 'Décision 3 : le gratin remplace la daube.');
        self::assertSame('false', $page->filter('#plat-'.$this->proposes['Daube niçoise']->getId())->attr('aria-pressed'));

        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Soupe']->getId())->form());
        $page = $this->navigateur->followRedirect();
        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Soupe']->getId())->form());
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Gratin'], $this->libelles(), 'Choisir un plat choisi le retire.');

        $this->navigateur->submit($page->filter('.cat-block')->eq(1)->filter('.cb-retirer button')->form());
        $page = $this->navigateur->followRedirect();
        self::assertNull($this->commande(), 'Décision 4 : le brouillon vidé est supprimé.');

        $this->navigateur->submit($page->filter('.tray form[action$="/suggestion"] button')->form());
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Daube niçoise', 'Soupe'], $this->libelles(), 'Décision 5.');
        self::assertSelectorTextContains('.toast', 'Plateau composé selon la suggestion du chef, sans Tarte aux pommes, qui contient un allergène signalé dans votre profil.');

        $formulaire = $page->filter('.tray-opts button[type="submit"]')->form(['remarque_'.$this->repas->getId().'[remarque]' => 'Retour d\'intervention tardif']);
        $this->navigateur->submit($formulaire);
        self::assertResponseRedirects('/panier', message: 'Décision de F4.4 : un brouillon ajouté mène au panier.');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Repas ajouté à votre commande.');
        $commande = $this->commande() ?? self::fail();
        self::assertSame('Retour d\'intervention tardif', $commande->getRemarque());
        self::assertSame(StatutCommande::Brouillon, $commande->getStatut(), 'La validation se fait dans le panier.');
        self::assertSelectorTextContains('.bk-acts a[href="'.$this->adresse().'"]', 'Modifier');
    }

    public function testUnBrouillonIncompletEstAjouteAvecCeQuIlResteAChoisir(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', $this->adresse());

        $this->navigateur->submit($page->filter('.tray-opts button[type="submit"]')->form());
        $this->navigateur->followRedirect();

        self::assertSelectorTextContains('.toast', 'Repas ajouté à votre commande.');
        self::assertAnySelectorTextContains('.toast', 'Pour le valider, il reste à compléter : Choisissez au moins un plat dans la catégorie « Entrées ».');
    }

    public function testUneRemarqueTropLongueEstRefusee(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', $this->adresse());
        $formulaire = $page->filter('.tray-opts button[type="submit"]')->form();
        $formulaire->disableValidation();

        $this->navigateur->submit($formulaire, ['remarque_'.$this->repas->getId().'[remarque]' => str_repeat('a', 141)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.tray-opts', 'La remarque ne doit pas dépasser 140 caractères.');
        self::assertNull($this->commande()?->getRemarque());
    }

    /** Critère D-1 : dépasser la limite d'une catégorie est impossible, même par une requête directe. */
    public function testLaLimiteDUneCategorieEstImposeeParLeServeur(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Soupe'], $this->proposes['Salade'])->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', $this->adresse());
        self::assertNotNull($page->filter('#plat-'.$this->proposes['Pâté']->getId())->attr('disabled'));
        self::assertSelectorTextContains('.limite-atteinte', 'Vous avez choisi 2 plats, le maximum');

        $this->navigateur->request('POST', $this->action('Pâté', 'choisir'), ['_token' => $this->jeton($page)]);
        self::assertResponseRedirects($this->adresse());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', '« Entrées » : 2 plats au plus.');
        self::assertSame(['Salade', 'Soupe'], $this->libelles());
    }

    /** Critère D-1 : après la date limite, la page est en lecture seule et le serveur refuse tout changement. */
    public function testApresLaDateLimiteLaPageEstEnLectureSeule(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->repas, 'remarque' => 'Sans sel']);
        $this->navigateur->loginUser($this->client, 'principal');
        // Moins de 30 minutes avant la date limite : la session n'expire pas en l'attendant (F6.1).
        self::mockTime(new \DateTimeImmutable('2026-12-16 11:45', new \DateTimeZone('Europe/Paris')));
        $avant = $this->navigateur->request('GET', $this->adresse());
        $jeton = $this->jeton($avant);
        $jetonRemarque = (string) $avant->filter('.tray-opts input[name$="[_token]"]')->attr('value');
        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));

        $page = $this->navigateur->request('GET', $this->adresse());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.banner', 'Commandes closes. La date limite était le mercredi 16 décembre à 12 h 00. Votre commande n\'a pas été validée à temps : elle ne sera pas servie.');
        self::assertSame($page->filter('.pick-main')->count(), $page->filter('.pick-main[disabled]')->count(), 'Aucun plat sélectionnable.');
        self::assertCount(0, $page->filter('.cb-retirer, .tray form, .m-bar'));
        self::assertSelectorTextContains('.tray-remarque', 'Sans sel');

        $categorie = $this->proposes['Gratin']->getPlat()->getCategorie() ?? self::fail();
        $requetes = [
            [$this->action('Soupe', 'choisir'), ['_token' => $jeton]],
            [$this->action('Gratin', 'retirer'), ['_token' => $jeton]],
            ['/menus/repas/'.$this->repas->getId().'/categories/'.$categorie->getId().'/retirer', ['_token' => $jeton]],
            ['/menus/repas/'.$this->repas->getId().'/suggestion', ['_token' => $jeton]],
            ['/menus/repas/'.$this->repas->getId().'/remarque', ['remarque_'.$this->repas->getId() => ['remarque' => 'Trop tard', '_token' => $jetonRemarque]]],
        ];
        foreach ($requetes as [$adresse, $donnees]) {
            $this->navigateur->request('POST', $adresse, $donnees);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
        self::assertSame(['Gratin'], $this->libelles());
        self::assertSame('Sans sel', $this->commande()?->getRemarque());
    }

    /** D-2 : « Retirer » ne vise qu'une catégorie active proposée dans ce repas. */
    public function testRetirerUneCategorieAbsenteDuRepasEstIntrouvable(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');
        $jeton = $this->jeton($this->navigateur->request('GET', $this->adresse()));
        $absente = CategoriePlatFactory::createOne();
        $suspendue = CategoriePlatFactory::new()->inactive()->create();
        $this->repas->proposerPlat(PlatFactory::createOne(['categorie' => $suspendue]));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach ([$absente->getId(), $suspendue->getId(), 999999] as $categorie) {
            $this->navigateur->request('POST', '/menus/repas/'.$this->repas->getId().'/categories/'.$categorie.'/retirer', ['_token' => $jeton]);
            self::assertResponseStatusCodeSame(404, (string) $categorie);
        }
        self::assertSame(['Gratin'], $this->libelles());
    }

    /** La remarque passe par un formulaire Symfony : sans jeton CSRF valide, elle n'est pas enregistrée. */
    public function testUneRemarqueSansJetonValideEstRefusee(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');

        $this->navigateur->request('POST', '/menus/repas/'.$this->repas->getId().'/remarque', ['remarque_'.$this->repas->getId() => ['remarque' => 'Sans sauce', '_token' => 'faux']]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->commande()?->getRemarque());
    }

    /** Critère D-2 : un plat non proposé dans ce repas, ou un repas d'un autre établissement, sont refusés par le serveur. */
    public function testUnPlatOuUnRepasNonProposeAuClientEstRefuse(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');
        $jeton = $this->jeton($this->navigateur->request('GET', $this->adresse()));
        $magnan = $this->client->getEtablissement() ?? self::fail();
        $ailleurs = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Pissaladière']))->pour(EtablissementFactory::createOne())->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $this->dejeuner]);
        $nonPublie = RepasFactory::new()->avecPlats(PlatFactory::createOne())->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-19'), 'periode' => $this->dejeuner]);
        $suspendue = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => PeriodeFactory::new()->inactive()]);
        $categorieSuspendue = $this->repas->proposerPlat(PlatFactory::createOne(['categorie' => CategoriePlatFactory::new()->inactive()]));
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $platAilleurs = $ailleurs->getPlatsProposes()->first() ?: self::fail();

        $this->navigateur->request('GET', '/menus/2026-12-18/'.$this->dejeuner->getId());
        self::assertSelectorTextContains('.empty', 'Pas de menu pour ce repas', 'Le repas d\'un autre établissement n\'est pas montré.');
        self::assertStringNotContainsString('Pissaladière', (string) $this->navigateur->getResponse()->getContent());

        $refus = [
            ['/menus/repas/'.$this->repas->getId().'/plats/'.$platAilleurs->getId().'/choisir', 404],
            ['/menus/repas/'.$this->repas->getId().'/plats/'.$categorieSuspendue->getId().'/choisir', 404],
            ['/menus/repas/'.$ailleurs->getId().'/plats/'.$platAilleurs->getId().'/choisir', 403],
            ['/menus/repas/'.$nonPublie->getId().'/plats/'.($nonPublie->getPlatsProposes()->first() ?: self::fail())->getId().'/choisir', 403],
            ['/menus/repas/'.$suspendue->getId().'/plats/'.($suspendue->getPlatsProposes()->first() ?: self::fail())->getId().'/choisir', 404],
            ['/menus/repas/'.$ailleurs->getId().'/suggestion', 403],
            ['/menus/repas/999999/suggestion', 404],
        ];
        foreach ($refus as [$adresse, $statut]) {
            $this->navigateur->request('POST', $adresse, ['_token' => $jeton]);
            self::assertResponseStatusCodeSame($statut, $adresse);
        }
        self::assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(Commande::class)->count([]), 'Aucune commande créée.');
    }

    public function testUnJetonInvalideEstRefuse(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');

        $this->navigateur->request('POST', $this->action('Soupe', 'choisir'), ['_token' => 'faux']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->commande());
    }

    /** Décision 2 : une commande validée se modifie aussitôt, mais doit rester complète (RG-8). */
    public function testUneCommandeValideeResteComplete(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Soupe'], $this->proposes['Gratin'])->validee()->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', $this->adresse());
        self::assertSelectorTextContains('.banner.ok', 'Vous avez déjà commandé ce repas. Vous pouvez le modifier jusqu\'au mercredi 16 décembre à 12 h 00.');
        self::assertSelectorNotExists('.banner.hot', 'Déjà commandé : pas d\'alerte de clôture.');
        self::assertSelectorTextContains('.tray-opts button[type="submit"]', 'Enregistrer les modifications');

        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Gratin']->getId())->form());
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Choisissez au moins un plat dans la catégorie « Plats ».');
        self::assertSame(['Gratin', 'Soupe'], $this->libelles());

        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Daube niçoise']->getId())->form());
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Daube niçoise', 'Soupe'], $this->libelles(), 'Remplacer le plat reste possible.');
        self::assertSame(StatutCommande::Validee, $this->commande()?->getStatut());

        $this->navigateur->submit($page->filter('.tray-opts button[type="submit"]')->form());
        self::assertResponseRedirects('/menus/2026-S51?periode='.$this->dejeuner->getId());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Modifications enregistrées.');
    }

    /** F4.6 (décision 2) : « Annuler ce repas » dans le plateau d'une commande validée, avec confirmation. */
    public function testUneCommandeValideeSAnnuleDepuisLePlateau(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Soupe'], $this->proposes['Gratin'])->validee()->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', $this->adresse());
        self::assertSelectorTextContains('.tray .dialogue button', 'Annuler ce repas');
        self::assertSelectorTextContains('.tray dialog h2', 'Annuler ce repas ?');
        self::assertSelectorTextContains('.tray dialog .m-body', 'Votre déjeuner du jeudi 17 décembre sera annulé et la cuisine prévenue. Vous pourrez le recommander jusqu\'au mercredi 16 décembre à 12 h 00.');

        $this->navigateur->submit($page->filter('.tray dialog form')->form());

        self::assertResponseRedirects('/mes-commandes');
        self::assertSame(StatutCommande::Annulee, $this->commande()?->getStatut());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Repas du jeudi 17 décembre · Déjeuner annulé.');
    }

    /** F4.6 (décision 1) : un brouillon ne s'annule pas (il se retire du panier). */
    public function testUnBrouillonNeSAnnulePasDepuisLePlateau(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');

        $this->navigateur->request('GET', $this->adresse());

        self::assertSelectorNotExists('.tray dialog');
        self::assertSelectorTextNotContains('.tray', 'Annuler ce repas');
    }

    /** RG-10 : la commande d'un autre client n'est jamais touchée ; chaque client a la sienne (RG-5). */
    public function testLaCommandeDUnAutreClientNEstPasTouchee(): void
    {
        $voisin = UtilisateurFactory::new()->client($this->client->getEtablissement())->create();
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['utilisateur' => $voisin, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', $this->adresse());
        self::assertSame('false', $page->filter('#plat-'.$this->proposes['Gratin']->getId())->attr('aria-pressed'));

        $this->navigateur->request('POST', $this->action('Gratin', 'retirer'), ['_token' => $this->jeton($page)]);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Choisissez au moins un plat.');

        $commandes = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Commande::class)->findAll();
        self::assertCount(1, $commandes);
        self::assertSame($voisin->getId(), $commandes[0]->getUtilisateur()->getId());
        self::assertCount(1, $commandes[0]->getPlatsChoisis());
    }

    /** Décision 6 : choisir un plat reprend une commande annulée (§8). */
    public function testUneCommandeAnnuleeEstReprise(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->annulee()->create(['utilisateur' => $this->client, 'repas' => $this->repas]);
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', $this->adresse());
        self::assertSelectorTextContains('.banner.muted', 'Vous avez annulé ce repas. Choisissez vos plats pour le commander de nouveau.');
        self::assertSame('false', $page->filter('#plat-'.$this->proposes['Gratin']->getId())->attr('aria-pressed'));

        $this->navigateur->submit($page->filter('#plat-'.$this->proposes['Soupe']->getId())->form());

        self::assertSame(StatutCommande::Brouillon, $this->commande()?->getStatut());
        self::assertSame(['Soupe'], $this->libelles());
    }

    private function adresse(): string
    {
        return self::ADRESSE.$this->dejeuner->getId();
    }

    private function action(string $plat, string $action): string
    {
        return '/menus/repas/'.$this->repas->getId().'/plats/'.$this->proposes[$plat]->getId().'/'.$action;
    }

    private function jeton(Crawler $page): string
    {
        return (string) $page->filter('.picks input[name="_token"]')->first()->attr('value');
    }

    private function commande(): ?Commande
    {
        $entites = self::getContainer()->get(EntityManagerInterface::class);
        $entites->clear();

        return $entites->getRepository(Commande::class)->findOneBy(['utilisateur' => $this->client->getId(), 'repas' => $this->repas->getId()]);
    }

    /** @return list<string> les plats choisis, par ordre alphabétique */
    private function libelles(): array
    {
        $libelles = array_values(array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $this->commande()?->getPlatsChoisis()->toArray() ?? []));
        sort($libelles);

        return $libelles;
    }
}
