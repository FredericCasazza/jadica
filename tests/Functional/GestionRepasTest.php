<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Création et composition d'un repas (F3.5) : création (date, période, établissements, pré-remplie depuis le planning),
 * fiche (plats proposés par catégorie, ordre, plat du jour, suggestion du chef, date limite) ; réservées aux
 * administrateurs.
 * Règles : RG-1, RG-2, RG-19, RG-21 ; unicité date + période + établissement.
 * Critères : la date limite calculée est affichée et modifiable ; un repas sans plat ne peut pas être publié (voir aussi
 * RepasTest::testUnRepasSansPlatNEstPasPubliable()).
 * Décisions : liste remplacée par le planning (F3.8) ; pas de date passée ; date limite au plus tard au début du repas.
 */
final class GestionRepasTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/repas';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testSeulsLesAdministrateursGerentLesRepas(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['categorie' => $categorie]))->create();
        $propose = $this->propose($repas);
        $chemins = [
            ['GET', self::PAGE],
            ['GET', self::PAGE.'/nouveau'],
            ['POST', self::PAGE.'/nouveau'],
            ['GET', $this->fiche($repas)],
            ['POST', $this->fiche($repas).'/date-limite'],
            ['POST', $this->fiche($repas).'/date-limite/recalculer'],
            ['GET', $this->fiche($repas).'/proposables/'.$categorie->getId()],
            ['POST', $this->fiche($repas).'/plats'],
            ['POST', $this->fiche($repas).'/plats/'.$propose->getId().'/retirer'],
        ];

        foreach ($chemins as [$methode, $chemin]) {
            $this->navigateur->request($methode, $chemin);
            self::assertResponseRedirects('http://localhost/connexion', message: 'Anonyme : '.$chemin);
        }

        $cas = [
            'utilisateur' => UtilisateurFactory::createOne(),
            'client' => UtilisateurFactory::new()->client()->create(),
            'chef' => UtilisateurFactory::new()->chef()->create(),
        ];
        foreach ($cas as $role => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            foreach ($chemins as [$methode, $chemin]) {
                $this->navigateur->request($methode, $chemin);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }

        self::assertCount(1, $this->relire($repas)->getPlatsProposes(), 'Rien de retiré.');
        self::assertSame(1, RepasFactory::count(), 'Rien de créé.');
    }

    public function testLaBarreLateraleMeneAuxMenusPourLesAdministrateursSeulement(): void
    {
        $this->page();
        self::assertSelectorExists('.g-side a[href="/gestion/planning"][aria-current="page"]');
        self::assertSelectorTextContains('.g-side a[href="/gestion/planning"]', 'Menus');

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertSelectorNotExists('.g-side a[href="/gestion/planning"]');
    }

    /** Décision de F3.8 : la liste des repas à venir est remplacée par le planning. */
    public function testLaListeMeneAuPlanning(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('/gestion/planning', Response::HTTP_MOVED_PERMANENTLY);
    }

    /** RG-1, RG-2, RG-19 ; un seul établissement actif : il est coché d'office. */
    public function testCreerUnRepas(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter']);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'Fermé']);

        $page = $this->pageCreation();
        self::assertSame(['', (string) $dejeuner->getId()], $page->filter('select[name="repas[periode]"] option')->each(static fn (Crawler $o): string => (string) $o->attr('value')), 'RG-19 : période active seulement.');
        self::assertCount(1, $page->filter('input[name="repas[etablissements][]"]'), 'RG-19 : établissement actif seulement.');
        self::assertSelectorExists('input[name="repas[etablissements][]"][value="'.$magnan->getId().'"][checked]');

        $this->navigateur->submit($page->filter('form[name="repas"]')->form(), ['repas[date]' => '2030-03-12', 'repas[periode]' => (string) $dejeuner->getId()]);

        $repas = RepasFactory::first();
        self::assertResponseRedirects($this->fiche($repas));
        self::assertFalse($repas->isPublie(), 'RG-2.');
        self::assertSame('2030-03-11 12:00', $repas->getDateLimite()?->format('Y-m-d H:i'), 'RG-1.');

        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Mardi 12 mars 2030 · Déjeuner');
        self::assertSelectorTextContains('.g-head', 'Servi dans : Magnan');
        self::assertSelectorTextContains('.toasts', 'Le repas est créé.');
        self::assertInputValueSame('date_limite[dateLimite]', '2030-03-11T12:00', 'Critère : la date limite calculée est affichée.');
        self::assertSelectorTextContains('.fiche-cote', 'Brouillon, invisible des convives.');
        self::assertSelectorTextContains('.fiche-cote', 'Ajoutez au moins un plat avant de publier.', 'Critère : sans plat, pas de publication.');
    }

    /** F3.9 : le nouveau repas reçoit les plats par défaut, et le message le dit. */
    public function testUnNouveauRepasRecoitLesPlatsParDefaut(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        EtablissementFactory::createOne();
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert']);
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Fruit de saison', 'categorie' => $dessert]);
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Yaourt nature', 'categorie' => $dessert]);

        $page = $this->pageCreation();
        $this->navigateur->submit($page->filter('form[name="repas"]')->form(), ['repas[date]' => '2030-03-12', 'repas[periode]' => (string) $dejeuner->getId()]);
        $this->navigateur->followRedirect();

        self::assertSelectorTextContains('.toasts', 'Le repas est créé avec 2 plats par défaut.');
        self::assertSame(['Fruit de saison', 'Yaourt nature'], $this->navigateur->getCrawler()->filter('#categorie-'.$dessert->getId().' .ed-list li .ed-n b')->each(static fn (Crawler $b): string => $b->text()));
        self::assertSelectorTextNotContains('.fiche-cote', 'Ajoutez au moins un plat avant de publier.');
    }

    /** Unicité date + période + établissement ; pas de date passée ; champs obligatoires ; RG-19 forgée ; CSRF. */
    public function testUneSaisieInvalideEstRefusee(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $antibes = EtablissementFactory::createOne(['libelle' => 'Antibes']);
        $ferme = EtablissementFactory::new()->inactif()->create();
        $suspendue = PeriodeFactory::new()->inactive()->create();
        RepasFactory::new()->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2030-03-12'), 'periode' => $dejeuner]);
        $jeton = (string) $this->pageCreation()->filter('input[name="repas[_token]"]')->attr('value');
        $valide = ['date' => '2030-03-12', 'periode' => (string) $dejeuner->getId(), 'etablissements' => [(string) $antibes->getId()], '_token' => $jeton];

        $cas = [
            'un établissement a déjà ce repas' => [['etablissements' => [(string) $antibes->getId(), (string) $nice->getId()]], 'Nice a déjà un repas à cette date et pour cette période.'],
            'deux établissements ont déjà ce repas' => [['etablissements' => [(string) $magnan->getId(), (string) $nice->getId()]], 'Magnan, Nice ont déjà un repas à cette date et pour cette période.'],
            'date passée' => [['date' => new \DateTimeImmutable('-1 day')->format('Y-m-d')], 'La date du repas ne peut pas être passée.'],
            'sans date' => [['date' => ''], 'Saisissez la date du repas.'],
            'date invalide' => [['date' => 'demain'], 'Saisissez une date valide.'],
            'sans période' => [['periode' => ''], 'Choisissez la période du repas.'],
            'période suspendue forgée (RG-19)' => [['periode' => (string) $suspendue->getId()], 'Choisissez la période du repas.'],
            'sans établissement' => [['etablissements' => []], 'Choisissez au moins un établissement.'],
            'établissement suspendu forgé' => [['etablissements' => [(string) $ferme->getId()]], 'Choisissez parmi les établissements proposés.'],
        ];
        foreach ($cas as $nom => [$valeurs, $message]) {
            $this->navigateur->request('POST', self::PAGE.'/nouveau', ['repas' => array_merge($valide, $valeurs)]);
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('form[name="repas"]', $message, $nom);
        }

        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['repas' => array_merge($valide, ['_token' => 'faux'])]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame(1, RepasFactory::count(), 'Rien de créé.');

        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['repas' => array_merge($valide, ['periode' => (string) $diner->getId(), 'etablissements' => [(string) $magnan->getId()]])]);
        self::assertResponseRedirects(message: 'Même jour, autre période : accepté.');
        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['repas' => array_merge($valide, ['date' => new \DateTimeImmutable()->format('Y-m-d')])]);
        self::assertResponseRedirects(message: 'Aujourd\'hui : accepté.');
        self::assertSame(3, RepasFactory::count());
    }

    /** RG-19 : catégories actives dans l'ordre de la composition, plus la suspendue qui a encore un plat. */
    public function testLaFicheMontreLaCompositionParCategorie(): void
    {
        $dessert = CategoriePlatFactory::new()->limiteeA(2)->create(['libelle' => 'Dessert', 'position' => 3]);
        $plat = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plat', 'position' => 2]);
        $gouter = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 1]);
        CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 1]);
        $repas = RepasFactory::new()->avecPlats(
            PlatFactory::new()->avecAllergenes('lait')->create(['libelle' => 'Blanquette', 'categorie' => $plat]),
            PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->inactif()->create(['libelle' => 'Lasagnes', 'categorie' => $plat]),
            PlatFactory::createOne(['libelle' => 'Brioche', 'categorie' => $gouter]),
        )->create();

        $page = $this->pageFiche($repas);

        self::assertSame(['Goûter', 'Plat', 'Dessert'], $page->filter('.ed-cat h3')->each(static fn (Crawler $h): string => $h->text()));
        $sectionPlat = $page->filter('#categorie-'.$plat->getId());
        self::assertStringContainsString('2 plats · obligatoire · 1 choix par convive', $sectionPlat->filter('.ed-ch')->text());
        self::assertStringContainsString('facultative · 2 choix par convive', $page->filter('#categorie-'.$dessert->getId().' .ed-ch')->text());
        self::assertSame(['Blanquette', 'Lasagnes'], $sectionPlat->filter('.ed-list li b')->each(static fn (Crawler $b): string => $b->text()));
        self::assertStringContainsString('Gluten, Œufs · fiche suspendue', $sectionPlat->filter('.ed-list li')->eq(1)->text(), 'Un plat suspendu reste dans le repas (F3.4).');
        self::assertStringContainsString('Plat du jour', $sectionPlat->filter('.ed-list li')->eq(0)->filter('.ed-marques')->text());
        self::assertSame('true', $sectionPlat->filter('button[id^="plat-du-jour-"]')->eq(0)->attr('aria-pressed'));
        self::assertNotNull($sectionPlat->filter('button[id^="monter-"]')->eq(0)->attr('disabled'), 'Premier : ne monte pas.');
        self::assertNotNull($sectionPlat->filter('button[id^="descendre-"]')->eq(1)->attr('disabled'), 'Dernier : ne descend pas.');
        self::assertCount(0, $page->filter('#categorie-'.$gouter->getId().' form.ed-add'), 'RG-19 : pas d\'ajout dans une catégorie suspendue.');
        self::assertStringContainsString('Catégorie suspendue', $page->filter('#categorie-'.$gouter->getId())->text());
        self::assertSame($this->fiche($repas).'/proposables/'.$plat->getId(), $sectionPlat->filter('form.ed-add')->attr('action'));
        self::assertSelectorExists('turbo-frame#proposables-'.$plat->getId());
        self::assertSelectorExists('meta[name="turbo-refresh-method"][content="morph"]');
        self::assertSame(['Gluten', 'Lait', 'Œufs'], $page->filter('[aria-labelledby="titre-allergenes"] .chip')->each(static fn (Crawler $c): string => $c->text()));
        self::assertSelectorTextNotContains('.fiche-cote', 'Ajoutez au moins un plat');
    }

    public function testChercherEtAjouterUnPlat(): void
    {
        $categorie = CategoriePlatFactory::createOne(['libelle' => 'Plat']);
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette', 'categorie' => $categorie]))->create();
        PlatFactory::createOne(['libelle' => 'Colin au beurre blanc', 'categorie' => $categorie]);
        PlatFactory::new()->inactif()->create(['libelle' => 'Colin ancien', 'categorie' => $categorie]);
        $this->pageFiche($repas);

        $resultats = $this->navigateur->request('GET', $this->fiche($repas).'/proposables/'.$categorie->getId().'?q=colin');
        self::assertResponseIsSuccessful();
        $boutons = $resultats->filter('turbo-frame#proposables-'.$categorie->getId().' form[data-turbo-frame="_top"]');
        self::assertCount(1, $boutons, 'Ni suspendu, ni déjà proposé.');
        self::assertStringContainsString('Colin au beurre blanc', $boutons->text());

        $this->navigateur->submit($boutons->form());
        self::assertResponseRedirects($this->fiche($repas));
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Colin au beurre blanc est proposé dans ce repas.');
        self::assertSame(['Blanquette', 'Colin au beurre blanc'], $page->filter('.ed-list li b')->each(static fn (Crawler $b): string => $b->text()));

        $vide = $this->navigateur->request('GET', $this->fiche($repas).'/proposables/'.$categorie->getId().'?q=colin');
        self::assertStringContainsString('Aucune fiche active ne correspond à « colin ».', $vide->filter('turbo-frame')->text());
        self::assertSame('/gestion/plats/nouveau?libelle=colin&categorie='.$categorie->getId().'&repas='.$repas->getId(), $vide->filter('turbo-frame a')->attr('href'));
    }

    /**
     * Responsable du projet (F3.8) : la fiche créée faute de résultat reprend la recherche et la catégorie ; une fois
     * créée, elle est proposée dans le repas en cours de composition, où l'administrateur revient.
     */
    public function testUneFicheCreeeDepuisLaCompositionEstProposeeDansLeRepas(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $categorie = CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 2]);
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette', 'categorie' => $categorie]))->create();
        $this->pageFiche($repas);

        $vide = $this->navigateur->request('GET', $this->fiche($repas).'/proposables/'.$categorie->getId().'?q=Colin+%C3%A0+l%27aneth');
        $page = $this->navigateur->click($vide->filter('turbo-frame a')->link());
        self::assertInputValueSame('plat[libelle]', 'Colin à l\'aneth', 'La recherche pré-remplit l\'intitulé.');
        self::assertSelectorExists('select[name="plat[categorie]"] option[value="'.$categorie->getId().'"][selected]', 'Et la catégorie.');
        self::assertSame($this->fiche($repas), $page->filter('.retour a')->attr('href'), 'Le retour mène au repas.');

        $this->navigateur->submit($page->filter('form[name="plat"]')->form());
        self::assertResponseRedirects($this->fiche($repas));
        $fiche = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'La fiche plat Colin à l\'aneth est créée et proposée dans ce repas.');
        self::assertSame(['Blanquette', 'Colin à l\'aneth'], $fiche->filter('.ed-list li b')->each(static fn (Crawler $b): string => $b->text()));

        // Catégorie changée avant l'envoi : la fiche est proposée dans sa catégorie.
        $page = $this->navigateur->request('GET', '/gestion/plats/nouveau?libelle=Radis&categorie='.$categorie->getId().'&repas='.$repas->getId());
        $this->navigateur->submit($page->filter('form[name="plat"]')->form(), ['plat[categorie]' => (string) $entree->getId()]);
        self::assertResponseRedirects($this->fiche($repas));
        $fiche = $this->navigateur->followRedirect();
        self::assertStringContainsString('Radis', $fiche->filter('#categorie-'.$entree->getId())->text());

        // Sans repas (ou repas inconnu), comme avant : la fiche s'ouvre ; catégorie suspendue non reprise.
        $suspendue = CategoriePlatFactory::new()->inactive()->create();
        $page = $this->navigateur->request('GET', '/gestion/plats/nouveau?categorie='.$suspendue->getId().'&repas=999999');
        self::assertInputValueSame('plat[libelle]', '');
        self::assertSelectorNotExists('select[name="plat[categorie]"] option[selected][value]:not([value=""])');
        self::assertSame('/gestion/plats', $page->filter('.retour a')->attr('href'));
        $this->navigateur->submit($page->filter('form[name="plat"]')->form(), ['plat[libelle]' => 'Pain', 'plat[categorie]' => (string) $entree->getId()]);
        self::assertResponseRedirects();
        self::assertStringStartsWith('/gestion/plats/', (string) $this->navigateur->getResponse()->headers->get('Location'));
    }

    /** Plat suspendu, d'une catégorie suspendue, déjà proposé ou inconnu ; CSRF ; catégorie suspendue ; repas inconnu. */
    public function testUnAjoutInterditEstRefuse(): void
    {
        $repas = RepasFactory::new()->avecPlats($deja = PlatFactory::createOne(['libelle' => 'Blanquette']))->create();
        $jeton = $this->jeton($repas);
        $cas = [
            'plat suspendu' => [PlatFactory::new()->inactif()->create(['libelle' => 'Colin']), 'Colin ne peut pas être proposé : sa fiche ou sa catégorie est suspendue.'],
            'catégorie suspendue' => [PlatFactory::createOne(['libelle' => 'Brioche', 'categorie' => CategoriePlatFactory::new()->inactive()->create()]), 'Brioche ne peut pas être proposé : sa fiche ou sa catégorie est suspendue.'],
            'déjà proposé' => [$deja, 'Blanquette est déjà proposé dans ce repas.'],
        ];
        foreach ($cas as $nom => [$plat, $message]) {
            $this->navigateur->request('POST', $this->fiche($repas).'/plats', ['_token' => $jeton, 'plat' => (string) $plat->getId()]);
            self::assertResponseRedirects($this->fiche($repas), message: $nom);
            $this->navigateur->followRedirect();
            self::assertSelectorTextContains('.toasts', $message, $nom);
        }

        $this->navigateur->request('POST', $this->fiche($repas).'/plats', ['_token' => $jeton, 'plat' => '999999']);
        self::assertResponseStatusCodeSame(404, 'Plat inconnu.');
        $this->navigateur->request('POST', $this->fiche($repas).'/plats', ['_token' => $jeton, 'plat' => 'abc']);
        self::assertResponseStatusCodeSame(404, 'Identifiant invalide.');
        $this->navigateur->request('POST', $this->fiche($repas).'/plats', ['_token' => 'faux', 'plat' => (string) PlatFactory::createOne()->getId()]);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        self::assertCount(1, $this->relire($repas)->getPlatsProposes(), 'Rien d\'ajouté.');

        $this->navigateur->request('GET', $this->fiche($repas).'/proposables/'.CategoriePlatFactory::new()->inactive()->create()->getId());
        self::assertResponseStatusCodeSame(404, 'RG-19 : pas de recherche dans une catégorie suspendue.');
        $this->navigateur->request('POST', self::PAGE.'/999999/plats', ['_token' => $jeton, 'plat' => (string) $deja->getId()]);
        self::assertResponseStatusCodeSame(404, 'Repas inconnu.');
    }

    /** Ordre, RG-21 (plat du jour), suggestion du chef, retrait. */
    public function testComposerLeRepas(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $repas = RepasFactory::new()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Blanquette', 'categorie' => $categorie]),
            PlatFactory::createOne(['libelle' => 'Colin', 'categorie' => $categorie]),
            PlatFactory::createOne(['libelle' => 'Lasagnes', 'categorie' => $categorie]),
        )->create();
        [$blanquette, $colin, $lasagnes] = array_map(fn (string $libelle): PlatRepas => $this->propose($repas, $libelle), ['Blanquette', 'Colin', 'Lasagnes']);

        $this->agir($repas, $lasagnes, 'monter', 'Lasagnes est déplacé.');
        $this->agir($repas, $blanquette, 'descendre', 'Blanquette est déplacé.');
        $this->agir($repas, $lasagnes, 'plat-du-jour', 'Lasagnes est le plat du jour.');
        $this->agir($repas, $colin, 'suggestion', 'Colin fait partie de la suggestion du chef.');
        $page = $this->agir($repas, $lasagnes, 'suggestion', 'Lasagnes fait partie de la suggestion du chef.');

        self::assertSame(['Lasagnes', 'Blanquette', 'Colin'], $page->filter('.ed-list li b')->each(static fn (Crawler $b): string => $b->text()), 'B, C, L : Lasagnes monte (B, L, C), puis Blanquette descend (L, B, C).');
        $relu = $this->relire($repas);
        self::assertSame('Lasagnes', $relu->getPlatDuJour()?->getPlat()->getLibelle(), 'RG-21 : la blanquette ne l\'est plus.');
        self::assertSame(['Lasagnes'], array_values(array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $relu->getPlatsProposes()->filter(static fn (PlatRepas $p): bool => $p->isSuggestionChef())->toArray())), 'Un plat suggéré par catégorie.');
        self::assertSame('true', $page->filter('#suggestion-'.$lasagnes->getId())->attr('aria-pressed'));
        self::assertSame('false', $page->filter('#suggestion-'.$colin->getId())->attr('aria-pressed'));

        $this->agir($repas, $lasagnes, 'plat-du-jour', 'Le repas n\'a plus de plat du jour.');
        $this->agir($repas, $lasagnes, 'suggestion', 'Lasagnes ne fait plus partie de la suggestion du chef.');
        $page = $this->agir($repas, $colin, 'retirer', 'Colin est retiré du repas.');

        self::assertSame(['Lasagnes', 'Blanquette'], $page->filter('.ed-list li b')->each(static fn (Crawler $b): string => $b->text()));
        $relu = $this->relire($repas);
        self::assertNull($relu->getPlatDuJour());
        self::assertCount(0, $relu->getPlatsProposes()->filter(static fn (PlatRepas $p): bool => $p->isSuggestionChef()));
        self::assertSame(1, PlatFactory::count(['libelle' => 'Colin']), 'La fiche plat reste.');
    }

    /** Plat proposé d'un autre repas, inconnu ; action inconnue ; CSRF. */
    public function testUneActionInterditeEstRefusee(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette']))->create();
        $autre = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Colin']))->create();
        $jeton = $this->jeton($repas);

        $this->navigateur->request('POST', $this->fiche($repas).'/plats/'.$this->propose($autre)->getId().'/retirer', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404, 'Plat d\'un autre repas.');
        $this->navigateur->request('POST', $this->fiche($repas).'/plats/999999/retirer', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404, 'Plat proposé inconnu.');
        $this->navigateur->request('POST', $this->fiche($repas).'/plats/'.$this->propose($repas)->getId().'/publier', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404, 'Action inconnue.');
        $this->navigateur->request('POST', $this->fiche($repas).'/plats/'.$this->propose($repas)->getId().'/retirer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        $this->navigateur->request('GET', $this->fiche($repas).'/plats/'.$this->propose($repas)->getId().'/retirer');
        self::assertResponseStatusCodeSame(405);

        self::assertCount(1, $this->relire($repas)->getPlatsProposes());
        self::assertCount(1, $this->relire($autre)->getPlatsProposes());
    }

    /** Critère : la date limite calculée est modifiable (RG-1) ; décision : au plus tard au début du repas. */
    public function testModifierEtRecalculerLaDateLimite(): void
    {
        $repas = RepasFactory::createOne(['date' => new \DateTimeImmutable('2030-03-12'), 'periode' => PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24])]);
        $formulaire = $this->pageFiche($repas)->filter('form[name="date_limite"]')->form();
        self::assertSelectorTextContains('.fiche-cote', 'Date limite calculée : lundi 11 mars, 12 h 00 (début du repas moins 24 h).');
        self::assertSelectorNotExists('form.recalculer', 'Date calculée : rien à recalculer.');

        $cas = [
            'après le début du repas' => ['2030-03-12T12:01', 'La date limite ne peut pas tomber après le début du repas (12/03/2030 12:00).'],
            'vide' => ['', 'Saisissez la date limite.'],
            'invalide' => ['bientôt', 'Saisissez une date et une heure valides.'],
        ];
        foreach ($cas as $nom => [$valeur, $message]) {
            $this->navigateur->submit($formulaire, ['date_limite[dateLimite]' => $valeur]);
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('form[name="date_limite"]', $message, $nom);
            self::assertSelectorExists('.ed-cat, .empty', $nom.' : la fiche est réaffichée.');
        }
        self::assertSame('2030-03-11 12:00', $this->relire($repas)->getDateLimite()?->format('Y-m-d H:i'), 'Inchangée.');

        $this->navigateur->submit($formulaire, ['date_limite[dateLimite]' => '2030-03-12T12:00']);
        self::assertResponseRedirects($this->fiche($repas), message: 'Le début du repas lui-même : accepté.');
        $this->navigateur->submit($formulaire, ['date_limite[dateLimite]' => '2020-01-01T08:30']);
        self::assertResponseRedirects($this->fiche($repas), message: 'Date passée : clôture anticipée acceptée.');
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'La date limite est enregistrée.');
        self::assertInputValueSame('date_limite[dateLimite]', '2020-01-01T08:30');
        self::assertSame('2020-01-01 08:30', $this->relire($repas)->getDateLimite()?->format('Y-m-d H:i'));
        self::assertSelectorTextContains('form.recalculer', 'La date limite a été saisie à la main.');

        $this->navigateur->request('POST', $this->fiche($repas).'/date-limite/recalculer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        $this->navigateur->submit($page->filter('form.recalculer')->form());
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'La date limite est recalculée.');
        self::assertSame('2030-03-11 12:00', $this->relire($repas)->getDateLimite()?->format('Y-m-d H:i'));
    }

    public function testUnRepasInexistantRepond404(): void
    {
        $this->page();
        $this->navigateur->request('GET', self::PAGE.'/999999');
        self::assertResponseStatusCodeSame(404);
        $this->navigateur->request('POST', self::PAGE.'/999999/date-limite');
        self::assertResponseStatusCodeSame(404);
        $this->navigateur->request('GET', self::PAGE.'/999999/proposables/1');
        self::assertResponseStatusCodeSame(404);
    }

    private function agir(Repas $repas, PlatRepas $propose, string $action, string $message): Crawler
    {
        $this->pageFiche($repas);
        $this->navigateur->submit($this->navigateur->getCrawler()->filter('#'.$action.'-'.$propose->getId())->form());
        self::assertResponseRedirects($this->fiche($repas), message: $action);
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', $message);

        return $page;
    }

    private function propose(Repas $repas, ?string $libelle = null): PlatRepas
    {
        foreach ($this->relire($repas)->getPlatsProposes() as $propose) {
            if (null === $libelle || $propose->getPlat()->getLibelle() === $libelle) {
                return $propose;
            }
        }

        throw new \LogicException('Plat proposé introuvable.');
    }

    /** Jeton CSRF « repas », lu sur un bouton de la fiche (le repas doit avoir un plat). */
    private function jeton(Repas $repas): string
    {
        return (string) $this->pageFiche($repas)->filter('form.ed-action input[name="_token"]')->attr('value');
    }

    private function relire(Repas $repas): Repas
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Repas::class, $repas->getId()) ?? throw new \LogicException('Repas introuvable.');
    }

    private function page(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', '/gestion/planning');
    }

    private function pageCreation(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE.'/nouveau');
    }

    private function pageFiche(Repas $repas): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($repas));
    }

    private function fiche(Repas $repas): string
    {
        return self::PAGE.'/'.$repas->getId();
    }
}
