<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bridge\Doctrine\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tableau de bord (F5.4), le mercredi 16 décembre 2026 à 9 h (heure de Paris) : accès (chefs et administrateurs),
 * chaque indicateur mène à la liste correspondante (critère), demandes et menus réservés à l'administrateur (décision
 * 4), graphique SVG du serveur avec son tableau pour les lecteurs d'écran (critère), échéances, production du jour,
 * états vides, sans N+1.
 */
final class GestionTableauDeBordTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;
    private Periode $dejeuner;
    private Etablissement $magnan;
    private Utilisateur $chef;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->chef = UtilisateurFactory::new()->chef()->create();
        $this->admin = UtilisateurFactory::new()->admin()->create();
    }

    /** §5 : chefs et administrateurs seulement. */
    public function testLAcces(): void
    {
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseRedirects('/connexion', message: 'Anonyme.');

        $this->navigateur->loginUser(UtilisateurFactory::new()->client($this->magnan)->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseStatusCodeSame(403, 'Client.');

        foreach ([$this->chef, $this->admin] as $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            $this->navigateur->request('GET', '/gestion');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', 'Aucun repas commandé cette semaine');
            self::assertSelectorTextContains('.g-side [aria-current="page"]', 'Tableau de bord');
        }
    }

    /** Critère : chaque indicateur mène à la liste correspondante ; titre et sous-titre chiffrés. */
    public function testLesIndicateursDeLAdministrateur(): void
    {
        $this->commandes($this->repas('2026-12-17'), 2, validee: false); // Clos aujourd'hui à 12 h.
        $this->commandes($this->repas('2026-12-16'), 3);
        $this->commandes($this->repas('2026-12-08'), 1);
        DemandeClientFactory::createOne();
        $this->repas('2026-12-22');
        RepasFactory::new()->pour($this->magnan)->create(['date' => new \DateTimeImmutable('2026-12-23'), 'periode' => $this->dejeuner]);
        $this->navigateur->loginUser($this->admin, 'principal');

        $page = $this->navigateur->request('GET', '/gestion');

        self::assertSelectorTextSame('h1', '3 repas commandés cette semaine');
        self::assertSelectorTextSame('.g-head p.muted', 'Semaine du 14 décembre au 20 décembre · 1 repas servi la semaine dernière');
        self::assertSame(
            [
                ['/gestion/production', 'Couverts aujourd\'hui 3 toutes périodes confondues'],
                ['/gestion/commandes/2026-S51?statut=brouillon', 'Brouillons à valider 2 clôture dans moins de 24 h'],
                ['/gestion/demandes', 'Demandes client 1 en attente de traitement'],
                ['/gestion/planning/2026-S52', 'Menus publiés 1 / 2 semaine prochaine, 1 brouillon'],
            ],
            $page->filter('.kpis .kpi')->each(static fn (Crawler $kpi): array => [$kpi->attr('href'), $kpi->text()]),
        );
        self::assertSame(['/gestion/planning', '/gestion/commandes'], $page->filter('.g-head .btn')->each(static fn (Crawler $a): ?string => $a->attr('href')));
        self::assertSelectorTextContains('.ech li.e-warn', '1 menu en brouillon la semaine prochaine');
        self::assertSame('/gestion/planning/2026-S52', $page->filter('.ech li.e-warn a')->attr('href'));
    }

    /** Décision 4 : le chef ne voit pas les demandes ; l'indicateur des menus est sans lien, sans bouton « Menus ». */
    public function testLeChefNeVoitNiLesDemandesNiLesLiensVersLesMenus(): void
    {
        DemandeClientFactory::createOne();
        RepasFactory::new()->pour($this->magnan)->create(['date' => new \DateTimeImmutable('2026-12-23'), 'periode' => $this->dejeuner]);
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion');

        self::assertCount(3, $page->filter('.kpis .kpi'));
        self::assertSelectorNotExists('.kpis a[href="/gestion/demandes"]');
        self::assertSelectorTextContains('.kpis div.kpi', 'Menus publiés');
        self::assertSelectorNotExists('a[href^="/gestion/planning"]');
        self::assertSelectorNotExists('.ech li.e-warn');
    }

    /** Critère : graphique en SVG généré par le serveur, sans JavaScript ; ses valeurs dans un tableau accessible. */
    public function testLeGraphique(): void
    {
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        $this->commandes($this->repas('2026-12-14'), 2);
        $this->commandes($this->repas('2026-12-15', $diner), 1);
        $this->commandes($this->repas('2026-12-01'), 4);
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion');

        $svg = $page->filter('figure.fig svg');
        self::assertSame('true', $svg->attr('aria-hidden'));
        self::assertCount(3, $svg->filter('rect[class^="serie-"]'), 'Semaine en cours : déjeuner et dîner ; semaine du 30 novembre : déjeuner.');
        self::assertCount(1, $svg->filter('rect.fond-en-cours'));
        self::assertSame('3', $svg->filter('text.val')->text(), 'Valeur de la semaine en cours.');
        self::assertSame('Cette sem.', $svg->filter('text.ax.strong')->text());
        self::assertSame('Déjeuner Dîner', $page->filter('.legend-i')->text(), 'Légende : une couleur par période.');
        self::assertSame(['serie-0', 'serie-1'], $page->filter('.legend-i span')->each(static fn (Crawler $s): ?string => $s->attr('class')));
        $lignes = $page->filter('figure.fig table tr')->each(static fn (Crawler $tr): string => $tr->text());
        self::assertSame('Semaine Déjeuner Dîner Total', $lignes[0]);
        self::assertCount(13, $lignes, 'En-tête et 12 semaines.');
        self::assertSame('Semaine du 30 novembre 2026 4 0 4', $lignes[10]);
        self::assertSame('Semaine en cours 2 1 3', $lignes[12]);
        self::assertSelectorNotExists('figure.fig script');
    }

    /** Prochaines échéances : clôture, établissements, commandes, lien vers la liste filtrée ; production du jour. */
    public function testLesEcheancesEtLaProduction(): void
    {
        $jeudi = $this->repas('2026-12-17');
        $this->commandes($jeudi, 2);
        $this->commandes($jeudi, 1, validee: false);
        $this->commandes($this->repas('2026-12-16'), 3);
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion');

        $echeance = $page->filter('.ech li')->first();
        self::assertSame('e-hot', $echeance->attr('class'), 'Clôture dans 3 h : urgente.');
        self::assertSame('dans 3 h', $echeance->filter('.ech-t')->text());
        self::assertSame('Déjeuner du jeu. 17 déc.', $echeance->filter('b')->text());
        self::assertStringContainsString('Caserne Magnan', $echeance->text());
        self::assertStringContainsString('2 commandes validées · 1 brouillon clôture mer. 16 déc. à 12 h 00', $echeance->text());
        self::assertSame('/gestion/commandes/2026-S51?periode='.$this->dejeuner->getId(), $echeance->filter('a')->attr('href'));

        self::assertSelectorTextContains('.kitchen .big-n', '3 couverts · 1 établissement');
        self::assertSelectorTextContains('.kitchen', 'Déjeuner 3');
        self::assertSame(['Caserne Magnan 3'], $page->filter('.kitchen .bar-row')->each(static fn (Crawler $l): string => $l->text()));
        self::assertSame('/gestion/production', $page->filter('.kitchen .p-head a')->attr('href'));
    }

    public function testLesEtatsVides(): void
    {
        $this->navigateur->loginUser($this->admin, 'principal');

        $this->navigateur->request('GET', '/gestion');

        self::assertSelectorTextContains('.ech', 'Rien d\'urgent');
        self::assertSelectorTextContains('.ech', 'Aucune clôture dans les 48 prochaines heures.');
        self::assertSelectorTextContains('.kitchen', 'Aucune commande validée pour aujourd\'hui.');
        self::assertSelectorNotExists('.kitchen .bars');
    }

    /** Une requête par bloc : autant de requêtes avec beaucoup de données qu'avec une seule commande. */
    public function testSansRequeteN1(): void
    {
        $this->commandes($this->repas('2026-12-16'), 1);
        $this->commandes($this->repas('2026-12-17'), 1, validee: false);
        $this->navigateur->loginUser($this->admin, 'principal');
        $peu = $this->requetes();

        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        foreach (['2026-12-16', '2026-12-17', '2026-12-18'] as $date) {
            $cagnes = EtablissementFactory::createOne();
            $repas = RepasFactory::new()->publie()->pour($this->magnan, $cagnes)->create(['date' => new \DateTimeImmutable($date), 'periode' => $diner]);
            $this->commandes($repas, 3);
            CommandeFactory::new()->validee()->many(2)->create(static fn (): array => ['utilisateur' => UtilisateurFactory::new()->client($cagnes), 'repas' => $repas]);
        }
        foreach (range(1, 6) as $semaines) {
            $this->commandes($this->repas(new \DateTimeImmutable('2026-12-14')->modify('-'.$semaines.' weeks')->format('Y-m-d')), 2);
        }

        self::assertSame($peu, $this->requetes());
    }

    private function requetes(): int
    {
        $this->navigateur->enableProfiler();
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseIsSuccessful();
        $profil = $this->navigateur->getProfile();
        self::assertInstanceOf(Profile::class, $profil);
        $collecteur = $profil->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collecteur);

        return $collecteur->getQueryCount();
    }

    private function repas(string $date, ?Periode $periode = null): Repas
    {
        return RepasFactory::new()->publie()->pour($this->magnan)->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode ?? $this->dejeuner]);
    }

    private function commandes(Repas $repas, int $nombre, bool $validee = true): void
    {
        $fabrique = $validee ? CommandeFactory::new()->validee() : CommandeFactory::new();
        $fabrique->many($nombre)->create(fn (): array => ['utilisateur' => UtilisateurFactory::new()->client($this->magnan), 'repas' => $repas]);
    }
}
