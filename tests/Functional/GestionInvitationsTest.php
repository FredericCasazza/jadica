<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invitation;
use App\Entity\Utilisateur;
use App\Repository\InvitationRepository;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Invitations côté gestion (F2.5) : réservées aux administrateurs ; e-mail déjà inscrit refusé ; renvoyer une
 * invitation en crée une nouvelle et invalide l'ancienne (RG-17).
 */
final class GestionInvitationsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/utilisateurs/inviter';
    private const string EMAIL = 'camille.martin@exemple.fr';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create(['prenom' => 'Dominique', 'nom' => 'Leroy']);
    }

    /** Depuis F2.8, l'entrée « Utilisateurs » mène à la liste, d'où le bouton « Inviter un utilisateur » mène ici. */
    public function testLaBarreLateraleMeneAuxUtilisateursPourLesAdministrateursSeulement(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');
        $page = $this->navigateur->request('GET', '/gestion');
        self::assertSame('/gestion/utilisateurs', $page->filter('.g-side')->selectLink('Utilisateurs')->attr('href'));
        $page = $this->navigateur->click($page->filter('.g-side')->selectLink('Utilisateurs')->link());
        self::assertSame(self::PAGE, $page->selectLink('Inviter un utilisateur')->attr('href'));

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $page = $this->navigateur->request('GET', '/gestion');
        self::assertCount(0, $page->filter('.g-side')->selectLink('Utilisateurs'));
    }

    public function testSeulsLesAdministrateursInvitent(): void
    {
        $invitation = InvitationFactory::createOne();

        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion', message: 'Visiteur anonyme.');

        foreach (['client' => UtilisateurFactory::new()->client()->create(), 'chef' => UtilisateurFactory::new()->chef()->create()] as $cas => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            $this->navigateur->request('GET', self::PAGE);
            self::assertResponseStatusCodeSame(403, $cas);
            $this->navigateur->request('POST', $this->lienRenvoi($invitation));
            self::assertResponseStatusCodeSame(403, $cas.' (renvoi)');
        }
        self::assertEmailCount(0);
    }

    public function testLeFormulaireProposeLesRolesEtLesEtablissementsActifs(): void
    {
        EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        EtablissementFactory::createOne(['libelle' => 'CS Aubière']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'CS Fermé']);

        $page = $this->pageInvitation();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Utilisateurs');
        self::assertSelectorExists('.g-side a[aria-current="page"][href="/gestion/utilisateurs"]', 'Rubrique Utilisateurs.');
        self::assertSame(['Client', 'Chef cuisinier', 'Administrateur'], $this->options($page, 'invitation[role]'));
        self::assertSame(['Aucun établissement', 'CS Aubière', 'CSP Bellerive'], $this->options($page, 'invitation[etablissement]'));
        self::assertSelectorTextContains('.invitations', 'Aucune invitation en attente');
    }

    public function testInviterUnClientEnvoieLEMailEtLAfficheEnAttente(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);

        $this->inviter(['email' => ' Camille.Martin@Exemple.fr ', 'etablissement' => (string) $etablissement->getId()]);

        self::assertResponseRedirects(self::PAGE);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEquals([new Address(self::EMAIL, 'Camille Martin')], $email->getTo());
        self::assertEmailHtmlBodyContains($email, 'Dominique Leroy vous invite');

        $invitation = $this->invitation();
        self::assertSame(Utilisateur::ROLE_CLIENT, $invitation->getRole());
        self::assertSame($etablissement->getId(), $invitation->getEtablissement()?->getId());
        self::assertSame($this->administrateur->getId(), $invitation->getCreePar()?->getId());

        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Invitation envoyée à '.self::EMAIL.'.');
        self::assertSelectorTextContains('.invitations tbody tr', 'Camille Martin');
        self::assertSelectorTextContains('.invitations tbody tr', self::EMAIL);
        self::assertSelectorTextContains('.invitations tbody tr', 'Client');
        self::assertSelectorTextContains('.invitations tbody tr', 'CSP Bellerive');
        self::assertSelectorTextContains('.invitations tbody tr .chip.green', 'Valable jusqu\'au');
    }

    public function testInviterUnChefSansEtablissement(): void
    {
        $this->inviter(['role' => Utilisateur::ROLE_CHEF, 'etablissement' => '']);

        self::assertResponseRedirects(self::PAGE);
        $invitation = $this->invitation();
        self::assertSame(Utilisateur::ROLE_CHEF, $invitation->getRole());
        self::assertNull($invitation->getEtablissement());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.invitations tbody tr', 'Chef cuisinier');
        self::assertSelectorTextContains('.invitations tbody tr', 'Aucun établissement');
    }

    public function testUneAdresseDejaInscriteEstRefusee(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        $this->inviter(['email' => 'CAMILLE.Martin@exemple.fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#invitation_email_erreurs', 'Un compte existe déjà avec cette adresse e-mail.');
        self::assertEmailCount(0);
        self::assertSame([], $this->depot()->findAll());
    }

    public function testLesSaisiesInvalidesSontRefusees(): void
    {
        $inactif = EtablissementFactory::new()->inactif()->create();
        $cas = [
            'prénom vide' => [['prenom' => '  '], 'prenom', 'Saisissez le prénom.'],
            'nom trop long' => [['nom' => str_repeat('a', 61)], 'nom', '60 caractères'],
            'e-mail vide' => [['email' => ''], 'email', 'Saisissez l\'adresse e-mail.'],
            'e-mail invalide' => [['email' => 'camille.exemple.fr'], 'email', 'adresse e-mail valide'],
            'client sans établissement' => [['etablissement' => ''], 'etablissement', 'Choisissez l\'établissement du client invité.'],
            'établissement désactivé' => [['etablissement' => (string) $inactif->getId()], 'etablissement', 'Cet établissement n\'est pas proposé.'],
            'établissement inconnu' => [['etablissement' => '999999'], 'etablissement', 'Cet établissement n\'est pas proposé.'],
            'rôle inconnu' => [['role' => 'ROLE_SUPER_ADMIN'], 'role', 'Choisissez l\'un des rôles proposés.'],
            'rôle de base' => [['role' => Utilisateur::ROLE_UTILISATEUR], 'role', 'Choisissez l\'un des rôles proposés.'],
        ];

        foreach ($cas as $libelle => [$valeurs, $champ, $message]) {
            $this->inviter($valeurs);

            self::assertResponseStatusCodeSame(422, $libelle);
            self::assertSelectorTextContains('#invitation_'.$champ.'_erreurs', $message, $libelle);
        }
        self::assertEmailCount(0);
        self::assertSame([], $this->depot()->findAll());
    }

    public function testLesValeursAuxBornesSontAcceptees(): void
    {
        $prenom = str_repeat('é', 60);
        $nom = str_repeat('ï', 60);

        $this->inviter(['prenom' => $prenom, 'nom' => $nom, 'role' => Utilisateur::ROLE_ADMIN, 'etablissement' => '']);

        self::assertResponseRedirects(self::PAGE);
        self::assertSame([$prenom, $nom], [$this->invitation()->getPrenom(), $this->invitation()->getNom()]);
    }

    public function testUnJetonCsrfFauxEstRefuse(): void
    {
        $this->inviter(['_token' => 'faux']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invitations [role="alert"]');
        self::assertSame([], $this->depot()->findAll());
    }

    public function testRenvoyerCreeUneNouvelleInvitationEtInvalideLAncienne(): void
    {
        $ancienne = InvitationFactory::createOne(['email' => self::EMAIL, 'prenom' => 'Camille', 'nom' => 'Martin', 'jeton' => 'ancien-jeton', 'maintenant' => new \DateTimeImmutable('-10 days')]);
        $page = $this->pageInvitation();
        self::assertSelectorTextContains('.invitations tbody tr .chip.muted', 'Expirée le');

        self::assertSelectorExists('button[aria-label="Renvoyer l\'invitation à Camille Martin"]');
        $this->navigateur->submit($page->selectButton('Renvoyer')->form());

        self::assertResponseRedirects(self::PAGE);
        self::assertEmailCount(1);
        $invitations = $this->depot()->findBy(['email' => self::EMAIL], ['id' => 'ASC']);
        self::assertCount(2, $invitations);
        self::assertSame($ancienne->getId(), $invitations[0]->getId());
        self::assertFalse($invitations[0]->isUtilisable(new \DateTimeImmutable()));
        self::assertTrue($invitations[1]->isUtilisable(new \DateTimeImmutable()));

        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Nouvelle invitation envoyée à '.self::EMAIL);
        self::assertCount(1, $this->navigateur->getCrawler()->filter('.invitations tbody tr'), 'Seule la nouvelle est en attente.');
        self::assertSelectorTextContains('.invitations tbody tr .chip.green', 'Valable jusqu\'au');

        $this->navigateur->getCookieJar()->clear();
        $this->navigateur->request('GET', '/invitation/ancien-jeton');
        self::assertResponseRedirects('/connexion', message: 'L\'ancien lien ne fonctionne plus.');
    }

    public function testRenvoyerAvecUnJetonCsrfFauxEstRefuse(): void
    {
        $invitation = InvitationFactory::createOne();
        $this->navigateur->loginUser($this->administrateur, 'principal');

        $this->navigateur->request('POST', $this->lienRenvoi($invitation), ['_token' => 'faux']);

        self::assertResponseStatusCodeSame(403);
        self::assertEmailCount(0);
        self::assertCount(1, $this->depot()->findAll());
    }

    public function testRenvoyerUneInvitationUtiliseeOuDUneAdresseInscriteEstRefuse(): void
    {
        $utilisee = InvitationFactory::createOne();
        $utilisee->marquerUtilisee(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $inscrite = InvitationFactory::createOne(['email' => self::EMAIL]);
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        // Une invitation en attente, pour que la page porte un formulaire de renvoi et son jeton.
        InvitationFactory::createOne();
        $this->pageInvitation();
        $jeton = $this->jetonCsrf();

        foreach ([[$utilisee, 'Cette invitation a déjà servi.'], [$inscrite, 'Un compte existe déjà avec cette adresse']] as [$invitation, $message]) {
            $this->navigateur->request('POST', $this->lienRenvoi($invitation), ['_token' => $jeton]);
            self::assertResponseRedirects(self::PAGE);
            $this->navigateur->followRedirect();
            self::assertSelectorTextContains('.toast.err', $message);
        }
        self::assertEmailCount(0);
        self::assertCount(3, $this->depot()->findAll());
    }

    public function testUnEnvoiImpossibleGardeLInvitationEtLeSignale(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        // Le même noyau sert toutes les requêtes du test, pour garder le faux service d'envoi.
        $this->navigateur->disableReboot();
        self::getContainer()->set(MailerInterface::class, $mailer);
        $message = 'L\'invitation est enregistrée, mais l\'e-mail n\'a pas pu être envoyé.';

        $this->inviter();

        self::assertResponseRedirects(self::PAGE);
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', $message);
        self::assertTrue($this->invitation()->isUtilisable(new \DateTimeImmutable()));
        self::assertSelectorTextContains('.invitations tbody tr', self::EMAIL);

        $this->navigateur->submit($page->selectButton('Renvoyer')->form());

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', $message);
        self::assertCount(2, $this->depot()->findBy(['email' => self::EMAIL]), 'La nouvelle invitation est enregistrée, à renvoyer encore.');
    }

    public function testRenvoyerUneInvitationInexistanteDonneUne404(): void
    {
        InvitationFactory::createOne();
        $this->pageInvitation();

        $this->navigateur->request('POST', '/gestion/utilisateurs/invitations/999999/renvoyer', ['_token' => $this->jetonCsrf()]);

        self::assertResponseStatusCodeSame(404);
    }

    private function pageInvitation(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE);
    }

    /**
     * Envoie le formulaire d'invitation : Camille Martin, client du premier établissement actif, sauf valeurs données.
     *
     * @param array<string, string> $valeurs
     */
    private function inviter(array $valeurs = []): void
    {
        if (!\array_key_exists('etablissement', $valeurs)) {
            $valeurs['etablissement'] = (string) EtablissementFactory::createOne()->getId();
        }
        $page = $this->pageInvitation();
        $donnees = $page->selectButton('Envoyer l\'invitation')->form()->getPhpValues();
        $donnees['invitation'] = array_replace($donnees['invitation'], [
            'prenom' => 'Camille',
            'nom' => 'Martin',
            'email' => self::EMAIL,
            'role' => Utilisateur::ROLE_CLIENT,
        ], $valeurs);

        $this->navigateur->request('POST', self::PAGE, $donnees);
    }

    /** @return list<string> */
    private function options(Crawler $page, string $nom): array
    {
        return $page->filter('select[name="'.$nom.'"] option')->each(static fn (Crawler $option): string => $option->text());
    }

    private function jetonCsrf(): string
    {
        return (string) $this->navigateur->getCrawler()->filter('form[action$="/renvoyer"] input[name="_token"]')->attr('value');
    }

    private function lienRenvoi(Invitation $invitation): string
    {
        return '/gestion/utilisateurs/invitations/'.$invitation->getId().'/renvoyer';
    }

    private function invitation(): Invitation
    {
        $invitation = $this->depot()->findOneBy(['email' => self::EMAIL]);
        self::assertNotNull($invitation);

        return $invitation;
    }

    private function depot(): InvitationRepository
    {
        return self::getContainer()->get(InvitationRepository::class);
    }
}
