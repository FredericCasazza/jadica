<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Pages d'erreur en français, au style de la charte, sans trace technique (F0.5). */
final class PagesErreurTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        // Sans le mode débogage, comme en production : Symfony affiche les pages d'erreur de l'application.
        $this->navigateur = self::createClient(['debug' => false]);
    }

    public function testUnePageInexistanteAfficheLaPage404(): void
    {
        $this->navigateur->request('GET', '/page-qui-n-existe-pas');

        self::assertResponseStatusCodeSame(404);
        self::assertPageTitleContains('Page introuvable');
        self::assertSelectorTextContains('h3', 'Page introuvable');
        self::assertSelectorExists('.erreur a.btn[href="/"]');
        $this->verifierAucuneTraceTechnique((string) $this->navigateur->getResponse()->getContent());
    }

    public function testUnClientQuiOuvreLEspaceGestionVoitLaPage403(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_CLIENT]]), 'principal');

        $this->navigateur->request('GET', '/gestion');

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h3', 'Accès refusé');
        self::assertSelectorExists('.erreur a.btn[href="/"]');
        $this->verifierAucuneTraceTechnique((string) $this->navigateur->getResponse()->getContent());
    }

    public function testUneMethodeNonAutoriseeAfficheLaPageGenerique(): void
    {
        $this->navigateur->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
        self::assertSelectorTextContains('h3', 'La demande n\'a pas abouti');
        self::assertSelectorTextContains('.erreur-code', '405');
        self::assertSelectorExists('.erreur a.btn[href="/"]');
    }

    public function testLaPage500SAfficheSansUtilisateurNiTraceTechnique(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        $exception = new \RuntimeException('SQLSTATE[HY000] secret de connexion');

        $html = $twig->render('@Twig/Exception/error500.html.twig', [
            'status_code' => 500,
            'status_text' => 'Internal Server Error',
            'exception' => $exception,
        ]);

        self::assertStringContainsString('Une erreur est survenue', $html);
        self::assertStringContainsString('href="/"', $html);
        self::assertStringNotContainsString('SQLSTATE', $html);
        $this->verifierAucuneTraceTechnique($html);
    }

    private function verifierAucuneTraceTechnique(string $html): void
    {
        foreach (['Stack Trace', '/var/www/', '.php', 'Exception', 'Symfony\\', '#0 '] as $indice) {
            self::assertStringNotContainsString($indice, $html, \sprintf('La page d\'erreur contient « %s ».', $indice));
        }
    }
}
