<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\ChangementMotDePasseType;
use App\Form\DemandeReinitialisationType;
use App\Form\PotDeMielType;
use App\Security\DelaiAttente;
use App\Service\ReinitialisationMotDePasse;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Mot de passe oublié (F2.4) : demande d'un lien par e-mail, puis choix d'un nouveau mot de passe et connexion.
 * La réponse à une demande est la même que le compte existe ou non. Protégée par un pot de miel et une limite de
 * 3 demandes par heure et par adresse e-mail.
 */
final class MotDePasseOublieController extends AbstractController
{
    #[Route('/mot-de-passe-oublie', name: 'mot_de_passe_oublie', methods: ['GET', 'POST'])]
    public function demande(
        Request $request,
        ReinitialisationMotDePasse $reinitialisation,
        RateLimiterFactoryInterface $motDePasseOublieLimiter,
        TranslatorInterface $traducteur,
        ClockInterface $horloge,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        $formulaire = $this->createForm(DemandeReinitialisationType::class);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted()) {
            // Un robot reçoit la réponse habituelle, mais rien n'est envoyé.
            if (PotDeMielType::estRempli($formulaire)) {
                return $this->confirmerDemande();
            }

            if ($formulaire->isValid()) {
                $email = mb_strtolower(trim((string) $formulaire->get('email')->getData()));
                // La limite vaut pour toute adresse, inscrite ou non : elle ne révèle rien.
                $limite = $motDePasseOublieLimiter->create($email)->consume();
                if (!$limite->isAccepted()) {
                    $minutes = DelaiAttente::enMinutes($limite, $horloge->now());
                    $formulaire->addError(new FormError($traducteur->trans('mot_de_passe_oublie.limite_atteinte', ['%count%' => $minutes])));
                } else {
                    $reinitialisation->demander($email);

                    return $this->confirmerDemande();
                }
            }
        }

        return $this->render('mot_de_passe_oublie/demande.html.twig', ['formulaire' => $formulaire]);
    }

    #[Route('/mot-de-passe-oublie/{jeton}', name: 'mot_de_passe_oublie_nouveau', methods: ['GET', 'POST'])]
    public function nouveau(string $jeton, Request $request, ReinitialisationMotDePasse $reinitialisation, Security $securite): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        $utilisateur = $reinitialisation->trouverUtilisateur($jeton);
        if (null === $utilisateur) {
            $this->addFlash('err', 'mot_de_passe_oublie.lien_invalide');

            return $this->redirectToRoute('mot_de_passe_oublie');
        }

        $formulaire = $this->createForm(ChangementMotDePasseType::class);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            /** @var string $motDePasse */
            $motDePasse = $formulaire->get(ChangementMotDePasseType::MOT_DE_PASSE)->getData();
            $reinitialisation->changerMotDePasse($utilisateur, $motDePasse);

            $securite->login($utilisateur, 'form_login', 'principal');
            $this->addFlash('ok', 'mot_de_passe_oublie.modifie');

            return $this->redirectToRoute('accueil');
        }

        $reponse = $this->render('mot_de_passe_oublie/nouveau.html.twig', ['formulaire' => $formulaire, 'utilisateur' => $utilisateur]);
        // Le jeton est dans l'adresse de la page : il ne doit pas partir dans l'en-tête Referer d'un lien suivi.
        $reponse->headers->set('Referrer-Policy', 'no-referrer');

        return $reponse;
    }

    /** Même réponse que le compte existe ou non, qu'un e-mail soit parti ou non. */
    private function confirmerDemande(): Response
    {
        $this->addFlash('info', 'mot_de_passe_oublie.demande_envoyee');

        return $this->redirectToRoute('connexion');
    }
}
