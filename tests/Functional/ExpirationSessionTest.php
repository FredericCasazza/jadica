<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\EventSubscriber\ExpirationSessionSubscriber;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Expiration de la session (F6.1) : après 30 minutes sans requête, la requête suivante renvoie vers la connexion
 * (critère), sans message (décision de F6.1) ; chaque requête repousse l'échéance.
 */
final class ExpirationSessionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/mon-compte';

    private KernelBrowser $navigateur;
    private MockClock $horloge;
    private string $email;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $horloge = self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        self::assertInstanceOf(MockClock::class, $horloge);
        $this->horloge = $horloge;
        // Adresse propre au test : la limite de tentatives de connexion est comptée par adresse e-mail.
        $this->email = 'expiration-'.bin2hex(random_bytes(4)).'@exemple.fr';
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['email' => $this->email]), 'principal');
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();
    }

    public function testApresTrenteMinutesDInactiviteLaRequeteSuivanteRenvoieVersLaConnexion(): void
    {
        $this->horloge->sleep(ExpirationSessionSubscriber::DUREE_INACTIVITE * 60 + 1);

        $this->navigateur->request('GET', self::PAGE);

        self::assertResponseRedirects('http://localhost/connexion');
        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.toasts li', 'Sans message (décision de F6.1).');

        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion', message: 'L\'utilisateur est bien déconnecté.');
    }

    public function testApresLaReconnexionLUtilisateurRetrouveLaPageDemandee(): void
    {
        $this->horloge->sleep(ExpirationSessionSubscriber::DUREE_INACTIVITE * 60 + 1);
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion');
        $this->navigateur->followRedirect();

        $this->navigateur->submitForm('Se connecter', [
            'email' => $this->email,
            'mot_de_passe' => UtilisateurFactory::MOT_DE_PASSE,
        ]);

        self::assertResponseRedirects('http://localhost'.self::PAGE);
        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testATrenteMinutesToutJusteLaSessionResteOuverte(): void
    {
        $this->horloge->sleep(ExpirationSessionSubscriber::DUREE_INACTIVITE * 60);

        $this->navigateur->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
    }

    public function testChaqueRequeteRepousseLEcheance(): void
    {
        foreach (range(1, 3) as $rang) {
            $this->horloge->sleep(20 * 60);
            $this->navigateur->request('GET', self::PAGE);
            self::assertResponseIsSuccessful(\sprintf('%d minutes après la connexion, 20 après la requête précédente.', 20 * $rang));
        }
    }
}
