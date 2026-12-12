<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\ExpirationSessionSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** Expiration de la session après 30 minutes d'inactivité (F6.1). */
final class ExpirationSessionSubscriberTest extends TestCase
{
    private const int MAINTENANT = 1_800_000_000;

    public function testIlSExecuteEntreLOuvertureDeLaSessionEtLePareFeu(): void
    {
        self::assertSame([KernelEvents::REQUEST => ['expirer', 16]], ExpirationSessionSubscriber::getSubscribedEvents());
    }

    public function testUnVisiteurSansSessionNEnOuvrePas(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($session);

        $this->expirer($requete);

        self::assertFalse($session->isStarted());
    }

    public function testUneSessionSansHeureDActiviteLaRecoit(): void
    {
        [$requete, $session] = $this->requeteAvecSession();

        $this->expirer($requete);

        self::assertSame('connecte', $session->get('jeton'));
        self::assertSame(self::MAINTENANT, $session->get(ExpirationSessionSubscriber::DERNIERE_ACTIVITE));
    }

    public function testAvantLaDureeLaSessionEstGardeeEtLHeureMiseAJour(): void
    {
        [$requete, $session] = $this->requeteAvecSession(self::MAINTENANT - 30 * 60);
        $id = $session->getId();

        $this->expirer($requete);

        self::assertSame('connecte', $session->get('jeton'));
        self::assertSame($id, $session->getId());
        self::assertSame(self::MAINTENANT, $session->get(ExpirationSessionSubscriber::DERNIERE_ACTIVITE));
    }

    public function testAuDelaDeLaDureeLaSessionEstVidee(): void
    {
        [$requete, $session] = $this->requeteAvecSession(self::MAINTENANT - 30 * 60 - 1);
        $id = $session->getId();

        $this->expirer($requete);

        self::assertNull($session->get('jeton'), 'Jeton de connexion effacé : l\'utilisateur redevient anonyme.');
        self::assertNotSame($id, $session->getId(), 'Nouvel identifiant de session.');
        self::assertSame(self::MAINTENANT, $session->get(ExpirationSessionSubscriber::DERNIERE_ACTIVITE));
    }

    public function testUneSousRequeteEstIgnoree(): void
    {
        [$requete, $session] = $this->requeteAvecSession(self::MAINTENANT - 3600);

        $this->expirer($requete, HttpKernelInterface::SUB_REQUEST);

        self::assertSame('connecte', $session->get('jeton'));
        self::assertSame(self::MAINTENANT - 3600, $session->get(ExpirationSessionSubscriber::DERNIERE_ACTIVITE));
    }

    /**
     * Requête dont le navigateur a envoyé le cookie d'une session existante, connectée.
     *
     * @return array{Request, Session}
     */
    private function requeteAvecSession(?int $derniereActivite = null): array
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $session->set('jeton', 'connecte');
        if (null !== $derniereActivite) {
            $session->set(ExpirationSessionSubscriber::DERNIERE_ACTIVITE, $derniereActivite);
        }
        $requete = new Request(cookies: [$session->getName() => $session->getId()]);
        $requete->setSession($session);

        return [$requete, $session];
    }

    private function expirer(Request $requete, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $horloge = new MockClock(new \DateTimeImmutable('@'.self::MAINTENANT));
        $evenement = new RequestEvent($this->createStub(HttpKernelInterface::class), $requete, $type);

        (new ExpirationSessionSubscriber($horloge))->expirer($evenement);
    }
}
