<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Service\Import\ImportAncienneApplication;
use App\Tests\Factory\UtilisateurFactory;
use App\Tests\Outillage\AncienneBase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Critère de F6.5 : un ancien utilisateur se connecte avec son mot de passe actuel (haché en argon2i par l'ancienne
 * application, vérifié par le hacheur « auto »), puis son mot de passe est haché de nouveau avec l'algorithme actuel.
 */
final class ConnexionCompteImporteTest extends WebTestCase
{
    use AncienneBase;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::preparerAncienneBase();
        self::ancienneLigne('establishment', ['id' => 1, 'label' => 'Caserne Magnan', 'enable' => 1]);
        self::ancienneLigne('user', [
            'id' => 1,
            'establishment_id' => 1,
            'email' => 'Ancien.Client@exemple.fr',
            'lastname' => 'Martin',
            'firstname' => 'Camille',
            'roles' => '["ROLE_CLIENT","ROLE_USER"]',
            'password' => password_hash('ancien-mot-de-passe', \PASSWORD_ARGON2I),
        ]);
        self::getContainer()->get(ImportAncienneApplication::class)->importer();
    }

    public function testUnAncienUtilisateurSeConnecteAvecSonMotDePasseActuel(): void
    {
        $this->seConnecter('ancien.client@exemple.fr', 'ancien-mot-de-passe');

        self::assertResponseRedirects();
        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Camille');
        $utilisateur = UtilisateurFactory::find(['email' => 'ancien.client@exemple.fr']);
        self::assertInstanceOf(Utilisateur::class, $utilisateur);
        self::assertStringStartsNotWith('$argon2i$', (string) $utilisateur->getPassword(), 'Haché de nouveau avec l\'algorithme actuel.');
        self::assertNotNull($utilisateur->getDerniereConnexion());
    }

    public function testUnMauvaisMotDePasseEstRefuse(): void
    {
        $this->seConnecter('ancien.client@exemple.fr', 'autre-mot-de-passe');

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorExists('p.form-err[role="alert"]');
    }

    private function seConnecter(string $email, string $motDePasse): void
    {
        $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submitForm('Se connecter', ['email' => $email, 'mot_de_passe' => $motDePasse]);
    }
}
