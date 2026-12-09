<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Repository\NotificationRepository;
use App\Security\CheminInterne;
use App\Security\Voter\NotificationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Notifications internes de l'utilisateur connecté (F2.2) : liste, ouverture, tout marquer comme lu, suppression.
 * Ouvert à tout utilisateur connecté (security.yaml) ; chacun n'agit que sur les siennes (NotificationVoter).
 */
final class NotificationController extends AbstractController
{
    public const int PAR_PAGE = 20;
    public const string JETON_CSRF = 'notifications';

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/notifications', name: 'notifications', methods: ['GET'])]
    public function liste(#[CurrentUser] Utilisateur $utilisateur, #[MapQueryParameter] int $page = 1): Response
    {
        $total = $this->notifications->compter($utilisateur);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        return $this->render('notification/liste.html.twig', [
            'notifications' => $this->notifications->trouverDernieres($utilisateur, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            'nonLues' => $this->notifications->compterNonLues($utilisateur),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }

    /** Marque la notification comme lue et mène à son objet (ou à la liste si elle n'a pas de lien interne). */
    #[Route('/notifications/{id<\d+>}/ouvrir', name: 'notification_ouvrir', methods: ['POST'])]
    #[IsGranted(NotificationVoter::GERER, 'notification')]
    public function ouvrir(Notification $notification, Request $request): Response
    {
        $this->verifierJeton($request);
        $notification->marquerLue();
        $this->entityManager->flush();

        return $this->redirect($notification->getLienInterne() ?? $this->generateUrl('notifications'));
    }

    #[Route('/notifications/tout-lu', name: 'notifications_tout_lu', methods: ['POST'])]
    public function toutMarquerLu(#[CurrentUser] Utilisateur $utilisateur, Request $request): Response
    {
        $this->verifierJeton($request);
        $this->notifications->marquerToutesLues($utilisateur);
        $this->addFlash('ok', 'notification.toutes_lues');

        return $this->retour($request);
    }

    #[Route('/notifications/{id<\d+>}/supprimer', name: 'notification_supprimer', methods: ['POST'])]
    #[IsGranted(NotificationVoter::GERER, 'notification')]
    public function supprimer(Notification $notification, Request $request): Response
    {
        $this->verifierJeton($request);
        $this->entityManager->remove($notification);
        $this->entityManager->flush();
        $this->addFlash('ok', 'notification.supprimee');

        return $this->retour($request);
    }

    /** Un jeton absent ou faux donne une page 403. */
    private function verifierJeton(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    /** Retour à la page d'où vient l'action (cloche ou liste), si elle est sur ce site ; sinon à la liste. */
    private function retour(Request $request): RedirectResponse
    {
        $origine = parse_url($request->headers->get('referer', ''));
        $chemin = \is_array($origine) ? ($origine['path'] ?? null) : null;
        if (null !== $chemin && CheminInterne::estSur($chemin) && ($origine['host'] ?? null) === $request->getHost()) {
            return $this->redirect($chemin.(isset($origine['query']) ? '?'.$origine['query'] : ''));
        }

        return $this->redirectToRoute('notifications');
    }
}
