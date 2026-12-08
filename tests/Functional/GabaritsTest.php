<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Gabarits client et gestion, page de connexion : charte de F0.4. */
final class GabaritsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    public function testLaPageDeConnexionPorteLaCharteEtLeNom2CA(): void
    {
        $this->navigateur->request('GET', '/connexion');

        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('2CA');
        self::assertSelectorTextContains('.login-cap .logo', '2CA');
        self::assertSelectorCount(7, '.login-art svg.plate');
        self::assertSelectorExists('label[for="email"]');
        self::assertSelectorExists('label[for="mot_de_passe"]');
    }

    public function testAucunePageNeChargeDeRessourceExterne(): void
    {
        $chef = UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_CHEF]]);

        $pages = ['/connexion' => null, '/' => $chef, '/gestion' => $chef];
        foreach ($pages as $url => $utilisateur) {
            if (null !== $utilisateur) {
                $this->navigateur->loginUser($utilisateur, 'principal');
            }
            $this->navigateur->request('GET', $url);
            $html = (string) $this->navigateur->getResponse()->getContent();

            self::assertResponseIsSuccessful($url);
            self::assertDoesNotMatchRegularExpression('#\b(src|href|action)="(https?:)?//#', $html, $url.' charge une ressource externe.');
            self::assertStringNotContainsString('fonts.googleapis', $html, $url);
        }
    }

    public function testLeGabaritClientAfficheLEnTeteEtLeMenuDuCompte(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin', 'roles' => [Utilisateur::ROLE_CLIENT]]), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertSelectorExists('a.skip[href="#page"]');
        self::assertSelectorTextContains('.c-nav a[aria-current="page"]', 'Accueil');
        self::assertSelectorTextContains('button.avatar', 'CM');
        self::assertSelectorExists('#menu-compte[popover] form[action="/deconnexion"] input[name="_csrf_token"]');
        self::assertSelectorNotExists('#menu-compte a[href="/gestion"]');
    }

    public function testUnChefVoitLeLienVersLEspaceGestion(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_CHEF]]), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertSelectorExists('#menu-compte a[href="/gestion"]');
    }

    public function testLeGabaritGestionAfficheLaBarreLaterale(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['prenom' => 'Sophie', 'nom' => 'Marchand', 'roles' => [Utilisateur::ROLE_ADMIN]]), 'principal');

        $this->navigateur->request('GET', '/gestion');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-grp a[aria-current="page"]', 'Tableau de bord');
        self::assertSelectorTextContains('.g-me', 'Sophie Marchand');
        self::assertSelectorTextContains('.g-me', 'Administrateur');
        self::assertSelectorExists('.g-foot a[href="/"]');
        self::assertSelectorExists('button.burger[aria-controls="barre-laterale"][aria-expanded="false"]');
    }

    public function testLEspaceGestionEstInterditAuxClients(): void
    {
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseRedirects('/connexion');

        $this->navigateur->loginUser(UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_CLIENT]]), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLaPageCharteNExisteQuEnDeveloppement(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');

        $this->navigateur->request('GET', '/_charte');

        self::assertResponseStatusCodeSame(404);
    }
}
