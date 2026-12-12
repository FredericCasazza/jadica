<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Repository\InvitationRepository;
use App\Repository\UtilisateurRepository;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Activation d'un compte depuis le lien d'invitation (F2.5) : compte créé avec le rôle et l'établissement prévus,
 * connexion ; invitation expirée, remplacée ou déjà utilisée refusée (RG-17).
 */
final class ActivationInvitationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string EMAIL = 'camille.martin@exemple.fr';
    private const string JETON = 'jeton-de-test';
    private const string LIEN = '/invitation/'.self::JETON;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    public function testLaPagePresenteLInvitation(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $this->creerInvitation(['role' => Utilisateur::ROLE_CHEF, 'etablissement' => $etablissement]);

        $this->navigateur->request('GET', self::LIEN);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertSelectorTextContains('h1', 'Activer mon compte');
        self::assertSelectorTextContains('.sub', 'Bonjour Camille');
        self::assertSelectorTextContains('.sub', 'Rôle : Chef cuisinier.');
        self::assertSelectorTextContains('.sub', 'Établissement : CSP Bellerive.');
        self::assertSelectorExists('input[autocomplete="username"][readonly][value="'.self::EMAIL.'"]');
        self::assertSelectorExists('input[name="acceptation_invitation[motDePasse][first]"][autocomplete="new-password"]');
        self::assertSelectorExists('input[name="acceptation_invitation[consentement]"][type="checkbox"]');
        // F6.3 : le consentement renvoie aux données personnelles, dans un nouvel onglet (le lien porte le jeton : la
        // page n'envoie pas de référent).
        self::assertSelectorTextSame('label[for="acceptation_invitation_consentement"] a[href="/donnees-personnelles"][target="_blank"]', 'Données personnelles (nouvel onglet)');
    }

    public function testLActivationCreeLeCompteEtConnecte(): void
    {
        $etablissement = EtablissementFactory::createOne();
        $this->creerInvitation(['etablissement' => $etablissement]);

        $this->activer('mot-de-passe-1');

        self::assertResponseRedirects('/');
        $utilisateur = $this->utilisateur();
        self::assertSame(['Camille', 'Martin'], [$utilisateur->getPrenom(), $utilisateur->getNom()]);
        self::assertSame([Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
        self::assertSame($etablissement->getId(), $utilisateur->getEtablissement()?->getId());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, 'mot-de-passe-1'));
        self::assertNotNull($utilisateur->getDerniereConnexion(), 'La connexion automatique compte comme une connexion.');
        self::assertNotNull(self::getContainer()->get(InvitationRepository::class)->trouverParJeton(self::JETON)?->getDateUtilisation());

        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.toast.ok', 'Votre compte est activé.');
    }

    public function testLeNouveauCompteSeConnecteAvecSonMotDePasse(): void
    {
        $this->creerInvitation(['role' => Utilisateur::ROLE_ADMIN, 'etablissement' => null]);
        $this->activer('mot-de-passe-1');
        $this->navigateur->getCookieJar()->clear();

        $page = $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submit($page->selectButton('Se connecter')->form(['email' => self::EMAIL, 'mot_de_passe' => 'mot-de-passe-1']));

        self::assertResponseRedirects('http://localhost/');
        self::assertNull($this->utilisateur()->getEtablissement());
        self::assertContains(Utilisateur::ROLE_ADMIN, $this->utilisateur()->getRoles());
    }

    public function testUnLienDejaUtiliseEstRefuse(): void
    {
        $this->creerInvitation();
        $this->activer('mot-de-passe-1');
        $this->navigateur->getCookieJar()->clear();

        $this->navigateur->request('GET', self::LIEN);

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Ce lien d\'invitation n\'est plus valable');
    }

    public function testUnLienExpireOuInconnuEstRefuse(): void
    {
        $this->creerInvitation(['maintenant' => new \DateTimeImmutable('-7 days -1 second')]);

        foreach ([self::LIEN => 'expiré', '/invitation/'.str_repeat('a', 64) => 'inconnu', '/invitation/court' => 'tronqué'] as $adresse => $cas) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/connexion', message: $cas);
        }

        $this->navigateur->request('POST', self::LIEN, ['acceptation_invitation' => ['motDePasse' => ['first' => 'mot-de-passe-1', 'second' => 'mot-de-passe-1'], 'consentement' => '1']]);
        self::assertResponseRedirects('/connexion', message: 'Envoi du formulaire avec un lien expiré.');
        self::assertNull(self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL));
    }

    public function testUneAdresseInscriteEntreTempsEstRenvoyeeVersLaConnexion(): void
    {
        $this->creerInvitation();
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        $this->navigateur->request('GET', self::LIEN);

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Un compte existe déjà avec cette adresse.');
        self::assertNull(self::getContainer()->get(InvitationRepository::class)->trouverParJeton(self::JETON)?->getDateUtilisation());
    }

    public function testLesSaisiesInvalidesSontRefuseesEtLeLienResteValable(): void
    {
        $this->creerInvitation();
        $cas = [
            'trop court' => [['first' => '1234567', 'second' => '1234567'], true, 'motDePasse_first', 'au moins 8 caractères'],
            'différents' => [['first' => 'mot-de-passe-1', 'second' => 'mot-de-passe-2'], true, 'motDePasse_first', 'Les deux mots de passe ne sont pas identiques.'],
            'vide' => [['first' => '', 'second' => ''], true, 'motDePasse_first', 'Choisissez un mot de passe.'],
            'sans consentement' => [['first' => 'mot-de-passe-1', 'second' => 'mot-de-passe-1'], false, 'consentement', 'Votre accord est nécessaire'],
        ];

        foreach ($cas as $libelle => [$motDePasse, $consentement, $champ, $message]) {
            $this->activer($motDePasse['first'], $motDePasse['second'], $consentement);

            self::assertResponseStatusCodeSame(422, $libelle);
            self::assertSelectorTextContains('#acceptation_invitation_'.$champ.'_erreurs', $message, $libelle);
        }

        self::assertNull(self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL));
        $this->navigateur->request('GET', self::LIEN);
        self::assertResponseIsSuccessful('Le lien sert encore.');
    }

    public function testUnJetonCsrfFauxEstRefuse(): void
    {
        $this->creerInvitation();

        $this->navigateur->request('POST', self::LIEN, ['acceptation_invitation' => ['motDePasse' => ['first' => 'mot-de-passe-1', 'second' => 'mot-de-passe-1'], 'consentement' => '1', '_token' => 'faux']]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL));
    }

    public function testUnUtilisateurConnecteEstRenvoyeVersLAccueil(): void
    {
        $this->creerInvitation();
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');

        $this->navigateur->request('GET', self::LIEN);

        self::assertResponseRedirects('/');
        self::assertNull(self::getContainer()->get(InvitationRepository::class)->trouverParJeton(self::JETON)?->getDateUtilisation());
    }

    /** @param array<string, mixed> $attributs */
    private function creerInvitation(array $attributs = []): void
    {
        InvitationFactory::createOne(['email' => self::EMAIL, 'prenom' => 'Camille', 'nom' => 'Martin', 'jeton' => self::JETON] + $attributs);
    }

    private function activer(string $motDePasse, ?string $confirmation = null, bool $consentement = true): void
    {
        $page = $this->navigateur->request('GET', self::LIEN);
        $formulaire = $page->selectButton('Activer mon compte')->form([
            'acceptation_invitation[motDePasse][first]' => $motDePasse,
            'acceptation_invitation[motDePasse][second]' => $confirmation ?? $motDePasse,
        ]);
        $case = $formulaire['acceptation_invitation[consentement]'];
        self::assertInstanceOf(ChoiceFormField::class, $case);
        $consentement ? $case->tick() : $case->untick();
        $this->navigateur->submit($formulaire);
    }

    private function utilisateur(): Utilisateur
    {
        $utilisateur = self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL);
        self::assertNotNull($utilisateur);

        return $utilisateur;
    }
}
