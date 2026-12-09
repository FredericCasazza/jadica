<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ConnexionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    public function testUnVisiteurAnonymeEstRedirigeVersLaConnexion(): void
    {
        $this->navigateur->request('GET', '/');

        self::assertResponseRedirects('/connexion');
    }

    public function testLaPageDeConnexionAfficheLeFormulaire(): void
    {
        $this->navigateur->request('GET', '/connexion');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Connexion');
        self::assertSelectorExists('input[name="email"]');
        self::assertSelectorExists('input[name="mot_de_passe"]');
    }

    public function testUnMauvaisMotDePasseAfficheUneErreurEnFrancais(): void
    {
        UtilisateurFactory::createOne(['email' => 'chef@exemple.fr']);

        $this->seConnecter('chef@exemple.fr', 'mauvais-mot-de-passe');

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.form-err', 'Identifiants invalides');
    }

    public function testUnUtilisateurSeConnecteEtArriveSurLAccueil(): void
    {
        UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr', 'prenom' => 'Camille']);

        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        self::assertResponseRedirects('/');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Bonjour Camille');
    }

    public function testUnClientRattacheAUnEtablissementResteConnecte(): void
    {
        // L'établissement est une relation chargée à la demande : l'utilisateur doit passer par la session sans erreur.
        UtilisateurFactory::new()->client(EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']))
            ->create(['email' => 'client@exemple.fr', 'prenom' => 'Camille']);

        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);
        $this->navigateur->followRedirect();
        $this->navigateur->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Camille');
    }

    public function testLEmailEstInsensibleALaCasse(): void
    {
        UtilisateurFactory::createOne(['email' => 'client@exemple.fr']);

        $this->seConnecter('Client@Exemple.FR', UtilisateurFactory::MOT_DE_PASSE);

        self::assertResponseRedirects('/');
    }

    public function testUnUtilisateurSeDeconnecteParLeMenuDuCompte(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');
        $this->navigateur->request('GET', '/');

        $this->navigateur->submitForm('Se déconnecter');

        self::assertResponseRedirects('/connexion');
        $this->navigateur->request('GET', '/');
        self::assertResponseRedirects('/connexion');
    }

    public function testLaDeconnexionSansJetonEstRefusee(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');

        $this->navigateur->request('POST', '/deconnexion', ['_csrf_token' => 'jeton-invalide']);
        $this->navigateur->request('GET', '/');

        self::assertResponseIsSuccessful();
    }

    public function testUnLienDeDeconnexionNeSuffitPas(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');

        $this->navigateur->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
    }

    public function testLaConnexionEstBloqueeApresCinqEchecsEnUneMinute(): void
    {
        // Adresse unique : le compteur de tentatives vit dans le cache, qui survit d'une exécution des tests à l'autre.
        $email = 'limite-'.bin2hex(random_bytes(4)).'@exemple.fr';
        UtilisateurFactory::createOne(['email' => $email]);

        for ($tentative = 1; $tentative <= 5; ++$tentative) {
            $this->seConnecter($email, 'mauvais-mot-de-passe');
        }
        $this->seConnecter($email, UtilisateurFactory::MOT_DE_PASSE);

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.form-err', 'Plusieurs tentatives de connexion ont échoué');
    }

    private function seConnecter(string $email, string $motDePasse): void
    {
        $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submitForm('Se connecter', [
            'email' => $email,
            'mot_de_passe' => $motDePasse,
        ]);
    }
}
