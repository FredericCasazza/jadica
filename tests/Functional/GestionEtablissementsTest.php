<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Établissements (F3.1) : liste filtrable avec le nombre de comptes rattachés, création, modification du libellé,
 * suspension et réactivation ; réservés aux administrateurs.
 * Critères : libellé unique ; un établissement désactivé disparaît du choix à l'inscription.
 */
final class GestionEtablissementsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/etablissements';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testSeulsLesAdministrateursGerentLesEtablissements(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $chemins = [
            ['GET', self::PAGE],
            ['POST', self::PAGE.'/nouveau'],
            ['GET', $this->fiche($etablissement)],
            ['POST', $this->fiche($etablissement)],
            ['POST', $this->fiche($etablissement).'/suspendre'],
            ['POST', $this->fiche($etablissement).'/reactiver'],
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
                $this->navigateur->request($methode, $chemin, ['etablissement' => ['libelle' => 'Pirate']]);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }

        $enBase = $this->relire($etablissement);
        self::assertSame('CSP Bellerive', $enBase->getLibelle());
        self::assertTrue($enBase->isActif());
        self::assertSame(2, EtablissementFactory::count(), 'Aucun établissement créé (CSP Bellerive et celui du client).');
    }

    public function testLaBarreLateraleMeneAuxEtablissementsPourLesAdministrateursSeulement(): void
    {
        $page = $this->page();
        self::assertSame(self::PAGE, $page->filter('.g-side')->selectLink('Établissements')->attr('href'));
        self::assertSelectorExists('.g-side a[aria-current="page"][href="'.self::PAGE.'"]');

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertSelectorNotExists('.g-side a[href="'.self::PAGE.'"]');
    }

    public function testLaListeMontreLesEtablissementsEtLeursComptesRattaches(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $ferme = EtablissementFactory::new()->inactif()->create(['libelle' => 'CSP Ancien']);
        EtablissementFactory::createOne(['libelle' => 'CSP Vide']);
        UtilisateurFactory::new()->client($bellerive)->many(2)->create();
        UtilisateurFactory::new()->client($bellerive)->inactif()->create();
        UtilisateurFactory::new()->client($ferme)->create();

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-head', '2 établissements actifs · 2 convives inscrits');
        $lignes = $page->filter('table.stack tbody tr');
        self::assertSame(['CSP Ancien', 'CSP Bellerive', 'CSP Vide'], $lignes->filter('td:first-child')->each(static fn (Crawler $cellule): string => $cellule->text()));
        self::assertSame(['1 utilisateur', '3 utilisateurs', 'Aucun utilisateur'], $lignes->filter('td:nth-child(2)')->each(static fn (Crawler $cellule): string => $cellule->text()));
        self::assertSame(['Inactif', 'Actif', 'Actif'], $lignes->filter('td:nth-child(3)')->each(static fn (Crawler $cellule): string => $cellule->text()));
        self::assertSelectorExists('a[href="/gestion/utilisateurs?etablissement='.$bellerive->getId().'"]', 'Lien vers les comptes rattachés.');
        self::assertSelectorExists('a[href="'.$this->fiche($bellerive).'"]');
    }

    public function testLesFiltresSontDansLURLEtGardesParLaPagination(): void
    {
        EtablissementFactory::new()->sequence(static fn (): iterable => array_map(static fn (int $n): array => ['libelle' => \sprintf('Caserne Nord %02d', $n)], range(1, 22)))->create();
        EtablissementFactory::new()->inactif()->create(['libelle' => 'Caserne Nord fermée']);
        EtablissementFactory::createOne(['libelle' => 'CSP Sud']);

        $page = $this->page();
        $formulaire = $page->filter('form.filters-recherche')->form();
        self::assertSame('GET', $formulaire->getMethod());
        $this->navigateur->submit($formulaire, ['q' => 'nord']);
        self::assertSame('nord', $this->navigateur->getRequest()->query->get('q'));

        $actifs = $this->navigateur->getCrawler()->filter('.seg')->selectLink('Actifs')->attr('href');
        self::assertNotNull($actifs);
        $page = $this->navigateur->request('GET', $actifs);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.seg a[aria-current]', 'Actifs');
        self::assertCount(20, $page->filter('table.stack tbody tr'));
        self::assertSelectorTextContains('.pager', '22 éléments');
        self::assertInputValueSame('q', 'nord');
        self::assertSame('actifs', $page->filter('form.filters-recherche input[name="statut"]')->attr('value'), 'La recherche garde le statut.');
        $suivante = $page->filter('.pager a[rel="next"]')->attr('href');
        self::assertNotNull($suivante);
        foreach (['q=nord', 'statut=actifs', 'page=2'] as $parametre) {
            self::assertStringContainsString($parametre, $suivante);
        }

        $page = $this->navigateur->request('GET', $suivante);
        self::assertCount(2, $page->filter('table.stack tbody tr'));

        $page = $this->navigateur->request('GET', self::PAGE.'?q=nord&statut=inactifs');
        self::assertSame(['Caserne Nord fermée'], $page->filter('table.stack tbody td:first-child')->each(static fn (Crawler $cellule): string => $cellule->text()));
        self::assertSelectorExists('.filters a[href="'.self::PAGE.'"]', 'Lien pour effacer les filtres.');
    }

    public function testDesFiltresInconnusSontIgnoresEtUneListeVideLeDit(): void
    {
        EtablissementFactory::createOne();
        $this->navigateur->loginUser($this->administrateur, 'principal');

        $this->navigateur->request('GET', self::PAGE.'?statut=peut-etre&page=99&q[]=x');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->navigateur->getCrawler()->filter('table.stack tbody tr'), 'Aucun filtre appliqué.');

        $this->navigateur->request('GET', self::PAGE.'?q=personne');
        self::assertSelectorTextContains('.panel', 'Aucun établissement ne correspond');
    }

    public function testCreerUnEtablissement(): void
    {
        $page = $this->page();
        self::assertSelectorExists('dialog#nouvel-etablissement.drawer');
        self::assertSelectorExists('dialog#nouvel-etablissement input[name="etablissement[libelle]"][autofocus][maxlength="255"]', 'Focus sur le champ à l\'ouverture, attributs du champ conservés.');

        $this->navigateur->submit($page->filter('dialog#nouvel-etablissement form')->form(['etablissement[libelle]' => '  CSP Bellerive  ']));

        $etablissement = $this->etablissementNomme('CSP Bellerive');
        self::assertTrue($etablissement->isActif());
        self::assertResponseRedirects($this->fiche($etablissement));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'L\'établissement CSP Bellerive est créé.');
        self::assertSelectorTextContains('h1', 'CSP Bellerive');
    }

    /** Critère : libellé unique, sans tenir compte des majuscules ni des accents. */
    public function testUnLibelleDejaUtiliseOuVideEstRefuse(): void
    {
        EtablissementFactory::createOne(['libelle' => 'CSP César']);
        $page = $this->page();
        $formulaire = $page->filter('dialog#nouvel-etablissement form')->form();

        $cas = [
            'déjà utilisé' => ['csp cesar', 'Un établissement porte déjà ce libellé.'],
            'vide' => ['   ', 'Saisissez le nom de l\'établissement.'],
            'trop long' => [str_repeat('a', 256), 'Cette chaîne est trop longue.'],
        ];
        foreach ($cas as $nom => [$libelle, $message]) {
            $page = $this->navigateur->submit($formulaire, ['etablissement[libelle]' => $libelle]);
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('dialog#nouvel-etablissement', $message);
            self::assertSame('true', $page->filter('[data-dialogue-ouvert-value]')->attr('data-dialogue-ouvert-value'), 'Panneau rouvert : '.$nom);
            self::assertCount(1, $page->filter('table.stack tbody tr'), 'La liste reste affichée.');
        }

        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['etablissement' => ['libelle' => 'CSP Nouveau', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame(1, EtablissementFactory::count());
    }

    public function testModifierLeLibelle(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        EtablissementFactory::createOne(['libelle' => 'CSP Magnan']);
        $formulaire = $this->pageFiche($etablissement)->filter('form[name="etablissement"]')->form();
        self::assertInputValueSame('etablissement[libelle]', 'CSP Bellerive');

        $this->navigateur->submit($formulaire, ['etablissement[libelle]' => 'CSP Bellerive']);
        self::assertResponseRedirects($this->fiche($etablissement), message: 'Son propre libellé est accepté.');

        $this->navigateur->submit($formulaire, ['etablissement[libelle]' => 'CSP MAGNAN']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="etablissement"]', 'Un établissement porte déjà ce libellé.');
        self::assertSelectorTextContains('h1', 'CSP Bellerive', 'Une saisie refusée ne touche pas l\'établissement.');

        $this->navigateur->submit($formulaire, ['etablissement[libelle]' => '   ']);
        self::assertResponseStatusCodeSame(422, 'Libellé vide.');
        self::assertSelectorTextContains('form[name="etablissement"]', 'Saisissez le nom de l\'établissement.');

        $this->navigateur->request('POST', $this->fiche($etablissement), ['etablissement' => ['libelle' => 'CSP Pirate', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame('CSP Bellerive', $this->relire($etablissement)->getLibelle(), 'Une saisie refusée ne touche pas l\'établissement.');

        $this->navigateur->submit($formulaire, ['etablissement[libelle]' => 'CSP Bellerive-Centre']);
        self::assertResponseRedirects($this->fiche($etablissement));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'L\'établissement CSP Bellerive-Centre est enregistré.');
        self::assertSame('CSP Bellerive-Centre', $this->relire($etablissement)->getLibelle());
    }

    /** Critère : un établissement désactivé disparaît du choix à l'inscription, et y revient une fois réactivé. */
    public function testSuspendreEtReactiverUnEtablissement(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        UtilisateurFactory::new()->client($etablissement)->many(2)->create();
        self::assertContains('CSP Bellerive', $this->etablissementsALInscription());

        $page = $this->pageFiche($etablissement);
        self::assertSelectorTextContains('.fiche-etablissement', 'Voir les 2 utilisateurs rattachés');
        self::assertSelectorTextContains('dialog#statut-etablissement', 'Les comptes rattachés à CSP Bellerive (2) ne pourront plus commander');

        $this->navigateur->request('POST', $this->fiche($etablissement).'/suspendre', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        self::assertTrue($this->relire($etablissement)->isActif());

        $this->navigateur->submit($page->filter('dialog#statut-etablissement form')->form());
        self::assertResponseRedirects($this->fiche($etablissement));
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'L\'établissement CSP Bellerive est suspendu.');
        self::assertSelectorTextContains('.statut-etablissement .chip', 'Inactif');
        self::assertSelectorTextContains('dialog#statut-etablissement', 'pourront de nouveau commander');
        self::assertFalse($this->relire($etablissement)->isActif());
        self::assertSame(2, UtilisateurFactory::repository()->count(['etablissement' => $etablissement->getId()]), 'Les comptes gardent leur rattachement.');
        self::assertNotContains('CSP Bellerive', $this->etablissementsALInscription());

        $this->navigateur->loginUser($this->administrateur, 'principal');
        $page = $this->navigateur->request('GET', $this->fiche($etablissement));
        $this->navigateur->submit($page->filter('dialog#statut-etablissement form')->form());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'L\'établissement CSP Bellerive est réactivé.');
        self::assertTrue($this->relire($etablissement)->isActif());
        self::assertContains('CSP Bellerive', $this->etablissementsALInscription());
    }

    public function testUnEtablissementInexistantRepond404(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        foreach ([['GET', ''], ['POST', '/suspendre'], ['POST', '/reactiver']] as [$methode, $suite]) {
            $this->navigateur->request($methode, self::PAGE.'/999999'.$suite);
            self::assertResponseStatusCodeSame(404, $methode.' '.$suite);
        }
    }

    /** @return list<string> établissements proposés sur la page d'inscription, à un visiteur */
    private function etablissementsALInscription(): array
    {
        $this->navigateur->getCookieJar()->clear();
        $page = $this->navigateur->request('GET', '/inscription');

        return array_values(array_filter($page->filter('select[name="inscription[etablissement]"] option')->each(static fn (Crawler $option): string => $option->attr('value') ? $option->text() : '')));
    }

    private function page(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE);
    }

    private function pageFiche(Etablissement $etablissement): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($etablissement));
    }

    private function fiche(Etablissement $etablissement): string
    {
        return self::PAGE.'/'.$etablissement->getId();
    }

    private function etablissementNomme(string $libelle): Etablissement
    {
        $etablissement = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Etablissement::class)->findOneBy(['libelle' => $libelle]);
        self::assertNotNull($etablissement, 'Établissement « '.$libelle.' » en base.');

        return $etablissement;
    }

    private function relire(Etablissement $etablissement): Etablissement
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Etablissement::class, $etablissement->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
