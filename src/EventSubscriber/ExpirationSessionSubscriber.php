<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Expiration de la session après DUREE_INACTIVITE minutes sans requête (F6.1). La session garde l'heure de la dernière
 * requête ; au-delà de la durée, elle est vidée avant que le pare-feu ne lise le jeton de connexion : l'utilisateur
 * redevient anonyme et le contrôle d'accès l'envoie sur la connexion, sans message (décision de F6.1), puis le ramène
 * sur la page demandée.
 *
 * La durée de vie des fichiers de session (framework.yaml, gc_maxlifetime) ne suffit pas : PHP ne supprime les
 * sessions périmées que de temps en temps et relit sans contrôle celles qui restent.
 */
final readonly class ExpirationSessionSubscriber implements EventSubscriberInterface
{
    public const int DUREE_INACTIVITE = 30;

    public const string DERNIERE_ACTIVITE = 'derniere_activite';

    public function __construct(private ClockInterface $horloge)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Après l'ouverture de la session (SessionListener, 128), avant le pare-feu (8).
        return [KernelEvents::REQUEST => ['expirer', 16]];
    }

    public function expirer(RequestEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        // Sans session existante (visiteur sans cookie), rien à expirer : ne pas en ouvrir une.
        if (!$evenement->isMainRequest() || !$requete->hasPreviousSession()) {
            return;
        }

        $session = $requete->getSession();
        $maintenant = $this->horloge->now()->getTimestamp();
        $derniere = $session->get(self::DERNIERE_ACTIVITE);
        if (\is_int($derniere) && $maintenant - $derniere > self::DUREE_INACTIVITE * 60) {
            $session->invalidate();
        }
        $session->set(self::DERNIERE_ACTIVITE, $maintenant);
    }
}
