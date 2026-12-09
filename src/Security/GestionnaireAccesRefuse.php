<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Voter\RepasVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

/**
 * Un utilisateur connecté qui n'est pas encore client validé (REPAS_CONSULTER refusé) est envoyé sur
 * « Mon compte », qui lui montre où en est sa demande. Tout autre refus reste une page 403.
 */
final readonly class GestionnaireAccesRefuse implements AccessDeniedHandlerInterface
{
    public const string MESSAGE = 'compte.acces_menus_ferme';

    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        if (!\in_array(RepasVoter::CONSULTER, $accessDeniedException->getAttributes(), true)) {
            return null;
        }

        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('info', self::MESSAGE);
        }

        return new RedirectResponse($this->urls->generate('compte'));
    }
}
