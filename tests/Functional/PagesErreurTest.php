<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ErrorHandler\ErrorRenderer\ErrorRendererInterface;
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
        $this->verifierPageErreur('Page introuvable', '404');
        $this->verifierAucuneTraceTechnique((string) $this->navigateur->getResponse()->getContent());
    }

    public function testUnClientQuiOuvreLEspaceGestionVoitLaPage403(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_CLIENT]]), 'principal');

        $this->navigateur->request('GET', '/gestion');

        self::assertResponseStatusCodeSame(403);
        $this->verifierPageErreur('Accès refusé', '403');
        $this->verifierAucuneTraceTechnique((string) $this->navigateur->getResponse()->getContent());
    }

    public function testUneMethodeNonAutoriseeAfficheLaPageGenerique(): void
    {
        $this->navigateur->request('GET', '/deconnexion');

        self::assertResponseStatusCodeSame(405);
        $this->verifierPageErreur('La demande n\'a pas abouti', '405');
        $this->verifierAucuneTraceTechnique((string) $this->navigateur->getResponse()->getContent());
    }

    public function testUneExceptionAfficheLaPage500SansTraceTechnique(): void
    {
        // Le moteur de rendu des erreurs de Symfony, tel que l'appelle le contrôleur d'erreur sur une exception non rattrapée.
        /** @var ErrorRendererInterface $moteur */
        $moteur = self::getContainer()->get('error_renderer');
        $rendu = $moteur->render(new \RuntimeException('SQLSTATE[HY000] secret de connexion'));

        self::assertSame(500, $rendu->getStatusCode());
        $html = $rendu->getAsString();
        self::assertStringContainsString('<h1>Une erreur est survenue</h1>', $html);
        self::assertStringContainsString('href="/"', $html);
        self::assertStringNotContainsString('SQLSTATE', $html);
        $this->verifierAucuneTraceTechnique($html);
    }

    private function verifierPageErreur(string $titre, string $code): void
    {
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextSame('.erreur h1', $titre);
        self::assertSelectorTextContains('.erreur-code', $code);
        self::assertSelectorTextSame('.erreur a.btn[href="/"]', 'Revenir à l\'accueil');
    }

    private function verifierAucuneTraceTechnique(string $html): void
    {
        foreach (['Stack Trace', '/var/www/', '.php', 'Exception', 'Symfony\\', '#0 '] as $indice) {
            self::assertStringNotContainsString($indice, $html, \sprintf('La page d\'erreur contient « %s ».', $indice));
        }
    }
}
