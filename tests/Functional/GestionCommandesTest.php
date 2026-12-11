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
 * Liste des commandes de la gestion (F5.1), un mercredi 16 décembre 2026 à 9 h (heure de Paris), déjeuners à 12 h avec
 * 24 h de délai : accès (chefs et administrateurs), navigation, tableau et états, onglets de statut, recherche et
 * filtres conservés dans l'URL (critère), semaines, 50 commandes par page sans N+1 (critère), cartes sur mobile, détail
 * en lecture seule.
 */
final class GestionCommandesTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;
    private Periode $dejeuner;
    private Etablissement $magnan;
    private Utilisateur $camille;
    private Utilisateur $chef;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->camille = UtilisateurFactory::new()->client($this->magnan)->create(['prenom' => 'Camille', 'nom' => 'Martin']);
        $this->chef = UtilisateurFactory::new()->chef()->create();
    }

    /** §5 : chefs et administrateurs ; « Commandes » dans la barre latérale (« Menus » reste aux administrateurs). */
    public function testLAccesEtLaNavigation(): void
    {
        $commande = $this->commande($this->camille, '2026-12-17', 'validee');
        foreach (['/gestion/commandes', '/gestion/commandes/2026-S51', '/gestion/commandes/'.$commande->getId()] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/connexion', message: 'Anonyme : '.$adresse);
        }

        $this->navigateur->loginUser($this->camille, 'principal');
        foreach (['/gestion/commandes', '/gestion/commandes/'.$commande->getId()] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame(403, 'Client, même propriétaire : '.$adresse);
        }

        $this->navigateur->loginUser($this->chef, 'principal');
        $this->navigateur->request('GET', '/gestion');
        $page = $this->navigateur->clickLink('Commandes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-grp a[aria-current="page"]', 'Commandes');
        self::assertSelectorNotExists('.g-side a[href="/gestion/planning"]');
        self::assertSame('Liste des commandes', $page->filter('.tabs a.on')->text());
        self::assertSame('true', $page->filter('.tabs a.inactif')->attr('aria-disabled'), 'Synthèse de production : F5.2.');
        self::assertNull($page->filter('.tabs a.inactif')->attr('href'));

        $this->navigateur->loginUser(UtilisateurFactory::new()->admin()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion/commandes');
        self::assertResponseIsSuccessful();
        self::assertSame(['Commandes', 'Menus'], $this->navigateur->getCrawler()->filter('.g-grp')->eq(1)->filter('a')->each(static fn (Crawler $a): string => trim($a->text())));
    }

    /** Colonnes, états (« Non validée à temps », « Menu retiré »), remarque, ordre, semaine courante seulement. */
    public function testLeTableauDesCommandes(): void
    {
        $bruno = UtilisateurFactory::new()->client($this->magnan)->create(['prenom' => 'Bruno', 'nom' => 'Alba']);
        $validee = $this->commande($this->camille, '2026-12-17', 'validee', ['remarque' => 'Sans sel']);
        $nonValidee = $this->commande($bruno, '2026-12-16', 'brouillon');
        $annulee = $this->commande($bruno, '2026-12-18', 'annulee');
        $retiree = $this->commande($this->camille, '2026-12-19', 'brouillon', publie: false);
        $this->commande($this->camille, '2026-12-21', 'validee');
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-head', 'Semaine du 14 décembre 2026 · 4 commandes · 1 validée');
        self::assertSame(['Tous 4', 'Brouillons 2', 'Validées 1', 'Annulées 1'], $page->filter('.seg a')->each(static fn (Crawler $a): string => $a->text()));
        $lignes = $page->filter('.commandes-t tbody tr');
        self::assertSame(
            [(string) $nonValidee->getId(), (string) $validee->getId(), (string) $annulee->getId(), (string) $retiree->getId()],
            $lignes->each(static fn (Crawler $tr): string => trim(str_replace('Voir la commande n°', '', $tr->filter('td')->eq(0)->text()))),
            'Par repas.',
        );
        $ligne = $lignes->eq(1);
        self::assertSame('/gestion/commandes/'.$validee->getId(), $ligne->filter('a')->attr('href'));
        self::assertSame('detail-commande', $ligne->filter('a')->attr('data-turbo-frame'));
        self::assertSame('Camille Martin « Sans sel »', $ligne->filter('td')->eq(1)->text());
        self::assertSame('Caserne Magnan', $ligne->filter('td')->eq(2)->text());
        self::assertSame('Jeudi 17 décembre Déjeuner · 12 h 00', $ligne->filter('td')->eq(3)->text());
        self::assertSame('Daube 17, Flan 17', $ligne->filter('td')->eq(4)->text(), 'Dans l\'ordre des catégories.');
        self::assertSame('Validée', $ligne->filter('td')->eq(5)->text());
        self::assertSame('Non validée à temps', $lignes->eq(0)->filter('td')->eq(5)->text());
        self::assertStringContainsString('cancel', (string) $lignes->eq(0)->attr('class'));
        self::assertSame('Annulée', $lignes->eq(2)->filter('td')->eq(5)->text());
        self::assertSame('Brouillon Menu retiré', $lignes->eq(3)->filter('td')->eq(5)->text());
        self::assertSame(['Convive', 'Établissement', 'Date et période', 'Composition', 'Statut'], $ligne->filter('td[data-l]')->each(static fn (Crawler $td): string => (string) $td->attr('data-l')), 'Cartes sur mobile.');
    }

    /** Critère : filtres conservés dans l'URL (onglets, semaines, « Aller à la semaine du… », pagination, effacer). */
    public function testLesFiltresSontConservesDansLAdresse(): void
    {
        $diner = PeriodeFactory::createOne(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
        PeriodeFactory::createOne(['libelle' => 'Goûter', 'actif' => false]);
        EtablissementFactory::createOne(['libelle' => 'Caserne fermée', 'actif' => false]);
        $validee = $this->commande($this->camille, '2026-12-17', 'validee');
        $this->commande($this->camille, '2026-12-18', 'brouillon');
        $this->commande(UtilisateurFactory::new()->client($this->magnan)->create(['nom' => 'Alba']), '2026-12-17', 'validee');
        $this->commande($this->camille, '2026-12-17', 'validee', periode: $diner);
        $this->navigateur->loginUser($this->chef, 'principal');
        $periode = $this->dejeuner->getId();
        $filtres = 'q=martin&periode='.$periode.'&etablissement='.$this->magnan->getId();

        $page = $this->navigateur->request('GET', '/gestion/commandes?'.$filtres.'&statut=validee');

        self::assertResponseIsSuccessful();
        self::assertSame([(string) $validee->getId()], $page->filter('.commandes-t tbody td.mono')->each(static fn (Crawler $td): string => trim(str_replace('Voir la commande n°', '', $td->text()))));
        self::assertSame('martin', $page->filter('input[name="q"]')->attr('value'));
        self::assertSame((string) $periode, $page->filter('select[name="periode"] option[selected]')->attr('value'));
        self::assertSame(['Toutes les périodes', 'Déjeuner', 'Dîner'], $page->filter('select[name="periode"] option')->each(static fn (Crawler $o): string => $o->text()), 'RG-19.');
        self::assertSame(['Tous les établissements', 'Caserne Magnan'], $page->filter('select[name="etablissement"] option')->each(static fn (Crawler $o): string => $o->text()), 'RG-19.');
        self::assertSame('validee', $page->filter('form[role="search"] input[type="hidden"][name="statut"]')->attr('value'));
        self::assertSame('/gestion/commandes/2026-S51', $page->filter('form[role="search"]')->attr('action'));
        self::assertSame(['Tous 2', 'Brouillons 1', 'Validées 1', 'Annulées 0'], $page->filter('.seg a')->each(static fn (Crawler $a): string => $a->text()));
        self::assertSame('/gestion/commandes/2026-S51?'.$filtres.'&statut=brouillon', $page->filter('.seg a')->eq(1)->attr('href'));
        self::assertSame('/gestion/commandes/2026-S51?'.$filtres, $page->filter('.seg a')->eq(0)->attr('href'));
        self::assertSame('/gestion/commandes/2026-S52?'.$filtres.'&statut=validee', $page->filter('.weeknav a')->eq(1)->attr('href'));
        self::assertSame(['q' => 'martin', 'periode' => (string) $periode, 'etablissement' => (string) $this->magnan->getId(), 'statut' => 'validee'], array_combine(
            $page->filter('.weekjump input[type="hidden"]')->each(static fn (Crawler $i): string => (string) $i->attr('name')),
            $page->filter('.weekjump input[type="hidden"]')->each(static fn (Crawler $i): string => (string) $i->attr('value')),
        ));
        self::assertSame('/gestion/commandes/2026-S51', $page->selectLink('Effacer les filtres')->attr('href'));

        $this->navigateur->request('GET', '/gestion/commandes?date=2026-12-24&q=martin&statut=validee');
        self::assertResponseRedirects('/gestion/commandes/2026-S52?q=martin&statut=validee');
        $this->navigateur->request('GET', '/gestion/commandes?date=2026-02-30&q=martin');
        self::assertResponseRedirects('/gestion/commandes?q=martin', message: 'Date invalide : semaine en cours.');
        $this->navigateur->request('GET', '/gestion/commandes/2026-S54');
        self::assertResponseStatusCodeSame(404);

        $page = $this->navigateur->request('GET', '/gestion/commandes?statut=inconnu&periode=999&etablissement=abc');
        self::assertResponseIsSuccessful('Valeurs inconnues ignorées.');
        self::assertCount(4, $page->filter('.commandes-t tbody tr'));
    }

    /** Une autre semaine, vide ou non ; états vides. */
    public function testLesSemainesEtLesEtatsVides(): void
    {
        $this->commande($this->camille, '2026-12-08', 'validee');
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion/commandes');
        self::assertSelectorTextContains('.wk-l', 'Cette semaine');
        self::assertSelectorTextContains('.panel', 'Aucune commande pour les repas de cette semaine.');

        $page = $this->navigateur->click($page->filter('.weeknav a')->eq(0)->link());
        self::assertSelectorTextContains('.wk-l', 'Semaine dernière');
        self::assertCount(1, $page->filter('.commandes-t tbody tr'), 'Pas de limite vers le passé.');

        $this->navigateur->request('GET', '/gestion/commandes?q=personne');
        self::assertSelectorTextContains('.panel', 'Aucune commande ne correspond à ces filtres.');
        self::assertSelectorExists('.panel a[href="/gestion/commandes/2026-S51"]');
    }

    /** Critère : 50 commandes par page, sans requête N+1 (autant de requêtes pour 50 commandes que pour une). */
    public function testCinquanteCommandesParPageSansN1(): void
    {
        $repas = $this->repas('2026-12-17');
        foreach (range(1, 52) as $numero) {
            $convive = UtilisateurFactory::new()->client($this->magnan)->create(['nom' => \sprintf('Convive %02d', $numero)]);
            CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray())->validee()->create(['utilisateur' => $convive, 'repas' => $repas]);
        }
        $this->navigateur->loginUser($this->chef, 'principal');

        $requetes = function (string $adresse): int {
            $this->navigateur->enableProfiler();
            $page = $this->navigateur->request('GET', $adresse);
            self::assertResponseIsSuccessful();
            $profil = $this->navigateur->getProfile();
            self::assertInstanceOf(Profile::class, $profil);
            $collecteur = $profil->getCollector('db');
            self::assertInstanceOf(DoctrineDataCollector::class, $collecteur);
            $this->lignes = $page->filter('.commandes-t tbody tr')->count();
            $this->pagination = $page->filter('.pager')->count() > 0 ? $page->filter('.pager .muted')->text() : '';

            return $collecteur->getQueryCount();
        };

        $pourCinquante = $requetes('/gestion/commandes');
        self::assertSame(50, $this->lignes);
        self::assertSame('Page 1 sur 2 · 52 éléments', $this->pagination);
        $pourUne = $requetes('/gestion/commandes?q=Convive%2001');
        self::assertSame(1, $this->lignes);
        self::assertSame($pourUne, $pourCinquante, 'Pas de requête par ligne.');

        $page = $this->navigateur->request('GET', '/gestion/commandes/2026-S51?page=2');
        self::assertCount(2, $page->filter('.commandes-t tbody tr'));
        self::assertSame('/gestion/commandes/2026-S51?page=1', $page->filter('.pager a[rel="prev"]')->attr('href'));
        $page = $this->navigateur->request('GET', '/gestion/commandes/2026-S51?page=9');
        self::assertCount(2, $page->filter('.commandes-t tbody tr'), 'Page trop grande : la dernière.');
    }

    /** Détail en lecture seule, quel que soit le convive ; dans un dialogue (Turbo Frame) ou seul. */
    public function testLeDetailDUneCommande(): void
    {
        $commande = $this->commande($this->camille, '2026-12-17', 'validee', ['remarque' => 'Sans sel']);
        $this->navigateur->loginUser($this->chef, 'principal');

        $page = $this->navigateur->request('GET', '/gestion/commandes/'.$commande->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-grp a[aria-current="page"]', 'Commandes');
        self::assertSame('/gestion/commandes/2026-S51', $page->filter('.retour a')->attr('href'));
        $detail = $page->filter('turbo-frame#detail-commande');
        self::assertStringContainsString('Commande n° '.$commande->getId(), $detail->filter('.eyebrow')->text());
        self::assertSame('Jeudi 17 décembre · Déjeuner', $detail->filter('h1')->text());
        self::assertSame('Validée Caserne Magnan · 12 h 00', $detail->filter('.od-head')->text());
        self::assertStringContainsString('Camille Martin · '.$this->camille->getEmail(), $detail->filter('.od-meta')->first()->text());
        self::assertSame(['Daube 17', 'Flan 17'], $detail->filter('.od-list li > span:last-child')->each(static fn (Crawler $s): string => $s->filter('small')->count() ? trim(str_replace($s->filter('small')->text(), '', $s->text())) : $s->text()));
        self::assertStringContainsString('« Sans sel »', $detail->text());
        self::assertSame(['Commande créée', 'Commande validée'], $detail->filter('.timeline b')->each(static fn (Crawler $b): string => $b->text()));
        self::assertSelectorNotExists('.m-foot', 'Lecture seule.');
        self::assertSelectorNotExists('turbo-frame form', 'Aucune action.');

        $this->navigateur->request('GET', '/gestion/commandes/999999');
        self::assertResponseStatusCodeSame(404);
    }

    private int $lignes = 0;
    private string $pagination = '';

    /** @var array<string, Repas> repas déjà créés, par date et période */
    private array $repas = [];

    /** Un repas par date et période (un seul par établissement, §6), avec une daube et un flan du jour. */
    private function repas(string $date, ?Periode $periode = null, bool $publie = true): Repas
    {
        $periode ??= $this->dejeuner;
        $jour = (new \DateTimeImmutable($date))->format('j');

        return $this->repas[$date.'-'.$periode->getId()] ??= RepasFactory::new()->avecPlats(
            PlatFactory::findOrCreate(['libelle' => 'Flan '.$jour, 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 2])]),
            PlatFactory::findOrCreate(['libelle' => 'Daube '.$jour, 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 1])]),
        )->pour($this->magnan)->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode, 'publie' => $publie]);
    }

    /**
     * @param 'validee'|'annulee'|'brouillon' $statut
     * @param array<string, mixed>            $attributs
     */
    private function commande(Utilisateur $convive, string $date, string $statut, array $attributs = [], bool $publie = true, ?Periode $periode = null): Commande
    {
        $repas = $this->repas($date, $periode, $publie);
        $fabrique = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray());
        $fabrique = match ($statut) {
            'validee' => $fabrique->validee(),
            'annulee' => $fabrique->annulee(),
            'brouillon' => $fabrique,
        };

        return $fabrique->create(['utilisateur' => $convive, 'repas' => $repas] + $attributs);
    }
}
