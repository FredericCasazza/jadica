<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\DemandeClient;
use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Repository\DemandeClientRepository;
use App\Service\DemandesClient;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Traitement des demandes client (F2.6) : réservé aux administrateurs ; accepter (RG-15) ou refuser avec un motif ;
 * une demande traitée ne peut plus l'être ; après acceptation, l'utilisateur accède aux menus à sa requête suivante.
 */
final class GestionDemandesTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/demandes';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create(['prenom' => 'Dominique', 'nom' => 'Leroy']);
    }

    public function testSeulsLesAdministrateursTraitentLesDemandes(): void
    {
        $demande = $this->demande();

        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion', message: 'Visiteur anonyme.');

        $cas = [
            'utilisateur' => UtilisateurFactory::createOne(),
            'client' => UtilisateurFactory::new()->client()->create(),
            'chef' => UtilisateurFactory::new()->chef()->create(),
        ];
        foreach ($cas as $role => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            $this->navigateur->request('GET', self::PAGE);
            self::assertResponseStatusCodeSame(403, $role);
            self::assertStringNotContainsString('Demandes d\'accès', (string) $this->navigateur->getResponse()->getContent(), $role);
            foreach (['accepter', 'refuser'] as $action) {
                $this->navigateur->request('POST', $this->lien($demande, $action));
                self::assertResponseStatusCodeSame(403, $role.' : '.$action);
            }
        }

        self::assertTrue($this->relire($demande)->isEnAttente());
        self::assertEmailCount(0);
    }

    public function testLaPageListeLesDemandesEnAttenteEtLaBarreLateraleLesCompte(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $ancienne = $this->demande(['prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'camille@exemple.fr'], $bellerive, '2026-12-01 10:00');
        $this->demande(['prenom' => 'Lou', 'nom' => 'Bernard'], EtablissementFactory::createOne(['libelle' => 'CS Aubière']), '2026-12-08 10:00');

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Demandes d\'accès');
        self::assertSelectorExists('.g-side a[aria-current="page"][href="'.self::PAGE.'"]');
        self::assertSelectorTextContains('.g-side a[href="'.self::PAGE.'"] em', '2');
        $lignes = $page->filter('#titre-en-attente')->closest('section')?->filter('tbody tr');
        self::assertNotNull($lignes);
        self::assertCount(2, $lignes);
        self::assertStringContainsString('Camille Martin', $lignes->eq(0)->text(), 'Les plus anciennes d\'abord.');
        self::assertStringContainsString('camille@exemple.fr', $lignes->eq(0)->text());
        self::assertStringContainsString('CSP Bellerive', $lignes->eq(0)->text());
        self::assertStringContainsString('1 déc. 2026', $lignes->eq(0)->text());
        self::assertStringContainsString('Lou Bernard', $lignes->eq(1)->text());
        self::assertSelectorExists('form[action="'.$this->lien($ancienne, 'accepter').'"]');
        self::assertSelectorExists('form[action="'.$this->lien($ancienne, 'refuser').'"] textarea[maxlength="500"]');
        self::assertSelectorTextContains('.demandes', 'Aucune demande traitée');
    }

    public function testSansDemandeLaPageLeDitEtLaBarreLateraleNAffichePasDeNombre(): void
    {
        $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.demandes', 'Aucune demande en attente');
        self::assertSelectorExists('.g-side a[href="'.self::PAGE.'"]');
        self::assertSelectorNotExists('.g-side a[href="'.self::PAGE.'"] em');
    }

    public function testAccepterRendLUtilisateurClientEtLePrevient(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $demande = $this->demande(['prenom' => 'Camille', 'nom' => 'Martin'], $etablissement);
        $page = $this->page();

        $this->navigateur->submit($page->filter('form[action="'.$this->lien($demande, 'accepter').'"]')->form());

        self::assertResponseRedirects(self::PAGE);
        $demande = $this->relire($demande);
        self::assertSame('acceptee', $demande->getStatut()->value);
        self::assertSame($this->administrateur->getId(), $demande->getTraiteePar()?->getId());
        self::assertContains(Utilisateur::ROLE_CLIENT, $demande->getUtilisateur()->getRoles());
        self::assertSame($etablissement->getId(), $demande->getUtilisateur()->getEtablissement()?->getId());
        self::assertEmailCount(1);

        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Camille Martin est désormais client de CSP Bellerive.');
        self::assertSelectorTextContains('.demandes', 'Aucune demande en attente');
        self::assertSelectorNotExists('.g-side a[href="'.self::PAGE.'"] em');
        $historique = $this->navigateur->getCrawler()->filter('#titre-historique')->closest('section')?->filter('tbody tr');
        self::assertNotNull($historique);
        self::assertCount(1, $historique);
        self::assertStringContainsString('Acceptée', $historique->text());
        self::assertStringContainsString('par Dominique Leroy', $historique->text());
    }

    public function testRefuserAvecUnMotifLeGardeEtLAfficheDansLHistorique(): void
    {
        $demande = $this->demande(['prenom' => 'Camille', 'nom' => 'Martin'], EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']));
        $page = $this->page();
        $formulaire = $page->filter('form[action="'.$this->lien($demande, 'refuser').'"]')->form();
        $formulaire['refus_'.$demande->getId().'[motif]'] = 'Vous n\'êtes pas affecté à cette caserne.';

        $this->navigateur->submit($formulaire);

        self::assertResponseRedirects(self::PAGE);
        $demande = $this->relire($demande);
        self::assertTrue($demande->isRefusee());
        self::assertSame('Vous n\'êtes pas affecté à cette caserne.', $demande->getMotifRefus());
        self::assertNotContains(Utilisateur::ROLE_CLIENT, $demande->getUtilisateur()->getRoles());
        self::assertEmailCount(1);
        self::assertEmailTextBodyContains(self::getMailerMessage() ?? self::fail('E-mail attendu.'), 'Vous n\'êtes pas affecté à cette caserne.');

        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La demande de Camille Martin pour CSP Bellerive est refusée.');
        self::assertSelectorTextContains('.demandes .chip.red', 'Refusée');
        self::assertSelectorTextContains('.demandes td.motif', 'Vous n\'êtes pas affecté à cette caserne.');
    }

    /** L'administrateur qui a traité la demande a été supprimé depuis : la demande reste dans l'historique. */
    public function testLHistoriqueGardeUneDemandeDontLAdministrateurAEteSupprime(): void
    {
        $autreAdministrateur = UtilisateurFactory::new()->admin()->create();
        $demande = $this->demande(['prenom' => 'Camille', 'nom' => 'Martin']);
        self::getContainer()->get(DemandesClient::class)->refuser($demande, $autreAdministrateur, null);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->remove($entityManager->find(Utilisateur::class, $autreAdministrateur->getId()) ?? self::fail());
        $entityManager->flush();
        self::assertNull($this->relire($demande)->getTraiteePar());

        $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.demandes tbody', 'Camille Martin');
        self::assertSelectorTextContains('.demandes tbody', 'par un administrateur supprimé');
    }

    public function testRefuserSansMotif(): void
    {
        $demande = $this->demande();
        $page = $this->page();

        $this->navigateur->submit($page->filter('form[action="'.$this->lien($demande, 'refuser').'"]')->form());

        self::assertResponseRedirects(self::PAGE);
        $demande = $this->relire($demande);
        self::assertTrue($demande->isRefusee());
        self::assertNull($demande->getMotifRefus());
    }

    public function testUnMotifTropLongEstRefuseSansTraiterLaDemande(): void
    {
        $demande = $this->demande();
        $page = $this->page();
        $valeurs = $page->filter('form[action="'.$this->lien($demande, 'refuser').'"]')->form()->getPhpValues();
        $valeurs['refus_'.$demande->getId()]['motif'] = str_repeat('a', 501);

        $this->navigateur->request('POST', $this->lien($demande, 'refuser'), $valeurs);

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Le motif ne doit pas dépasser 500 caractères.');
        self::assertTrue($this->relire($demande)->isEnAttente());
        self::assertEmailCount(0);
    }

    public function testUnMotifDeCinqCentsCaracteresEstAccepte(): void
    {
        $demande = $this->demande();
        $page = $this->page();
        $formulaire = $page->filter('form[action="'.$this->lien($demande, 'refuser').'"]')->form();
        $formulaire['refus_'.$demande->getId().'[motif]'] = str_repeat('é', 500);

        $this->navigateur->submit($formulaire);

        self::assertSame(str_repeat('é', 500), $this->relire($demande)->getMotifRefus());
    }

    public function testLesJetonsCsrfFauxSontRefuses(): void
    {
        $demande = $this->demande();
        $this->page();

        $this->navigateur->request('POST', $this->lien($demande, 'accepter'), ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);

        $this->navigateur->request('POST', $this->lien($demande, 'refuser'), ['refus_'.$demande->getId() => ['motif' => '', '_token' => 'faux']]);
        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorExists('.toast.err');

        $this->navigateur->request('POST', $this->lien($demande, 'refuser'));
        self::assertResponseStatusCodeSame(403, 'Formulaire absent.');

        self::assertTrue($this->relire($demande)->isEnAttente());
        self::assertEmailCount(0);
    }

    /** Critère : une demande traitée ne peut plus l'être une seconde fois (deux administrateurs, ou deux onglets). */
    public function testUneDemandeTraiteeNePeutPlusLEtre(): void
    {
        $demande = $this->demande();
        $page = $this->page();
        $accepter = $page->filter('form[action="'.$this->lien($demande, 'accepter').'"]')->form();
        $refuser = $page->filter('form[action="'.$this->lien($demande, 'refuser').'"]')->form();

        $this->navigateur->submit($accepter);
        self::assertEmailCount(1);

        foreach ([$accepter, $refuser] as $formulaire) {
            $this->navigateur->submit($formulaire);
            self::assertResponseRedirects(self::PAGE);
            $this->navigateur->followRedirect();
            self::assertSelectorTextContains('.toast.err', 'Cette demande a déjà été traitée.');
        }
        self::assertSame('acceptee', $this->relire($demande)->getStatut()->value);
        self::assertNull($this->relire($demande)->getMotifRefus());
        self::assertEmailCount(0, 'Aucun e-mail de plus (compté par requête).');
    }

    public function testUneDemandePourUnEtablissementDesactiveNePeutQueEtreRefusee(): void
    {
        $demande = $this->demande([], EtablissementFactory::new()->inactif()->create(['libelle' => 'CS Fermé']), '2026-12-01');
        $this->demande(); // Pour que la page porte un formulaire « Accepter » et son jeton.
        $page = $this->page();

        self::assertSelectorTextContains('.demandes tbody tr', 'Désactivé');
        self::assertSelectorNotExists('form[action="'.$this->lien($demande, 'accepter').'"]');
        self::assertSelectorExists('form[action="'.$this->lien($demande, 'refuser').'"]');

        $this->navigateur->request('POST', $this->lien($demande, 'accepter'), ['_token' => $this->jetonCsrf($page)]);

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'L\'établissement CS Fermé est désactivé');
        self::assertTrue($this->relire($demande)->isEnAttente());
        self::assertEmailCount(0);
    }

    public function testUneDemandeInexistanteDonneUne404(): void
    {
        $this->demande();
        $page = $this->page();

        $this->navigateur->request('POST', '/gestion/demandes/999999/accepter', ['_token' => $this->jetonCsrf($page)]);
        self::assertResponseStatusCodeSame(404);
        $this->navigateur->request('POST', '/gestion/demandes/999999/refuser');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnEnvoiImpossibleGardeLaDecisionEtLeSignale(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        // Le même noyau sert toutes les requêtes du test, pour garder le faux service d'envoi.
        $this->navigateur->disableReboot();
        self::getContainer()->set(MailerInterface::class, $mailer);
        $demande = $this->demande(['prenom' => 'Camille', 'nom' => 'Martin']);
        $page = $this->page();

        $this->navigateur->submit($page->filter('form[action="'.$this->lien($demande, 'accepter').'"]')->form());

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Camille Martin est désormais client de');
        self::assertSelectorTextContains('.toast.err', 'mais l\'e-mail n\'a pas pu lui être envoyé.');
        self::assertSame('acceptee', $this->relire($demande)->getStatut()->value);
    }

    public function testLHistoriqueEstPagine(): void
    {
        $service = self::getContainer()->get(DemandesClient::class);
        for ($i = 0; $i < 21; ++$i) {
            $service->refuser($this->demande(), $this->administrateur, null);
        }

        $page = $this->page();
        self::assertCount(20, $page->filter('#titre-historique')->closest('section')?->filter('tbody tr') ?? self::fail());
        self::assertSelectorTextContains('.pager', 'Page 1 sur 2');

        $page = $this->navigateur->request('GET', self::PAGE.'?page=2');
        self::assertCount(1, $page->filter('#titre-historique')->closest('section')?->filter('tbody tr') ?? self::fail());

        $this->navigateur->request('GET', self::PAGE.'?page=99');
        self::assertResponseIsSuccessful('Une page hors limites ramène à la dernière.');
    }

    /**
     * Critère : après acceptation, l'utilisateur accède aux menus à sa prochaine requête, sans se reconnecter (décision
     * de l'analyse : la session est mise à jour, StockageJetonRolesAJour).
     */
    public function testApresAcceptationLUtilisateurAccedeAuxMenusSansSeReconnecter(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris'))); // « Bonjour » avant 18 h (F4.1)
        $demande = $this->demande(['email' => 'camille@exemple.fr']);
        $this->seConnecter('camille@exemple.fr');
        $this->navigateur->request('GET', '/');
        self::assertResponseRedirects('/mon-compte', message: 'Pas encore client.');

        self::getContainer()->get(DemandesClient::class)->accepter($this->relire($demande), $this->administrateurGere());

        $this->navigateur->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour');
        $this->navigateur->request('GET', '/');
        self::assertResponseIsSuccessful('La session garde les nouveaux rôles.');
    }

    /** Un rôle retiré (ou un compte désactivé, RG-23) ferme toujours la session. */
    public function testUnRoleRetireFermeToujoursLaSession(): void
    {
        UtilisateurFactory::new()->client()->create(['email' => 'camille@exemple.fr']);
        $this->seConnecter('camille@exemple.fr');
        $this->navigateur->request('GET', '/');
        self::assertResponseIsSuccessful();

        $utilisateur = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Utilisateur::class)->findOneBy(['email' => 'camille@exemple.fr']);
        self::assertNotNull($utilisateur);
        $utilisateur->setRoles([]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->navigateur->request('GET', '/');
        self::assertResponseRedirects('/connexion');
    }

    private function seConnecter(string $email): void
    {
        $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submitForm('Se connecter', ['email' => $email, 'mot_de_passe' => UtilisateurFactory::MOT_DE_PASSE]);
        self::assertResponseRedirects('/');
    }

    /**
     * Demande en attente d'un utilisateur sans rôle.
     *
     * @param array<string, mixed> $utilisateur
     */
    private function demande(array $utilisateur = [], ?Etablissement $etablissement = null, string $date = 'now'): DemandeClient
    {
        return DemandeClientFactory::createOne([
            'utilisateur' => UtilisateurFactory::createOne($utilisateur),
            'etablissement' => $etablissement ?? EtablissementFactory::createOne(),
            'dateCreation' => new \DateTimeImmutable($date),
        ]);
    }

    /** L'administrateur, géré par l'EntityManager même après un clear(). */
    private function administrateurGere(): Utilisateur
    {
        $administrateur = self::getContainer()->get(EntityManagerInterface::class)->find(Utilisateur::class, $this->administrateur->getId());
        self::assertNotNull($administrateur);

        return $administrateur;
    }

    private function page(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE);
    }

    private function jetonCsrf(Crawler $page): string
    {
        return (string) $page->filter('form[action$="/accepter"] input[name="_token"]')->attr('value');
    }

    private function lien(DemandeClient $demande, string $action): string
    {
        return '/gestion/demandes/'.$demande->getId().'/'.$action;
    }

    private function relire(DemandeClient $demande): DemandeClient
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = self::getContainer()->get(DemandeClientRepository::class)->find($demande->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
