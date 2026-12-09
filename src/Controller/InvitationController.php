<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\AdresseDejaInscriteException;
use App\Form\AcceptationInvitationType;
use App\Service\Invitations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Activation d'un compte depuis le lien d'invitation (F2.5) : la personne invitée choisit son mot de passe, son
 * compte est créé avec le rôle et l'établissement prévus, puis elle est connectée.
 */
final class InvitationController extends AbstractController
{
    #[Route('/invitation/{jeton}', name: 'invitation', methods: ['GET', 'POST'])]
    public function accepter(string $jeton, Request $request, Invitations $invitations, Security $securite): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        $invitation = $invitations->trouverUtilisable($jeton);
        if (null === $invitation) {
            $this->addFlash('err', 'invitation.lien_invalide');

            return $this->redirectToRoute('connexion');
        }

        if ($invitations->isAdresseInscrite($invitation)) {
            return $this->refuserAdresseInscrite();
        }

        $formulaire = $this->createForm(AcceptationInvitationType::class);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            /** @var string $motDePasse */
            $motDePasse = $formulaire->get(AcceptationInvitationType::MOT_DE_PASSE)->getData();
            try {
                $utilisateur = $invitations->accepter($invitation, $motDePasse);
            } catch (AdresseDejaInscriteException) {
                return $this->refuserAdresseInscrite();
            }

            $securite->login($utilisateur, 'form_login', 'principal');
            $this->addFlash('ok', 'invitation.compte_cree');

            return $this->redirectToRoute('accueil');
        }

        $reponse = $this->render('invitation/acceptation.html.twig', ['formulaire' => $formulaire, 'invitation' => $invitation]);
        // Le jeton est dans l'adresse de la page : il ne doit pas partir dans l'en-tête Referer d'un lien suivi.
        $reponse->headers->set('Referrer-Policy', 'no-referrer');

        return $reponse;
    }

    private function refuserAdresseInscrite(): Response
    {
        $this->addFlash('err', 'invitation.adresse_deja_inscrite');

        return $this->redirectToRoute('connexion');
    }
}
