<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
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
 * Synthèse de production (F5.2), un mercredi 16 décembre 2026 à 9 h (heure de Paris) : accès (chefs et
 * administrateurs), onglets avec la liste des commandes (F5.1), jour, période et établissement dans l'URL, bon de
 * cuisine (quantités par catégorie, par plat et par établissement, totaux : critère), liste nominative avec les
 * remarques (critère), menus retirés signalés (décision de F5.2), états vides, sans N+1.
 */
final class GestionProductionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;
    private Periode $dejeuner;
    private Etablissement $magnan;
    private Etablissement $cagnes;
    private Utilisateur $chef;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->cagnes = EtablissementFactory::createOne(['libelle' => 'Caserne Cagnes']);
        $this->chef = UtilisateurFactory::new()->chef()->create();
    }

    /** §5 : chefs et administrateurs ; onglets entre la liste des commandes et la synthèse. */
    public function testLAccesEtLesOnglets(): void
    {
        $this->navigateur->request('GET', '/gestion/production');
        self::assertResponseRedirects('/connexion', message: 'Anonyme.');

        $this->navigateur->loginUser(UtilisateurFactory::new()->client($this->magnan)->create(), 'principal');
        $this->navigateur->request('GET', '/gestion/production');
        self::assertResponseStatusCodeSame(403, 'Client.');

        $this->navigateur->loginUser($this->chef, 'principal');
        $page = $this->navigateur->request('GET', '/gestion/commandes');
        self::assertSame('/gestion/production', $page->selectLink('Synthèse de production')->attr('href'), 'Semaine en cours : aujourd\'hui.');
        $page = $this->navigateur->click($page->selectLink('Synthèse de production')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-grp a[aria-current="page"]', 'Commandes');
        self::assertSame('Synthèse de production', $page->filter('.tabs a.on')->text());
        self::assertSelectorTextContains('.wk-l', 'Aujourd\'hui');
        self::assertSame('2026-12-16', $page->filter('input[name="date"]')->attr('value'));
        self::assertSame('/gestion/commandes/2026-S51', $page->selectLink('Liste des commandes')->attr('href'));

        $periode = (string) $this->dejeuner->getId();
        $page = $this->navigateur->request('GET', '/gestion/commandes/2026-S53?q=martin&statut=validee&periode='.$periode);
        self::assertSame('/gestion/production?date=2026-12-28&periode='.$periode, $page->selectLink('Synthèse de production')->attr('href'), 'Autre semaine : son lundi ; période gardée, recherche et statut non.');

        $this->navigateur->loginUser(UtilisateurFactory::new()->admin()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion/production');
        self::assertResponseIsSuccessful('Administrateur.');
    }

    /** Critères : totaux = somme des commandes validées ; remarques dans la liste nominative. */
    public function testLeBonDeCuisine(): void
    {
        $repas = $this->repas('2026-12-17');
        $this->commande($repas, 'Camille', 'Martin', $this->magnan, ['Daube', 'Flan'], 'Sans sel');
        $this->commande($repas, 'Bruno', 'Alba', $this->cagnes, ['Daube']);
        $this->commande($repas, 'Alice', 'Zola', $this->magnan, ['Salade', 'Flan']);
        $this->commande($repas, 'Denis', 'Blanc', $this->magnan, ['Daube'], validee: false);
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion/production?date=2026-12-17');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-head', 'Jeudi 17 décembre 2026 · 3 couverts');
        self::assertSelectorTextContains('.wk-l', 'Demain');
        self::assertCount(1, $page->filter('section.prod'));
        $bon = $page->filter('section.prod');
        self::assertSame('Jeudi 17 décembre · Déjeuner', $bon->filter('h2')->text());
        self::assertSame('3 couverts', $bon->filter('.big-n')->text());
        self::assertSame(
            [
                ['Plat', 'Caserne Cagnes', 'Caserne Magnan', 'Total'],
                ['Entrées'],
                ['Salade', '–0', '1', '1'],
                ['Plats'],
                ['Daube', '1', '1', '2'],
                ['Desserts'],
                ['Flan', '–0', '2', '2'],
                ['Couverts', '1', '2', '3'],
            ],
            $bon->filter('.prod-t tr')->each(static fn (Crawler $tr): array => $tr->filter('th, td')->each(static fn (Crawler $c): string => $c->text())),
            'RG-11 : le brouillon de Denis ne compte pas ; totaux par établissement et général.',
        );
        self::assertSame(
            [
                ['Alba Bruno', 'Caserne Cagnes', 'Daube', '–Aucune remarque'],
                ['Martin Camille', 'Caserne Magnan', 'Daube, Flan', '« Sans sel »'],
                ['Zola Alice', 'Caserne Magnan', 'Salade, Flan', '–Aucune remarque'],
            ],
            $bon->filter('.prod-convives tbody tr')->each(static fn (Crawler $tr): array => $tr->filter('td')->each(static fn (Crawler $td): string => $td->text())),
            'Liste nominative par nom puis prénom.',
        );
        self::assertSame(['Convive', 'Établissement', 'Plats', 'Remarque'], $bon->filter('.prod-convives tbody tr')->first()->filter('td[data-l]')->each(static fn (Crawler $td): string => (string) $td->attr('data-l')), 'Cartes sur mobile.');
        self::assertSelectorNotExists('.production-retirees');
    }

    /** Filtres dans l'URL, gardés par les flèches et les onglets ; valeurs inconnues et date invalide ignorées. */
    public function testLesFiltres(): void
    {
        $diner = PeriodeFactory::createOne(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
        PeriodeFactory::createOne(['libelle' => 'Goûter', 'actif' => false]);
        EtablissementFactory::createOne(['libelle' => 'Caserne fermée', 'actif' => false]);
        $repas = $this->repas('2026-12-16');
        $this->commande($repas, 'Camille', 'Martin', $this->magnan, ['Daube']);
        $this->commande($repas, 'Bruno', 'Alba', $this->cagnes, ['Flan']);
        $this->commande($this->repas('2026-12-16', $diner), 'Chloé', 'Roux', $this->magnan, ['Salade']);
        $this->navigateur->loginUser($this->chef, 'principal');
        $filtres = 'periode='.$this->dejeuner->getId().'&etablissement='.$this->magnan->getId();

        $page = $this->navigateur->request('GET', '/gestion/production?date=2026-12-16&'.$filtres);

        self::assertResponseIsSuccessful();
        self::assertSame(['Déjeuner'], $page->filter('section.prod h2')->each(static fn (Crawler $h): string => explode(' · ', $h->text())[1]));
        self::assertSame(['Martin Camille'], $page->filter('.prod-convives tbody td:first-child')->each(static fn (Crawler $td): string => $td->text()));
        self::assertSame(['Plat', 'Caserne Magnan', 'Total'], $page->filter('.prod-t thead th')->each(static fn (Crawler $th): string => $th->text()));
        self::assertSame(['Toutes les périodes', 'Déjeuner', 'Dîner'], $page->filter('select[name="periode"] option')->each(static fn (Crawler $o): string => $o->text()), 'RG-19.');
        self::assertSame(['Tous les établissements', 'Caserne Cagnes', 'Caserne Magnan'], $page->filter('select[name="etablissement"] option')->each(static fn (Crawler $o): string => $o->text()), 'RG-19.');
        self::assertSame((string) $this->magnan->getId(), $page->filter('select[name="etablissement"] option[selected]')->attr('value'));
        self::assertSame('/gestion/production?date=2026-12-15&'.$filtres, $page->filter('.weeknav a')->eq(0)->attr('href'));
        self::assertSame('/gestion/production?date=2026-12-17&'.$filtres, $page->filter('.weeknav a')->eq(1)->attr('href'));
        self::assertSame('/gestion/commandes/2026-S51?'.$filtres, $page->selectLink('Liste des commandes')->attr('href'));

        $page = $this->navigateur->request('GET', '/gestion/production');
        self::assertSame(['Déjeuner', 'Dîner'], $page->filter('section.prod h2')->each(static fn (Crawler $h): string => explode(' · ', $h->text())[1]), 'Toutes les périodes : un bon par période.');
        self::assertSelectorTextContains('.g-head', '3 couverts');

        $page = $this->navigateur->request('GET', '/gestion/production?date=2026-02-30&periode=999&etablissement=abc');
        self::assertResponseIsSuccessful('Valeurs inconnues ignorées.');
        self::assertSelectorTextContains('.wk-l', 'Aujourd\'hui');
        self::assertSame('2026-12-16', $page->filter('input[name="date"]')->attr('value'));
        self::assertCount(2, $page->filter('section.prod'));

        $page = $this->navigateur->request('GET', '/gestion/production?date=2026-12-20');
        self::assertSelectorTextContains('.wk-l', 'Dimanche 20 décembre');
        self::assertSelectorTextContains('.panel', 'Rien à produire pour ce jour');
        self::assertSame('/gestion/production', $page->selectLink('Revenir à aujourd\'hui')->attr('href'));
    }

    /** Décision de F5.2 : les commandes validées d'un menu retiré ne sont pas comptées, mais signalées. */
    public function testLesMenusRetiresSontSignales(): void
    {
        $this->commande($this->repas('2026-12-16'), 'Camille', 'Martin', $this->magnan, ['Daube']);
        $diner = PeriodeFactory::createOne(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
        $this->commande($this->repas('2026-12-16', $diner, publie: false), 'Bruno', 'Alba', $this->magnan, ['Flan']);
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion/production');

        self::assertSelectorTextContains('.production-retirees', '1 commande validée d\'un menu retiré (repas dépublié, retiré à l\'établissement ou période suspendue) n\'est pas comptée.');
        self::assertSame('/gestion/commandes/2026-S51?statut=validee', $page->filter('.production-retirees a')->attr('href'));
        self::assertSame(['Déjeuner'], $page->filter('section.prod h2')->each(static fn (Crawler $h): string => explode(' · ', $h->text())[1]));
        self::assertSelectorTextContains('.g-head', '1 couvert');
    }

    /** Autant de requêtes pour une commande que pour vingt (pas de N+1). */
    public function testSansRequeteN1(): void
    {
        $repas = $this->repas('2026-12-16');
        $this->commande($repas, 'Camille', 'Martin', $this->magnan, ['Daube', 'Flan']);
        $this->navigateur->loginUser($this->chef, 'principal');
        $pourUne = $this->requetes();

        foreach (range(1, 19) as $numero) {
            $this->commande($repas, 'Convive', \sprintf('Nom %02d', $numero), 0 === $numero % 2 ? $this->magnan : $this->cagnes, ['Salade', 'Daube']);
        }
        self::assertSame($pourUne, $this->requetes());
        self::assertSelectorTextContains('.g-head', '20 couverts');
    }

    private function requetes(): int
    {
        $this->navigateur->enableProfiler();
        $this->navigateur->request('GET', '/gestion/production');
        self::assertResponseIsSuccessful();
        $profil = $this->navigateur->getProfile();
        self::assertInstanceOf(Profile::class, $profil);
        $collecteur = $profil->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collecteur);

        return $collecteur->getQueryCount();
    }

    /** Un repas de ce jour pour les deux casernes : salade, daube et flan. */
    private function repas(string $date, ?Periode $periode = null, bool $publie = true): Repas
    {
        return RepasFactory::new()->avecPlats(
            PlatFactory::findOrCreate(['libelle' => 'Daube', 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 2])]),
            PlatFactory::findOrCreate(['libelle' => 'Salade', 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Entrées', 'position' => 1])]),
            PlatFactory::findOrCreate(['libelle' => 'Flan', 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 3])]),
        )->pour($this->magnan, $this->cagnes)->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode ?? $this->dejeuner, 'publie' => $publie]);
    }

    /**
     * @param list<string> $plats
     */
    private function commande(Repas $repas, string $prenom, string $nom, Etablissement $etablissement, array $plats, ?string $remarque = null, bool $validee = true): Commande
    {
        $choisis = array_values(array_filter(
            $repas->getPlatsProposes()->toArray(),
            static fn ($propose): bool => \in_array($propose->getPlat()->getLibelle(), $plats, true),
        ));
        $fabrique = CommandeFactory::new()->avecPlats(...$choisis);

        return ($validee ? $fabrique->validee() : $fabrique)->create([
            'utilisateur' => UtilisateurFactory::new()->client($etablissement)->create(['prenom' => $prenom, 'nom' => $nom]),
            'repas' => $repas,
            'remarque' => $remarque,
        ]);
    }
}
