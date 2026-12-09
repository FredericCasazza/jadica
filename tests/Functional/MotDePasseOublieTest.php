<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use App\Service\ReinitialisationMotDePasse;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mot de passe oublié (F2.4) : même réponse que le compte existe ou non, e-mail avec lien (RG-16), lien expiré ou
 * déjà utilisé refusé, nouveau mot de passe et connexion, pot de miel, limite de 3 demandes par heure et par adresse.
 */
final class MotDePasseOublieTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string EMAIL = 'camille.martin@exemple.fr';
    private const string MESSAGE_ENVOYE = 'Si un compte existe pour cette adresse, un e-mail vient de lui être envoyé';

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        // Le limiteur garde ses compteurs dans le cache du disque : chaque test repart de zéro.
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testLaConnexionMeneAuMotDePasseOublie(): void
    {
        $page = $this->navigateur->request('GET', '/connexion');

        self::assertSame('/mot-de-passe-oublie', $page->selectLink('Mot de passe oublié ?')->attr('href'));

        $this->navigateur->request('GET', '/mot-de-passe-oublie');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Mot de passe oublié');
        self::assertSelectorExists('.pot-de-miel[aria-hidden="true"] input[name="demande_reinitialisation[siteWeb]"][tabindex="-1"]');
    }

    public function testLaReponseEstLaMemeQueLeCompteExisteOuNon(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        $this->demander(self::EMAIL);
        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(1);
        $messageCompteExistant = $this->navigateur->followRedirect()->filter('.toast')->text();

        $this->demander('inconnu@exemple.fr');
        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(0);
        $messageCompteInconnu = $this->navigateur->followRedirect()->filter('.toast')->text();

        self::assertStringContainsString(self::MESSAGE_ENVOYE, $messageCompteExistant);
        self::assertSame($messageCompteExistant, $messageCompteInconnu);
    }

    public function testUnCompteDesactiveRecoitLaMemeReponseSansEMail(): void
    {
        UtilisateurFactory::new()->inactif()->create(['email' => self::EMAIL]);

        $this->demander(self::EMAIL);

        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(0);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', self::MESSAGE_ENVOYE);
    }

    public function testUneAdresseInvalideOuUnJetonFauxSontRefuses(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        $this->demander('');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#demande_reinitialisation_email_erreurs', 'Saisissez l\'adresse e-mail de votre compte.');

        $this->demander('pas-un-email');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#demande_reinitialisation_email_erreurs', 'adresse e-mail valide');

        $this->demander(self::EMAIL, ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.login-form [role="alert"]', 'jeton CSRF');

        self::assertEmailCount(0);
    }

    public function testLePotDeMielRempliRepondCommeDHabitudeSansRienEnvoyer(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        $this->demander(self::EMAIL, ['siteWeb' => 'https://robot.example']);

        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(0);
        self::assertNull($this->utilisateur()->getDateExpirationJeton());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', self::MESSAGE_ENVOYE);
    }

    public function testAuDelaDeTroisDemandesParHeureEtParAdresseUnMessageFaitPatienter(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        for ($numero = 1; $numero <= 3; ++$numero) {
            $this->demander(self::EMAIL);
            self::assertResponseRedirects('/connexion', message: 'Demande '.$numero);
        }
        $this->demander(strtoupper(self::EMAIL));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.login-form [role="alert"]', 'Trop de demandes pour cette adresse. Réessayez dans');
        self::assertEmailCount(0);

        $this->demander('autre@exemple.fr');
        self::assertResponseRedirects('/connexion', message: 'Une autre adresse a sa propre limite.');
    }

    public function testLaLimiteVautAussiPourUneAdresseInconnue(): void
    {
        for ($numero = 1; $numero <= 3; ++$numero) {
            $this->demander('inconnu@exemple.fr');
        }
        $this->demander('inconnu@exemple.fr');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.login-form [role="alert"]', 'Trop de demandes');
    }

    public function testLeLienPermetDeChoisirUnNouveauMotDePasseEtConnecte(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $lien = $this->lienRecu();

        $page = $this->navigateur->request('GET', $lien);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertSelectorTextContains('h1', 'Nouveau mot de passe');
        self::assertSelectorTextContains('.sub', self::EMAIL);
        self::assertSelectorExists('input[autocomplete="username"][value="'.self::EMAIL.'"]');

        $this->navigateur->submit($page->selectButton('Enregistrer le mot de passe')->form([
            'changement_mot_de_passe[motDePasse][first]' => 'nouveau-mot-de-passe',
            'changement_mot_de_passe[motDePasse][second]' => 'nouveau-mot-de-passe',
        ]));

        self::assertResponseRedirects('/');
        $utilisateur = $this->utilisateur();
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, 'nouveau-mot-de-passe'));
        self::assertNull($utilisateur->getDateExpirationJeton(), 'Le jeton a servi.');
        self::assertNotNull($utilisateur->getDerniereConnexion(), 'La connexion automatique compte comme une connexion.');

        $this->navigateur->followRedirect();
        $this->navigateur->followRedirect();
        self::assertRouteSame('compte');
        self::assertSelectorTextContains('.toast', 'Votre mot de passe est modifié.');
    }

    public function testLeNouveauMotDePassePermetDeSeConnecter(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $this->changerMotDePasse($this->lienRecu(), 'nouveau-mot-de-passe');
        // Nouvelle visite, sans la session ouverte par la connexion automatique.
        $this->navigateur->getCookieJar()->clear();

        $page = $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submit($page->selectButton('Se connecter')->form(['email' => self::EMAIL, 'mot_de_passe' => 'nouveau-mot-de-passe']));

        self::assertResponseRedirects('http://localhost/');
    }

    public function testUnLienDejaUtiliseEstRefuse(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $lien = $this->lienRecu();
        $this->changerMotDePasse($lien, 'nouveau-mot-de-passe');
        $this->navigateur->getCookieJar()->clear();

        $this->navigateur->request('GET', $lien);

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Ce lien n\'est plus valable');
    }

    public function testUnLienExpireOuInconnuEstRefuse(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $lien = $this->lienRecu();
        $this->utilisateur()->definirJetonReinitialisation(basename($lien), new \DateTimeImmutable('-2 days -1 second'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach ([$lien => 'expiré', '/mot-de-passe-oublie/'.str_repeat('a', 64) => 'inconnu', '/mot-de-passe-oublie/court' => 'tronqué'] as $adresse => $cas) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/mot-de-passe-oublie', message: $cas);
        }

        $this->navigateur->request('POST', $lien, ['changement_mot_de_passe' => ['motDePasse' => ['first' => 'nouveau-mot-de-passe', 'second' => 'nouveau-mot-de-passe']]]);
        self::assertResponseRedirects('/mot-de-passe-oublie', message: 'Envoi du formulaire avec un lien expiré.');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->utilisateur(), UtilisateurFactory::MOT_DE_PASSE));
    }

    public function testUnLienDUnCompteDesactiveEstRefuse(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $lien = $this->lienRecu();
        $this->utilisateur()->setActif(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->navigateur->request('GET', $lien);

        self::assertResponseRedirects('/mot-de-passe-oublie');
    }

    public function testUnMotDePasseInvalideEstRefuseEtLeLienResteValable(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $lien = $this->lienRecu();

        $cas = [
            'trop court' => [['first' => '1234567', 'second' => '1234567'], 'au moins 8 caractères'],
            'différents' => [['first' => 'nouveau-mot-de-passe', 'second' => 'autre-mot-de-passe'], 'Les deux mots de passe ne sont pas identiques.'],
            'vide' => [['first' => '', 'second' => ''], 'Choisissez un mot de passe.'],
        ];
        foreach ($cas as $libelle => [$valeurs, $message]) {
            $page = $this->navigateur->request('GET', $lien);
            $this->navigateur->submit($page->selectButton('Enregistrer le mot de passe')->form([
                'changement_mot_de_passe[motDePasse][first]' => $valeurs['first'],
                'changement_mot_de_passe[motDePasse][second]' => $valeurs['second'],
            ]));

            self::assertResponseStatusCodeSame(422, $libelle);
            self::assertSelectorTextContains('#changement_mot_de_passe_motDePasse_first_erreurs', $message, $libelle);
        }

        $this->navigateur->request('GET', $lien);
        self::assertResponseIsSuccessful('Le lien sert encore.');
    }

    public function testUnUtilisateurConnecteEstRenvoyeVersLAccueil(): void
    {
        $utilisateur = UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $lien = $this->lienRecu();
        $this->navigateur->loginUser($utilisateur, 'principal');

        $this->navigateur->request('GET', '/mot-de-passe-oublie');
        self::assertResponseRedirects('/');

        $this->navigateur->request('GET', $lien);
        self::assertResponseRedirects('/');
    }

    public function testLeChangementDeconnecteLesAutresSessions(): void
    {
        $utilisateur = UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $this->navigateur->loginUser($utilisateur, 'principal');
        $this->navigateur->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful();

        $service = self::getContainer()->get(ReinitialisationMotDePasse::class);
        $service->changerMotDePasse($this->utilisateur(), 'nouveau-mot-de-passe');

        $this->navigateur->request('GET', '/mon-compte');
        self::assertResponseRedirects('http://localhost/connexion');
    }

    public function testLInscriptionDUneAdresseConnueProposeLeMotDePasseOublie(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $page = $this->navigateur->request('GET', '/inscription');
        $formulaire = $page->selectButton('Créer mon compte')->form();
        $formulaire['inscription[email]'] = self::EMAIL;

        $this->navigateur->submit($formulaire);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.email-connu a[href="/mot-de-passe-oublie"]');
    }

    /**
     * Envoie le formulaire de demande.
     *
     * @param array<string, string> $autres autres champs (siteWeb, _token)
     */
    private function demander(string $email, array $autres = []): void
    {
        $page = $this->navigateur->request('GET', '/mot-de-passe-oublie');
        $valeurs = $page->selectButton('Recevoir le lien')->form()->getPhpValues();
        $valeurs['demande_reinitialisation'] = array_replace($valeurs['demande_reinitialisation'], ['email' => $email, 'siteWeb' => ''], $autres);

        $this->navigateur->request('POST', '/mot-de-passe-oublie', $valeurs);
    }

    /** Demande un lien pour EMAIL et renvoie son chemin, lu dans l'e-mail reçu. */
    private function lienRecu(): string
    {
        $this->demander(self::EMAIL);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        if (1 !== preg_match('#https?://[^/]+(/mot-de-passe-oublie/[0-9a-f]{64})#', (string) $email->getTextBody(), $correspondance)) {
            self::fail('Aucun lien de réinitialisation dans l\'e-mail.');
        }

        return $correspondance[1];
    }

    private function changerMotDePasse(string $lien, string $motDePasse): void
    {
        $page = $this->navigateur->request('GET', $lien);
        $this->navigateur->submit($page->selectButton('Enregistrer le mot de passe')->form([
            'changement_mot_de_passe[motDePasse][first]' => $motDePasse,
            'changement_mot_de_passe[motDePasse][second]' => $motDePasse,
        ]));
        self::assertResponseRedirects('/');
    }

    private function utilisateur(): Utilisateur
    {
        $utilisateur = self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL);
        self::assertNotNull($utilisateur);

        return $utilisateur;
    }
}
