<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Form\InscriptionType;
use App\Service\Inscripteur;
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
 * Inscription d'un visiteur (F2.3) : compte et demande client en attente, puis connexion et « Mon compte ».
 * Protégée par un pot de miel et une limite de 5 inscriptions par heure et par adresse IP.
 */
final class InscriptionController extends AbstractController
{
    #[Route('/inscription', name: 'inscription', methods: ['GET', 'POST'])]
    public function inscription(
        Request $request,
        Inscripteur $inscripteur,
        Security $securite,
        RateLimiterFactoryInterface $inscriptionLimiter,
        TranslatorInterface $traducteur,
        ClockInterface $horloge,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        $utilisateur = new Utilisateur();
        $formulaire = $this->createForm(InscriptionType::class, $utilisateur);
        $formulaire->handleRequest($request);

        if ($formulaire->isSubmitted()) {
            // Refus silencieux : un robot qui remplit le pot de miel n'apprend pas pourquoi rien n'est créé.
            if ('' !== trim((string) $formulaire->get(InscriptionType::POT_DE_MIEL)->getData())) {
                return $this->redirectToRoute('connexion');
            }

            if ($formulaire->isValid()) {
                // Seules les inscriptions abouties comptent dans la limite.
                $limite = $inscriptionLimiter->create($request->getClientIp())->consume();
                if (!$limite->isAccepted()) {
                    $minutes = max(1, (int) ceil(($limite->getRetryAfter()->getTimestamp() - $horloge->now()->getTimestamp()) / 60));
                    $formulaire->addError(new FormError($traducteur->trans('inscription.limite_atteinte', ['%count%' => $minutes])));
                } else {
                    /** @var Etablissement $etablissement */
                    $etablissement = $formulaire->get(InscriptionType::ETABLISSEMENT)->getData();
                    /** @var string $motDePasse */
                    $motDePasse = $formulaire->get(InscriptionType::MOT_DE_PASSE)->getData();
                    $inscripteur->inscrire($utilisateur, $etablissement, $motDePasse);

                    $securite->login($utilisateur, 'form_login', 'principal');
                    $this->addFlash('ok', 'inscription.reussie');

                    return $this->redirectToRoute('compte');
                }
            }
        }

        // Un formulaire soumis et invalide est rendu avec le code 422 (attendu par Turbo).
        return $this->render('inscription/inscription.html.twig', ['formulaire' => $formulaire]);
    }
}
