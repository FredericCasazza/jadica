<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ConnexionTest extends WebTestCase
{
    use ClockSensitiveTrait;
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
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris'))); // « Bonjour » avant 18 h (F4.1)
        UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr', 'prenom' => 'Camille']);

        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        self::assertResponseRedirects('/');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Bonjour Camille');
    }

    public function testUnClientRattacheAUnEtablissementResteConnecte(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris'))); // « Bonjour » avant 18 h (F4.1)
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

    /**
     * Les jetons sans état (authenticate, logout) sont double-soumis par csrf_protection_controller.js, chargé à la
     * demande : sans data-controller, le script manque sur une page sans formulaire Symfony, et après un premier envoi
     * double-soumis dans la session (inscription, invitation…), la connexion et la déconnexion sont refusées.
     *
     * @return iterable<string, array{string, string|null}>
     */
    public static function pagesAvecJetonSansEtat(): iterable
    {
        yield 'connexion' => ['/connexion', null];
        yield 'déconnexion, espace client' => ['/mon-compte', Utilisateur::ROLE_CLIENT];
        yield 'déconnexion, espace gestion' => ['/gestion', Utilisateur::ROLE_CHEF];
    }

    #[DataProvider('pagesAvecJetonSansEtat')]
    public function testLesJetonsSansEtatChargentLeScriptDeDoubleSoumission(string $page, ?string $role): void
    {
        if (null !== $role) {
            $this->navigateur->loginUser(UtilisateurFactory::createOne(['roles' => [$role]]), 'principal');
        }

        $crawler = $this->navigateur->request('GET', $page);

        self::assertResponseIsSuccessful();
        $champs = $crawler->filter('input[name="_csrf_token"]');
        self::assertGreaterThan(0, $champs->count());
        foreach ($champs as $champ) {
            self::assertInstanceOf(\DOMElement::class, $champ);
            self::assertSame('csrf-protection', $champ->getAttribute('data-controller'));
        }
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
