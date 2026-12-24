<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Repas;
use App\Entity\Utilisateur;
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
 * Planning de la semaine et duplication (F3.8), réservés aux administrateurs : grille jours × périodes, navigation de
 * semaine en semaine, filtre par établissement, création pré-remplie depuis une case, « Publier la semaine » (F3.6),
 * duplication d'un repas (fiche) et d'une semaine (RG-12).
 * Critères : dupliquer une semaine ne crée jamais de doublon date + période + établissement (cases déjà remplies
 * signalées et ignorées) ; aucune commande copiée (D-5).
 * Le jour courant est fixé au mercredi 16 décembre 2026 (semaine 51).
 */
final class PlanningTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/planning';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testSeulsLesAdministrateursAccedentAuPlanning(): void
    {
        $repas = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-17')]);
        $requetes = [
            ['GET', self::PAGE],
            ['GET', self::PAGE.'/2026-S51'],
            ['POST', self::PAGE.'/2026-S51/dupliquer'],
            ['GET', self::PAGE.'/dupliquer'],
            ['POST', self::PAGE.'/dupliquer'],
            ['POST', '/gestion/repas/'.$repas->getId().'/dupliquer'],
        ];

        foreach ($requetes as [$methode, $chemin]) {
            $this->navigateur->request($methode, $chemin);
            self::assertResponseRedirects('http://localhost/connexion', message: 'Anonyme : '.$methode.' '.$chemin);
        }
        foreach (['utilisateur' => UtilisateurFactory::createOne(), 'client' => UtilisateurFactory::new()->client()->create(), 'chef' => UtilisateurFactory::new()->chef()->create()] as $role => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            foreach ($requetes as [$methode, $chemin]) {
                $this->navigateur->request($methode, $chemin);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }
        self::assertSame(1, RepasFactory::count(), 'Rien de dupliqué.');
    }

    /** Grille jours × périodes : statut, plat du jour, nombre de plats et d'établissements ; jour courant ; onglets. */
    public function testLaGrilleMontreLesRepasDeLaSemaine(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $jeudi = RepasFactory::new()->publie()
            ->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette']), PlatFactory::createOne())
            ->pour($magnan, $nice)
            ->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        $vendredi = RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-21'), 'periode' => $dejeuner]);

        $page = $this->page(self::PAGE);

        self::assertSelectorTextContains('.g-head', 'Semaine du 14 décembre 2026 · Tous les établissements');
        self::assertSelectorTextContains('.wk-l', 'Cette semaine');
        self::assertSelectorExists('.tabs a.on[href="'.self::PAGE.'"]');
        self::assertSelectorExists('.tabs a[href="/gestion/plats"]');
        self::assertSame(['Lun 14', 'Mar 15', 'Mer 16', 'Jeu 17', 'Ven 18', 'Sam 19', 'Dim 20'], $page->filter('thead th')->each(static fn (Crawler $th): string => trim((string) preg_replace('/\s+/', ' ', $th->text()))));
        self::assertSelectorTextContains('th.today[aria-current="date"]', '16');
        self::assertSame(['Déjeuner', 'Dîner'], $page->filter('tbody th')->each(static fn (Crawler $th): string => trim($th->text())));

        $carte = $page->filter('a.pl-cell[href="/gestion/repas/'.$jeudi->getId().'"]');
        self::assertCount(1, $carte);
        self::assertStringContainsString('pub', (string) $carte->attr('class'));
        self::assertStringContainsString('Publié', $carte->text());
        self::assertStringContainsString('Blanquette', $carte->text());
        self::assertStringContainsString('2 plats · 2 établissements', $carte->text());
        self::assertStringContainsString('Magnan, Nice', $carte->text());
        $brouillon = $page->filter('a.pl-cell[href="/gestion/repas/'.$vendredi->getId().'"]');
        self::assertStringContainsString('draft', (string) $brouillon->attr('class'));
        self::assertStringContainsString('Aucun plat du jour', $brouillon->text());
        self::assertStringContainsString('Aucun plat · 1 établissement', $brouillon->text());
        self::assertCount(2, $page->filter('a.pl-cell'), 'Le lundi suivant n\'est pas dans la semaine.');
        self::assertSelectorTextContains('.g-head', 'Publier 1 brouillon');
    }

    /** « Créer » dans les cases à venir où un établissement actif n'est pas servi ; création pré-remplie. */
    public function testCreerDepuisUneCase(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        RepasFactory::new()->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);

        $page = $this->page(self::PAGE);
        $liens = $page->filter('a.pl-add')->each(static fn (Crawler $a): string => (string) $a->attr('href'));
        self::assertCount(4, $liens, 'Mercredi, vendredi, samedi, dimanche : ni les jours passés ni le jeudi (tous servis).');
        self::assertSame('/gestion/repas/nouveau?date=2026-12-16&periode='.$dejeuner->getId(), $liens[0]);

        $creation = $this->navigateur->request('GET', '/gestion/repas/nouveau?date=2026-12-18&periode='.$dejeuner->getId().'&etablissement='.$nice->getId());
        self::assertInputValueSame('repas[date]', '2026-12-18');
        self::assertSelectorExists('select[name="repas[periode]"] option[value="'.$dejeuner->getId().'"][selected]');
        self::assertSelectorExists('input[name="repas[etablissements][]"][value="'.$nice->getId().'"][checked]');
        self::assertSelectorNotExists('input[name="repas[etablissements][]"][value="'.$magnan->getId().'"][checked]');
        self::assertSame(self::PAGE.'/2026-S51', $creation->filter('.retour a')->attr('href'));

        $this->navigateur->request('GET', '/gestion/repas/nouveau?date=2026-02-30&periode=999999&etablissement=abc');
        self::assertResponseStatusCodeSame(404, 'Paramètre de type invalide.');
        $this->navigateur->request('GET', '/gestion/repas/nouveau?date=2026-02-30&periode=999999');
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('repas[date]', '');
        self::assertSelectorNotExists('select[name="repas[periode]"] option[selected][value]:not([value=""])');
    }

    /** Navigation de semaine en semaine (filtre conservé), filtre par établissement, semaines inexistantes. */
    public function testNaviguerEtFiltrer(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'Fermé']);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-28'), 'periode' => $dejeuner]);
        RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-29'), 'periode' => $dejeuner]);

        $page = $this->page(self::PAGE.'/2026-S53?etablissement='.$nice->getId());
        self::assertSelectorTextContains('.g-head', 'Semaine du 28 décembre 2026 · Nice');
        self::assertSelectorTextContains('.wk-l', 'Dans 2 semaines');
        self::assertCount(1, $page->filter('a.pl-cell'), 'Seul le repas de Nice.');
        self::assertSame(self::PAGE.'/2026-S52?etablissement='.$nice->getId(), $page->filter('.weeknav a')->eq(0)->attr('href'));
        self::assertSame(self::PAGE.'/2027-S1?etablissement='.$nice->getId(), $page->filter('.weeknav a')->eq(1)->attr('href'), '2026 a 53 semaines.');
        self::assertSame(['', (string) $magnan->getId(), (string) $nice->getId(), 'Fermé (désactivé)'], [
            ...\array_slice($page->filter('select[name="etablissement"] option')->each(static fn (Crawler $o): string => (string) $o->attr('value')), 0, 3),
            trim($page->filter('select[name="etablissement"] option')->last()->text()),
        ]);
        self::assertSelectorExists('select[name="etablissement"] option[value="'.$nice->getId().'"][selected]');

        $this->navigateur->request('GET', self::PAGE.'/2026-S50');
        self::assertSelectorTextContains('.wk-l', 'Semaine dernière');
        $this->navigateur->request('GET', self::PAGE.'/2026-S40');
        self::assertSelectorTextContains('.wk-l', 'Il y a 11 semaines');
        $this->navigateur->request('GET', self::PAGE.'/2026-S52');
        self::assertSelectorTextContains('.wk-l', 'Semaine prochaine');
        $this->navigateur->request('GET', self::PAGE.'?etablissement=999999');
        self::assertSelectorTextContains('.g-head', 'Tous les établissements', 'Établissement inconnu : pas de filtre.');

        foreach (['2025-S53', '2026-S00', '2026-S54'] as $semaine) {
            $this->navigateur->request('GET', self::PAGE.'/'.$semaine);
            self::assertResponseStatusCodeSame(404, $semaine);
        }
    }

    /** « Aller à la semaine du… » (ajout à F4.5) : sans limite, filtre d'établissement conservé. */
    public function testAllerAUneSemaine(): void
    {
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2025-03-12'), 'periode' => PeriodeFactory::new()->dejeuner()]);

        $page = $this->page(self::PAGE.'/2026-S53?etablissement='.$magnan->getId());
        $champ = $page->filter('form.weekjump input[type="date"]');
        self::assertSame('2026-12-28', $champ->attr('value'));
        self::assertNull($champ->attr('min'), 'Aucune limite dans la gestion.');

        $this->navigateur->submit($page->filter('form.weekjump button')->form(['date' => '2025-03-15']));
        self::assertResponseRedirects(self::PAGE.'/2025-S11?etablissement='.$magnan->getId(), message: 'Une semaine passée, filtre conservé.');
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.g-head', 'Semaine du 10 mars 2025 · Magnan');
        self::assertCount(1, $page->filter('a.pl-cell'));

        $this->navigateur->request('GET', self::PAGE.'?date=2027-01-01');
        self::assertResponseRedirects(self::PAGE.'/2026-S53', message: 'Semaine ISO à cheval sur deux années.');
        $this->navigateur->request('GET', self::PAGE.'?date=pas-une-date&etablissement='.$magnan->getId());
        self::assertResponseRedirects(self::PAGE.'?etablissement='.$magnan->getId(), message: 'Date invalide : la semaine en cours.');
    }

    /** Semaine vide : message et raccourci « Dupliquer la semaine précédente » si celle-ci a des repas. */
    public function testUneSemaineVideProposeDeDupliquerLaPrecedente(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        RepasFactory::new()->avecPlats(PlatFactory::createOne())->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);

        $this->page(self::PAGE.'/2027-S1');
        self::assertSelectorTextContains('.planning-vide', 'Aucun menu pour cette semaine');
        self::assertSelectorNotExists('.planning-vide form', 'La semaine précédente (52) est vide.');

        $page = $this->page(self::PAGE.'/2026-S52');
        self::assertSelectorTextContains('.planning-vide', 'Partez des menus de la semaine précédente');
        self::assertSelectorNotExists('#dupliquer-semaine', 'Rien à dupliquer depuis une semaine vide.');
        $this->navigateur->submit($page->filter('.planning-vide form')->form());
        self::assertResponseRedirects(self::PAGE.'/2026-S52');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', '1 repas copié en brouillon vers la semaine du 21 décembre 2026.');
        self::assertCount(1, $this->navigateur->getCrawler()->filter('a.pl-cell.draft'));
        self::assertSame(1, RepasFactory::count(['date' => new \DateTimeImmutable('2026-12-25')]));
    }

    /** F3.6 depuis le planning : publie les brouillons d'aujourd'hui au dimanche qui ont des plats, puis revient au planning. */
    public function testPublierLaSemaine(): void
    {
        $plat = PlatFactory::createOne();
        $mardi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-15')]);
        $jeudi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-17')]);
        $vide = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-18')]);

        $page = $this->page(self::PAGE);
        self::assertSelectorTextContains('.g-head', 'Publier 2 brouillons', 'Le mardi est passé.');
        $this->navigateur->submit($page->selectButton('Publier 2 brouillons')->form());
        self::assertResponseRedirects(self::PAGE.'/2026-S51');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', '1 repas publié dans la semaine du 14/12/2026.');
        self::assertSelectorTextContains('.toasts', 'Resté en brouillon, faute de plat : 18/12');
        self::assertFalse($this->relire($mardi)->isPublie());
        self::assertTrue($this->relire($jeudi)->isPublie());
        self::assertFalse($this->relire($vide)->isPublie());

        RepasFactory::new()->publie()->create(['date' => new \DateTimeImmutable('2026-12-24')]);
        $this->page(self::PAGE.'/2026-S52');
        self::assertSelectorTextContains('.g-head .chip', 'Semaine publiée');
        self::assertSelectorNotExists('.g-head form[action$="/publier"]');
    }

    /**
     * Revue de F3.8 : filtré, le planning annonce les brouillons que « Publier la semaine » publiera vraiment, ceux de
     * tous les établissements, et le dit.
     */
    public function testPublierLaSemaineFiltreeAnnonceTousLesEtablissements(): void
    {
        $plat = PlatFactory::createOne();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        RepasFactory::new()->publie()->avecPlats($plat)->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17')]);
        $brouillonNice = RepasFactory::new()->avecPlats($plat)->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-18')]);

        $page = $this->page(self::PAGE.'?etablissement='.$magnan->getId());
        self::assertSelectorTextContains('.g-head', 'Publier 1 brouillon (tous établissements)');
        self::assertSelectorNotExists('.g-head .chip', 'La semaine n\'est pas toute publiée.');
        $this->navigateur->submit($page->selectButton('Publier 1 brouillon (tous établissements)')->form());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', '1 repas publié dans la semaine du 14/12/2026.');
        self::assertTrue($this->relire($brouillonNice)->isPublie());

        $this->page(self::PAGE);
        self::assertSelectorTextNotContains('.g-head', '(tous établissements)');
    }

    /**
     * Critères de F3.8 : dupliquer une semaine copie chaque repas au même jour et pour la même période, en brouillon,
     * sans commande ; les cases déjà servies et les plats suspendus sont signalés.
     */
    public function testDupliquerUneSemaine(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $source = RepasFactory::new()->publie()
            ->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette']), PlatFactory::new()->inactif()->create(['libelle' => 'Hachis']))
            ->pour($magnan, $nice)
            ->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        CommandeFactory::new()->validee()->create(['repas' => $source]);
        RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-24'), 'periode' => $dejeuner]);

        $page = $this->page(self::PAGE.'?etablissement='.$magnan->getId());
        self::assertSelectorTextContains('#dupliquer-semaine', 'Toute la semaine est dupliquée, quel que soit le filtre');
        self::assertInputValueSame('cible', '2026-12-21');
        $this->navigateur->submit($page->filter('#dupliquer-semaine form')->form(), ['cible' => '2026-12-23']);

        self::assertResponseRedirects(self::PAGE.'/2026-S52');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', '1 repas copié en brouillon vers la semaine du 21 décembre 2026.');
        self::assertSelectorTextContains('.toasts', 'Case ignorée : jeudi 24 décembre · Déjeuner (déjà servi : Nice).');
        self::assertSelectorTextContains('.toasts', 'Non copié, car suspendu : Hachis.');
        $copies = array_values(array_filter(RepasFactory::all(), static fn (Repas $r): bool => '2026-12-24' === $r->getDate()?->format('Y-m-d') && 1 === $r->getPlatsProposes()->count()));
        self::assertCount(1, $copies);
        self::assertSame(['Magnan'], $copies[0]->getEtablissements()->map(static fn ($e): string => $e->getLibelle())->getValues(), 'Critère : pas de doublon pour Nice.');
        self::assertSame(0, CommandeFactory::count(['repas' => $copies[0]->getId()]), 'D-5 : aucune commande copiée.');
    }

    /** Jeton, date cible invalide, semaine source elle-même, semaine inexistante. */
    public function testUneDuplicationDeSemaineInvalideEstRefusee(): void
    {
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-17')]);
        $page = $this->page(self::PAGE);
        $jeton = (string) $page->filter('#dupliquer-semaine input[name="_token"]')->attr('value');

        $this->navigateur->request('POST', self::PAGE.'/2026-S51/dupliquer', ['_token' => 'faux', 'cible' => '2026-12-21']);
        self::assertResponseStatusCodeSame(403);
        foreach (['' => 'Choisissez une date valide', '2026-02-30' => 'Choisissez une date valide', '21/12/2026' => 'Choisissez une date valide', '2026-12-18' => 'La semaine cible est celle que vous dupliquez'] as $cible => $message) {
            $this->navigateur->request('POST', self::PAGE.'/2026-S51/dupliquer', ['_token' => $jeton, 'cible' => $cible]);
            self::assertResponseRedirects(self::PAGE.'/2026-S51', message: 'Cible : '.$cible);
            $this->navigateur->followRedirect();
            self::assertSelectorTextContains('.toasts', $message);
        }
        $this->navigateur->request('POST', self::PAGE.'/2026-S00/dupliquer', ['_token' => $jeton, 'cible' => '2026-12-21']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, RepasFactory::count(), 'Rien de dupliqué.');
    }

    /** F3.10 : depuis le planning, une plage de deux semaines est copiée en brouillon ; cases déjà servies signalées. */
    public function testDupliquerUnePlage(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        foreach (['2026-12-14', '2026-12-22', '2026-12-27', '2026-12-28'] as $date) {
            RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->pour($magnan)->create(['date' => new \DateTimeImmutable($date), 'periode' => $dejeuner]);
        }
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2027-01-19'), 'periode' => $dejeuner]);

        $page = $this->page(self::PAGE);
        $page = $this->navigateur->click($page->selectLink('Dupliquer une plage de dates')->link());
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('duplication_plage[du]', '2026-12-14', 'Le lundi de la semaine affichée.');
        self::assertSame(self::PAGE.'/2026-S51', $page->filter('.retour a')->attr('href'));
        $this->navigateur->submit($page->filter('form[name="duplication_plage"]')->form(), ['duplication_plage[au]' => '2026-12-27', 'duplication_plage[vers]' => '2027-01-11']);

        self::assertResponseRedirects(self::PAGE.'/2027-S2');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', '2 repas copiés en brouillon du 11 janvier 2027 au 24 janvier 2027.');
        self::assertSelectorTextContains('.toasts', 'Case ignorée : mardi 19 janvier · Déjeuner (déjà servi : Magnan).');
        $copies = array_filter(RepasFactory::all(), static fn (Repas $r): bool => !$r->isPublie() && 1 === $r->getPlatsProposes()->count());
        self::assertSame(['2027-01-11', '2027-01-24'], array_values(array_map(static fn (Repas $r): ?string => $r->getDate()?->format('Y-m-d'), $copies)));
        self::assertSame(7, RepasFactory::count());
    }

    /** F3.10 : une longue plage ne détaille que les premières cases ignorées et compte les autres. */
    public function testUneLonguePlageResumeLesCasesIgnorees(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        for ($jour = 0; $jour < 16; ++$jour) {
            foreach (['2027-01-04', '2027-02-01'] as $debut) {
                RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable($debut)->modify('+'.$jour.' days'), 'periode' => $dejeuner]);
            }
        }

        $this->page(self::PAGE.'/dupliquer');
        $this->navigateur->submitForm('Dupliquer les menus', ['duplication_plage[du]' => '2027-01-04', 'duplication_plage[au]' => '2027-01-19', 'duplication_plage[vers]' => '2027-02-01']);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Aucun repas copié du 1 février 2027 au 16 février 2027.');
        self::assertSelectorTextContains('.toasts', 'vendredi 5 février · Déjeuner (déjà servi : Magnan) ; et 11 autres.');
        self::assertSelectorTextNotContains('.toasts', 'samedi 6 février');
        self::assertSame(32, RepasFactory::count());
    }

    /** F3.10 : dates manquantes ou invalides, plage inversée, trop longue, cible passée ou qui chevauche, jeton faux. */
    public function testUneDuplicationDePlageInvalideEstRefusee(): void
    {
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-17')]);
        $cas = [
            ['', '', '', 'Saisissez une date.'],
            ['2026-02-30', '2026-12-20', '2027-01-04', 'Saisissez une date valide.'],
            ['2026-12-20', '2026-12-14', '2027-01-04', 'La fin de la plage ne peut pas précéder son début.'],
            ['2026-09-21', '2026-12-14', '2027-01-04', 'La plage est trop longue : 84 jours au plus.'],
            ['2026-11-02', '2026-11-08', '2026-12-15', 'Les menus ne peuvent pas être copiés vers une date passée.'],
            ['2026-12-14', '2026-12-20', '2026-12-20', 'Les menus copiés chevaucheraient la plage à dupliquer.'],
            ['2026-12-28', '2027-01-03', '2026-12-22', 'Les menus copiés chevaucheraient la plage à dupliquer.'],
        ];
        $this->page(self::PAGE.'/dupliquer?du=pas-une-date');
        self::assertInputValueSame('duplication_plage[du]', '');
        foreach ($cas as [$du, $au, $vers, $message]) {
            $this->navigateur->submitForm('Dupliquer les menus', ['duplication_plage[du]' => $du, 'duplication_plage[au]' => $au, 'duplication_plage[vers]' => $vers]);
            self::assertResponseStatusCodeSame(422, $message);
            self::assertSelectorTextContains('form[name="duplication_plage"]', $message);
        }
        $this->navigateur->request('POST', self::PAGE.'/dupliquer', ['duplication_plage' => ['du' => '2026-12-14', 'au' => '2026-12-20', 'vers' => '2027-01-04', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton invalide : formulaire refusé.');
        self::assertSame(1, RepasFactory::count(), 'Rien de dupliqué.');

        // Bornes permises : 84 jours, aujourd'hui, plages qui se touchent.
        $this->page(self::PAGE.'/dupliquer');
        $this->navigateur->submitForm('Dupliquer les menus', ['duplication_plage[du]' => '2026-09-23', 'duplication_plage[au]' => '2026-12-15', 'duplication_plage[vers]' => '2026-12-16']);
        self::assertResponseRedirects(self::PAGE.'/2026-S51');
    }

    /** RG-12 depuis la fiche : date et période proposées, copie en brouillon sans commande, refus nommant l'établissement. */
    public function testDupliquerUnRepasDepuisSaFiche(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $repas = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette']))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        CommandeFactory::new()->validee()->create(['repas' => $repas]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-24'), 'periode' => $dejeuner]);

        $page = $this->page('/gestion/repas/'.$repas->getId());
        self::assertSame(self::PAGE.'/2026-S51', $page->filter('.retour a')->attr('href'));
        self::assertInputValueSame('duplication_repas[date]', '2026-12-24', 'Proposé : la semaine suivante.');
        self::assertSelectorExists('select[name="duplication_repas[periode]"] option[value="'.$dejeuner->getId().'"][selected]');

        $this->navigateur->submit($page->filter('form[name="duplication_repas"]')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#titre-duplication + p + form .form-err', 'Magnan');
        $this->navigateur->submit($this->navigateur->getCrawler()->filter('form[name="duplication_repas"]')->form(), ['duplication_repas[date]' => '2026-12-01']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('form[name="duplication_repas"] .field-err, form[name="duplication_repas"] .form-err');
        self::assertSame(2, RepasFactory::count());

        $this->navigateur->submit($this->navigateur->getCrawler()->filter('form[name="duplication_repas"]')->form(), ['duplication_repas[date]' => '2026-12-24', 'duplication_repas[periode]' => (string) $diner->getId()]);
        $copie = array_values(array_filter(RepasFactory::all(), static fn (Repas $r): bool => $r->getPeriode()?->getId() === $diner->getId()))[0] ?? null;
        self::assertNotNull($copie);
        self::assertResponseRedirects('/gestion/repas/'.$copie->getId());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Jeudi 24 décembre 2026 · Dîner');
        self::assertSelectorTextContains('.toasts', 'Le repas est dupliqué en brouillon.');
        self::assertSelectorTextContains('.fiche-cote', 'Brouillon, invisible des convives.');
        self::assertSelectorTextContains('.ed-list', 'Blanquette');
        self::assertSame(0, CommandeFactory::count(['repas' => $copie->getId()]), 'D-5.');

        $this->navigateur->request('POST', '/gestion/repas/'.$repas->getId().'/dupliquer', ['duplication_repas' => ['date' => '2026-12-31', 'periode' => (string) $dejeuner->getId(), '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton invalide : formulaire refusé.');
        $this->navigateur->request('POST', '/gestion/repas/999999/dupliquer');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(3, RepasFactory::count());
    }

    private function relire(Repas $repas): Repas
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Repas::class, $repas->getId()) ?? throw new \LogicException('Repas introuvable.');
    }

    private function page(string $chemin): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $chemin);
    }
}
