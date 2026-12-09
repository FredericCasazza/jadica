<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\Invitation;
use App\Entity\Utilisateur;
use App\Exception\AdresseDejaInscriteException;
use App\Form\Donnees\NouvelleInvitation;
use App\Form\InvitationType;
use App\Repository\InvitationRepository;
use App\Security\Voter\GestionVoter;
use App\Service\Invitations;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Invitations (F2.5), réservées aux administrateurs : formulaire d'invitation, liste des invitations en attente et
 * renvoi. La liste des utilisateurs (F2.8) y mènera par son bouton « Inviter ».
 */
#[IsGranted(GestionVoter::UTILISATEURS)]
final class InvitationController extends AbstractController
{
    private const string JETON_CSRF = 'invitations';

    public function __construct(
        private readonly Invitations $invitations,
        private readonly TranslatorInterface $traducteur,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/gestion/utilisateurs/inviter', name: 'gestion_invitation', methods: ['GET', 'POST'])]
    public function inviter(#[CurrentUser] Utilisateur $administrateur, Request $request, InvitationRepository $depot, ClockInterface $horloge): Response
    {
        $donnees = new NouvelleInvitation();
        $formulaire = $this->createForm(InvitationType::class, $donnees);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $invitation = $this->invitations->inviter($donnees, $administrateur);
                $this->addFlash('ok', $this->traducteur->trans('invitation.envoyee', ['%email%' => $invitation->getEmail()]));

                return $this->redirectToRoute('gestion_invitation');
            } catch (AdresseDejaInscriteException) {
                // Compte créé entre la validation et l'enregistrement.
                $formulaire->get('email')->addError(new FormError($this->traducteur->trans('utilisateur.email_deja_utilise', domain: 'validators')));
            } catch (TransportExceptionInterface $exception) {
                $this->signalerEchecEnvoi($exception);

                return $this->redirectToRoute('gestion_invitation');
            }
        }

        return $this->render('gestion/invitation/inviter.html.twig', [
            'formulaire' => $formulaire,
            'enAttente' => $depot->trouverEnAttente(),
            'maintenant' => $horloge->now(),
        ]);
    }

    #[Route('/gestion/utilisateurs/invitations/{id<\d+>}/renvoyer', name: 'gestion_invitation_renvoyer', methods: ['POST'])]
    public function renvoyer(Invitation $invitation, #[CurrentUser] Utilisateur $administrateur, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (null !== $invitation->getDateUtilisation()) {
            $this->addFlash('err', 'invitation.deja_utilisee');
        } else {
            try {
                $this->invitations->renvoyer($invitation, $administrateur);
                $this->addFlash('ok', $this->traducteur->trans('invitation.renvoyee', ['%email%' => $invitation->getEmail()]));
            } catch (AdresseDejaInscriteException) {
                $this->addFlash('err', 'invitation.adresse_inscrite');
            } catch (TransportExceptionInterface $exception) {
                $this->signalerEchecEnvoi($exception);
            }
        }

        return $this->redirectToRoute('gestion_invitation');
    }

    /** L'invitation est enregistrée, mais l'e-mail n'est pas parti : l'administrateur peut la renvoyer. */
    private function signalerEchecEnvoi(TransportExceptionInterface $exception): void
    {
        $this->logger->error('E-mail d\'invitation non envoyé : {message}', ['message' => $exception->getMessage()]);
        $this->addFlash('err', 'invitation.envoi_impossible');
    }
}
