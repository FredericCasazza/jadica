<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Form\Donnees\FiltreProduction;
use App\Service\SyntheseProduction;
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
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Impression et exports (F5.3), un mercredi 16 décembre 2026 à 9 h (heure de Paris) : accès (chefs et administrateurs),
 * boutons avec les filtres de la page, CSV de la liste filtrée (toutes les pages, statut compris : décision de F5.3),
 * CSV de la synthèse (quantités puis liste nominative), PDF A4 de la synthèse (un bon par page, paysage au-delà de cinq
 * établissements), sans N+1.
 */
final class GestionExportsTest extends WebTestCase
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

    /** §5 : imprimer et exporter, pour les chefs et les administrateurs seulement. */
    public function testLAcces(): void
    {
        $adresses = ['/gestion/commandes/2026-S51/export.csv', '/gestion/production/export.csv', '/gestion/production/export.pdf'];
        foreach ($adresses as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/connexion', message: 'Anonyme : '.$adresse);
        }

        $this->navigateur->loginUser(UtilisateurFactory::new()->client($this->magnan)->create(), 'principal');
        foreach ($adresses as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame(403, 'Client : '.$adresse);
        }

        foreach ([$this->chef, UtilisateurFactory::new()->admin()->create()] as $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            foreach ($adresses as $adresse) {
                $this->navigateur->request('GET', $adresse);
                self::assertResponseIsSuccessful($adresse);
            }
        }

        $this->navigateur->request('GET', '/gestion/commandes/2026-S54/export.csv');
        self::assertResponseStatusCodeSame(404, 'Semaine inexistante.');
    }

    /** Les boutons reprennent les filtres de la page ; ils n'apparaissent que s'il y a quelque chose à exporter. */
    public function testLesBoutonsGardentLesFiltres(): void
    {
        $this->navigateur->loginUser($this->chef, 'principal');
        $this->navigateur->request('GET', '/gestion/commandes');
        self::assertSelectorNotExists('a[href*="export.csv"]', 'Semaine sans commande.');
        $this->navigateur->request('GET', '/gestion/production?date=2026-12-17');
        self::assertSelectorNotExists('[data-controller="impression"]', 'Jour sans commande.');
        self::assertSelectorNotExists('a[href*="/gestion/production/export"]');

        $this->commande($this->repas('2026-12-17'), 'Camille', 'Martin', $this->magnan, ['Daube']);
        $periode = (string) $this->dejeuner->getId();
        $etablissement = (string) $this->magnan->getId();

        $page = $this->navigateur->request('GET', '/gestion/commandes/2026-S51?q=martin&statut=validee&periode='.$periode);
        self::assertSame(
            '/gestion/commandes/2026-S51/export.csv?q=martin&periode='.$periode.'&statut=validee',
            $page->selectLink('Exporter')->attr('href'),
        );

        $page = $this->navigateur->request('GET', '/gestion/production?date=2026-12-17&etablissement='.$etablissement);
        self::assertSame('Imprimer', $page->filter('button[data-controller="impression"]')->text());
        self::assertSame('impression#imprimer', $page->filter('button[data-controller="impression"]')->attr('data-action'));
        self::assertSame('/gestion/production/export.pdf?date=2026-12-17&etablissement='.$etablissement, $page->selectLink('PDF')->attr('href'));
        self::assertSame('/gestion/production/export.csv?date=2026-12-17&etablissement='.$etablissement, $page->selectLink('CSV')->attr('href'));
    }

    /** CSV de la liste : la liste filtrée, toutes les pages, une ligne par commande ; s'ouvre dans Excel (critère). */
    public function testLeCsvDeLaListe(): void
    {
        $repas = $this->repas('2026-12-17');
        $this->commande($repas, 'Camille', 'Martin', $this->magnan, ['Flan', 'Daube'], '=Sans sel');
        $this->commande($repas, 'Bruno', 'Alba', $this->cagnes, ['Daube'], validee: false);
        $this->commande($this->repas('2026-12-08'), 'Alice', 'Zola', $this->magnan, ['Salade'], validee: false);
        $this->navigateur->loginUser($this->chef, 'principal');

        $this->navigateur->request('GET', '/gestion/commandes/2026-S51/export.csv');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=commandes-2026-S51.csv');
        $lignes = $this->csv();
        $martin = $this->numero('Martin');
        $alba = $this->numero('Alba');
        self::assertSame(
            [
                ['N°', 'Date', 'Période', 'Établissement', 'Nom', 'Prénom', 'Plats', 'Statut', 'Remarque'],
                [$alba, '17/12/2026', 'Déjeuner', 'Caserne Cagnes', 'Alba', 'Bruno', 'Daube', 'Brouillon', ''],
                [$martin, '17/12/2026', 'Déjeuner', 'Caserne Magnan', 'Martin', 'Camille', 'Daube, Flan', 'Validée', "'=Sans sel"],
            ],
            $lignes,
            'Semaine 51 seulement, tous statuts, plats dans l\'ordre des catégories, formule neutralisée.',
        );

        $this->navigateur->request('GET', '/gestion/commandes/2026-S51/export.csv?statut=validee&etablissement='.$this->magnan->getId());
        self::assertSame([$martin], array_column(\array_slice($this->csv(), 1), 0), 'Filtres de la liste, statut compris.');

        $this->navigateur->request('GET', '/gestion/commandes/2026-S51/export.csv?q=zola');
        self::assertCount(1, $this->csv(), 'Recherche sans résultat : l\'en-tête seul.');

        $this->navigateur->request('GET', '/gestion/commandes/2026-S50/export.csv');
        self::assertSame('Non validée à temps', $this->csv()[1][7] ?? null, 'Autre semaine ; un brouillon passé n\'est pas servi (RG-11).');
    }

    /** CSV de la liste : toutes les pages (plus de 50 commandes), sans requête N+1. */
    public function testLeCsvDeLaListeContientToutesLesPagesSansN1(): void
    {
        $repas = $this->repas('2026-12-17');
        foreach (range(1, 52) as $numero) {
            $convive = UtilisateurFactory::new()->client($this->magnan)->create(['nom' => \sprintf('Convive %02d', $numero)]);
            CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray())->validee()->create(['utilisateur' => $convive, 'repas' => $repas]);
        }
        $this->navigateur->loginUser($this->chef, 'principal');

        $pourToutes = $this->requetes('/gestion/commandes/2026-S51/export.csv');
        self::assertCount(53, $this->csv(), 'En-tête et 52 commandes.');
        self::assertSame('Convive 52', $this->csv()[52][4]);
        $pourUne = $this->requetes('/gestion/commandes/2026-S51/export.csv?q=Convive%2001');
        self::assertCount(2, $this->csv());
        self::assertSame($pourUne, $pourToutes);
    }

    /** CSV de la synthèse : quantités par plat et par établissement, couverts, puis liste nominative (décision de F5.3). */
    public function testLeCsvDeLaSynthese(): void
    {
        $soir = PeriodeFactory::new()->diner()->create();
        $repas = $this->repas('2026-12-17');
        $this->commande($repas, 'Camille', 'Martin', $this->magnan, ['Daube', 'Flan'], 'Sans sel');
        $this->commande($repas, 'Bruno', 'Alba', $this->cagnes, ['Daube']);
        $this->commande($repas, 'Denis', 'Blanc', $this->magnan, ['Salade'], validee: false);
        $this->commande($this->repas('2026-12-17', $soir), 'Alice', 'Zola', $this->magnan, ['Salade']);
        $this->navigateur->loginUser($this->chef, 'principal');

        $this->navigateur->request('GET', '/gestion/production/export.csv?date=2026-12-17');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=production-2026-12-17.csv');
        self::assertSame(
            [
                ['Synthèse de production', '17/12/2026'],
                [''],
                ['Période', 'Catégorie', 'Plat', 'Caserne Cagnes', 'Caserne Magnan', 'Total'],
                ['Déjeuner', 'Plats', 'Daube', '1', '1', '2'],
                ['Déjeuner', 'Desserts', 'Flan', '0', '1', '1'],
                ['Déjeuner', 'Couverts', '', '1', '1', '2'],
                ['Dîner', 'Entrées', 'Salade', '0', '1', '1'],
                ['Dîner', 'Couverts', '', '0', '1', '1'],
                [''],
                ['Liste nominative'],
                ['Période', 'Nom', 'Prénom', 'Établissement', 'Plats', 'Remarque'],
                ['Déjeuner', 'Alba', 'Bruno', 'Caserne Cagnes', 'Daube', ''],
                ['Déjeuner', 'Martin', 'Camille', 'Caserne Magnan', 'Daube, Flan', 'Sans sel'],
                ['Dîner', 'Zola', 'Alice', 'Caserne Magnan', 'Salade', ''],
            ],
            $this->csv(),
            'RG-11 : le brouillon de Denis n\'est pas compté ; les totaux sont ceux de l\'écran.',
        );

        $this->navigateur->request('GET', '/gestion/production/export.csv?date=2026-12-17&periode='.$soir->getId().'&etablissement=inconnu');
        self::assertSame(['Dîner', 'Entrées', 'Salade', '1', '1'], $this->csv()[3], 'Filtres de la synthèse ; valeur inconnue ignorée.');

        $this->navigateur->request('GET', '/gestion/production/export.csv?date=pas-une-date');
        self::assertSame(['Synthèse de production', '16/12/2026'], $this->csv()[0], 'Date invalide : aujourd\'hui.');
        self::assertCount(6, $this->csv(), 'Jour sans commande : les en-têtes seuls.');
    }

    /** Critère : le PDF tient sur des pages A4 lisibles ; un bon par page ; paysage au-delà de cinq établissements. */
    public function testLePdfDeLaSynthese(): void
    {
        $soir = PeriodeFactory::new()->diner()->create();
        $this->commande($this->repas('2026-12-17'), 'Camille', 'Martin', $this->magnan, ['Daube']);
        $this->commande($this->repas('2026-12-17', $soir), 'Alice', 'Zola', $this->magnan, ['Salade']);
        $this->navigateur->loginUser($this->chef, 'principal');

        $this->navigateur->request('GET', '/gestion/production/export.pdf?date=2026-12-17');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=production-2026-12-17.pdf');
        $pdf = (string) $this->navigateur->getInternalResponse()->getContent();
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(2, $this->pages($pdf), 'Un bon par période, chacun sur sa page.');
        self::assertStringContainsString('/MediaBox [0.000 0.000 595.280 841.890]', $pdf, 'A4 portrait.');

        $this->navigateur->request('GET', '/gestion/production/export.pdf?date=2026-12-18');
        self::assertSame(1, $this->pages((string) $this->navigateur->getInternalResponse()->getContent()), 'Jour sans commande : une page.');

        $casernes = array_map(static fn (int $numero): Etablissement => EtablissementFactory::createOne(['libelle' => 'Caserne '.$numero]), range(1, 6));
        $repas = $this->repas('2026-12-19', null, ...$casernes);
        foreach ($casernes as $numero => $caserne) {
            $this->commande($repas, 'Convive', 'N'.$numero, $caserne, ['Daube']);
        }
        $this->navigateur->request('GET', '/gestion/production/export.pdf?date=2026-12-19');
        self::assertStringContainsString('/MediaBox [0.000 0.000 841.890 595.280]', (string) $this->navigateur->getInternalResponse()->getContent(), 'Six établissements : paysage.');
    }

    /** Contenu du PDF (le flux PDF est compressé) : bon de cuisine, liste nominative et remarques, comme à l'écran. */
    public function testLeContenuDuPdf(): void
    {
        $repas = $this->repas('2026-12-17');
        $this->commande($repas, 'Camille', 'Martin', $this->magnan, ['Daube', 'Flan'], 'Sans sel');
        $this->commande($repas, 'Bruno', 'Alba', $this->cagnes, ['Daube']);
        $this->commande($repas, 'Denis', 'Blanc', $this->magnan, ['Salade'], validee: false);
        $jour = new \DateTimeImmutable('2026-12-17');
        $twig = self::getContainer()->get(Environment::class);
        $synthese = self::getContainer()->get(SyntheseProduction::class);

        $html = $twig->render('gestion/production/pdf.html.twig', ['jour' => $jour, 'filtre' => new FiltreProduction(), ...$synthese->construire(new FiltreProduction(), $jour)]);

        $page = new Crawler($html);
        self::assertSame('Jeudi 17 décembre 2026 · Déjeuner', $page->filter('h1')->text());
        self::assertSame('2 couverts', $page->filter('.couverts')->text());
        self::assertSame(
            ['Plat Caserne Cagnes Caserne Magnan Total', 'Plats', 'Daube 1 1 2', 'Desserts', 'Flan – 1 1', 'Couverts 1 1 2'],
            $page->filter('table.donnees')->eq(0)->filter('tr')->each(static fn (Crawler $tr): string => $tr->text()),
            'RG-11 : sans le brouillon de Denis.',
        );
        self::assertSame(
            ['Convive Établissement Plats Remarque', 'Alba Bruno Caserne Cagnes Daube –', 'Martin Camille Caserne Magnan Daube, Flan « Sans sel »'],
            $page->filter('table.donnees')->eq(1)->filter('tr')->each(static fn (Crawler $tr): string => $tr->text()),
        );
        self::assertStringNotContainsString('http', (string) preg_replace('/<!--.*?-->/s', '', $html), 'Aucune ressource distante.');
    }

    /**
     * Revue de F5.3 : une commande validée d'un menu retiré (décision de F5.2) figure dans le CSV de la liste avec la
     * mention « Menu retiré », mais n'est comptée ni dans le CSV ni dans le PDF de la synthèse, qui la signale.
     */
    public function testLesMenusRetiresDansLesExports(): void
    {
        $this->commande($this->repas('2026-12-17'), 'Camille', 'Martin', $this->magnan, ['Daube']);
        $repasRetire = $this->repas('2026-12-17', PeriodeFactory::new()->diner()->create());
        $repasRetire->setPublie(false);
        $this->commande($repasRetire, 'Bruno', 'Alba', $this->magnan, ['Flan']);
        $this->navigateur->loginUser($this->chef, 'principal');

        $this->navigateur->request('GET', '/gestion/commandes/2026-S51/export.csv');
        self::assertSame(['Validée', 'Validée · Menu retiré'], array_column(\array_slice($this->csv(), 1), 7), 'Martin (déjeuner), puis Alba (dîner, menu retiré).');

        $this->navigateur->request('GET', '/gestion/production/export.csv?date=2026-12-17');
        $lignes = $this->csv();
        self::assertNotContains('Flan', array_column($lignes, 2), 'RG-11, décision de F5.2 : non comptée.');
        self::assertNotContains('Alba', array_column($lignes, 1), 'Absente de la liste nominative.');

        $synthese = self::getContainer()->get(SyntheseProduction::class)->construire(new FiltreProduction(), new \DateTimeImmutable('2026-12-17'));
        $html = self::getContainer()->get(Environment::class)->render('gestion/production/pdf.html.twig', ['jour' => new \DateTimeImmutable('2026-12-17'), 'filtre' => new FiltreProduction(), ...$synthese]);
        self::assertStringContainsString('1 commande validée d\'un menu retiré', (new Crawler($html))->filter('.alerte')->text(), 'Signalée dans le PDF.');
    }

    /**
     * Contenu du dernier CSV reçu, sans le BOM.
     *
     * @return list<list<string>>
     */
    private function csv(): array
    {
        $contenu = (string) $this->navigateur->getInternalResponse()->getContent();
        self::assertStringStartsWith("\u{FEFF}", $contenu);
        $flux = fopen('php://memory', 'r+');
        \assert(false !== $flux);
        fwrite($flux, substr($contenu, 3));
        rewind($flux);
        $lignes = [];
        while (false !== ($ligne = fgetcsv($flux, separator: ';', escape: ''))) {
            $lignes[] = array_map(static fn (?string $cellule): string => (string) $cellule, $ligne);
        }
        fclose($flux);

        return $lignes;
    }

    private function pages(string $pdf): int
    {
        return (int) preg_match_all('#/Type /Page\b(?!s)#', $pdf);
    }

    private function numero(string $nom): string
    {
        foreach (CommandeFactory::all() as $commande) {
            if ($commande->getUtilisateur()->getNom() === $nom) {
                return (string) $commande->getId();
            }
        }
        self::fail('Commande de '.$nom.' introuvable.');
    }

    private function requetes(string $adresse): int
    {
        $this->navigateur->enableProfiler();
        $this->navigateur->request('GET', $adresse);
        self::assertResponseIsSuccessful();
        $profil = $this->navigateur->getProfile();
        self::assertInstanceOf(Profile::class, $profil);
        $collecteur = $profil->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collecteur);

        return $collecteur->getQueryCount();
    }

    /** Un repas de ce jour pour les deux casernes : salade, daube et flan. */
    private function repas(string $date, ?Periode $periode = null, Etablissement ...$etablissements): Repas
    {
        return RepasFactory::new()->avecPlats(
            PlatFactory::findOrCreate(['libelle' => 'Daube', 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 2])]),
            PlatFactory::findOrCreate(['libelle' => 'Salade', 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Entrées', 'position' => 1])]),
            PlatFactory::findOrCreate(['libelle' => 'Flan', 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 3])]),
        )->pour(...([] === $etablissements ? [$this->magnan, $this->cagnes] : $etablissements))->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode ?? $this->dejeuner, 'publie' => true]);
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
