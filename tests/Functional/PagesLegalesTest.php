<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Factory\UtilisateurFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mentions légales et données personnelles (F6.3) : pages publiques, sans cookie pour un visiteur ; liens dans le pied
 * de page client, la barre latérale gestion et la page de connexion.
 */
final class PagesLegalesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    /** @return iterable<string, array{string, string}> */
    public static function pages(): iterable
    {
        yield 'mentions légales' => ['/mentions-legales', 'Mentions légales'];
        yield 'données personnelles' => ['/donnees-personnelles', 'Données personnelles'];
    }

    #[DataProvider('pages')]
    public function testUnVisiteurOuvreLaPageSansSeConnecterNiRecevoirDeCookie(string $url, string $titre): void
    {
        $this->navigateur->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame($titre.' · 2CA');
        self::assertSelectorTextSame('h1', $titre);
        self::assertSelectorExists('.liens-legaux a[href="'.$url.'"][aria-current="page"]');
        self::assertSelectorTextSame('.legal-retour a[href="/connexion"]', 'Retour à la connexion');
        self::assertSame([], $this->navigateur->getResponse()->headers->getCookies(), 'Aucun cookie, pas même de session, pour un visiteur.');
    }

    #[DataProvider('pages')]
    public function testUnUtilisateurConnecteRevientALAccueil(string $url, string $titre): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');

        $this->navigateur->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', $titre);
        self::assertSelectorTextSame('.legal-retour a[href="/"]', 'Retour à l\'accueil');
    }

    public function testLesMentionsLegalesPresententLEditeurLeDirecteurEtLHebergeur(): void
    {
        $this->navigateur->request('GET', '/mentions-legales');

        $texte = $this->navigateur->getCrawler()->filter('main')->text();
        self::assertStringContainsString('2CA Restauration, société par actions simplifiée au capital de 10 000 €', $texte);
        self::assertStringContainsString('840 937 247', $texte);
        self::assertStringContainsString('37 avenue Maréchal Foch, 06000 Nice', $texte);
        self::assertStringContainsString('Christophe Casazza', $texte);
        self::assertStringContainsString('OVH SAS, 2 rue Kellermann, 59100 Roubaix', $texte);
        self::assertStringContainsString('Contact : contact@2ca-restauration.com.', $texte);
        self::assertSelectorTextSame('main a[href="mailto:contact@2ca-restauration.com"]', 'contact@2ca-restauration.com');
        self::assertSelectorExists('main a[href="/donnees-personnelles"]');
    }

    public function testLesDonneesPersonnellesIndiquentLesDureesLesCookiesEtLesDroits(): void
    {
        $this->navigateur->request('GET', '/donnees-personnelles');

        self::assertSelectorTextContains('main', 'Responsable du traitement');
        self::assertSelectorExists('main a[href="/mentions-legales"]');
        self::assertSelectorTextContains('main', 'celle de l\'e-mail qui annonce la suppression d\'un compte inactif', 'F6.4 : donnée collectée');
        $durees = $this->navigateur->getCrawler()->filter('section')->reduce(static fn ($section): bool => str_contains($section->filter('h2')->text(), 'Durées de conservation'));
        self::assertCount(1, $durees);
        self::assertStringContainsString('Vos commandes : 90 jours après la date du repas.', $durees->text(), 'RG-18, F6.2');
        self::assertStringContainsString('Les notifications : 90 jours.', $durees->text());
        self::assertStringContainsString('30 minutes sans activité', $durees->text(), 'F6.1');
        self::assertStringContainsString('Un compte sans connexion depuis 1 an est supprimé avec ses commandes. Un e-mail vous prévient 1 mois avant', $durees->text(), 'F6.4');
        self::assertStringContainsString('Les invitations (prénom, nom et e-mail de la personne invitée) : 90 jours après leur expiration', $durees->text(), 'F6.4');
        self::assertSelectorTextContains('main', 'cookies indispensables');
        self::assertSelectorTextContains('main', 'aucun consentement n\'est donc demandé');
        self::assertSelectorTextContains('main', 'réclamation à la CNIL');
        self::assertSelectorTextContains('main', 'en écrivant à contact@2ca-restauration.com ou par courrier au siège de 2CA Restauration');
        self::assertSelectorExists('main a[href="mailto:contact@2ca-restauration.com"]');
    }

    public function testLaConnexionMeneAuxPagesLegales(): void
    {
        $this->navigateur->request('GET', '/connexion');

        $this->verifierLiens('.login-form');
        $this->navigateur->clickLink('Données personnelles');
        self::assertSelectorTextSame('h1', 'Données personnelles');
    }

    public function testLePiedDePageDeLEspaceClientMeneAuxPagesLegales(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');

        $this->navigateur->request('GET', '/mon-compte');

        $this->verifierLiens('footer.c-foot');
    }

    public function testLaBarreLateraleDeLEspaceGestionMeneAuxPagesLegales(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');

        $this->navigateur->request('GET', '/gestion');

        $this->verifierLiens('aside');
    }

    private function verifierLiens(string $conteneur): void
    {
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame($conteneur.' .liens-legaux a[href="/mentions-legales"]', 'Mentions légales');
        self::assertSelectorTextSame($conteneur.' .liens-legaux a[href="/donnees-personnelles"]', 'Données personnelles');
        self::assertSelectorNotExists($conteneur.' .liens-legaux a[aria-current]');
    }
}
