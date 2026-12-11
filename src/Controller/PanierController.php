<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Exception\CompositionInvalideException;
use App\Exception\PanierInvalideException;
use App\Repository\CommandeRepository;
use App\Security\Voter\CommandeVoter;
use App\Security\Voter\RepasVoter;
use App\Service\Panier;
use App\Service\ReservationRepas;
use App\Service\ValidationPanier;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Panier et validation (F4.4, maquette #client-panier, sans prix, plateaux ni retrait) : étapes « Vos repas »
 * (/panier), « Vérification » (/panier?etape=verification) et « Confirmation » (/panier/confirmation).
 *
 * Droits : client validé (RepasVoter::CONSULTER) ; retirer un repas exige CommandeVoter::MODIFIER (RG-9, RG-10) ; la
 * validation vérifie chaque commande (ValidationPanier). Les commandes validées, et si le récapitulatif est parti, sont
 * gardées en session pour l'écran de confirmation.
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class PanierController extends AbstractController
{
    public const string JETON_CSRF = 'panier';
    private const string SESSION_VALIDEES = 'panier_validees';

    public function __construct(
        private readonly Panier $panier,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    /** Étape « Vos repas », ou « Vérification » si le panier est complet (sinon retour à la première étape). */
    #[Route('/panier', name: 'client_panier', methods: ['GET'])]
    public function afficher(#[CurrentUser] Utilisateur $utilisateur, #[MapQueryParameter] ?string $etape = null): Response
    {
        $panier = $this->panier->construire($utilisateur);
        $verification = 'verification' === $etape;
        if ($verification && !$panier['complet']) {
            return $this->redirectToRoute('client_panier');
        }

        return $this->render('panier/panier.html.twig', $panier + ['etape' => $verification ? 2 : 1]);
    }

    /** « Retirer » : supprime le brouillon (décision 4 de F4.3), avant la date limite (RG-9). */
    #[Route('/panier/{id<\d+>}/retirer', name: 'client_panier_retirer', methods: ['POST'])]
    public function retirer(#[CurrentUser] Utilisateur $utilisateur, #[MapEntity(id: 'id')] Commande $commande, Request $request, ReservationRepas $reservation): Response
    {
        $this->verifierJeton($request);
        $this->denyAccessUnlessGranted(CommandeVoter::MODIFIER, $commande);
        if (StatutCommande::Brouillon !== $commande->getStatut()) {
            throw $this->createNotFoundException('Commande absente du panier.');
        }

        try {
            $reservation->retirerDuPanier($utilisateur, $commande->getRepas());
            $this->addFlash('ok', $this->traducteur->trans('panier.retire'));
        } catch (CompositionInvalideException $refus) {
            $this->signaler($refus->manquements);
        }

        return $this->redirectToRoute('client_panier');
    }

    /** « Valider la commande » : tous les brouillons vérifiés, ou aucun. */
    #[Route('/panier/valider', name: 'client_panier_valider', methods: ['POST'])]
    public function valider(#[CurrentUser] Utilisateur $utilisateur, Request $request, ValidationPanier $validation): Response
    {
        $this->verifierJeton($request);
        $verifiees = array_values(array_map(intval(...), array_filter($request->getPayload()->all('commandes'), is_numeric(...))));

        try {
            $resultat = $validation->valider($utilisateur, $verifiees);
        } catch (PanierInvalideException $refus) {
            $this->signaler($refus->raisons);

            return $this->redirectToRoute('client_panier');
        }

        if (!$resultat['courriel']) {
            $this->addFlash('err', $this->traducteur->trans('panier.courriel_non_envoye'));
        }
        $request->getSession()->set(self::SESSION_VALIDEES, [
            'commandes' => array_map(static fn (Commande $c): ?int => $c->getId(), $resultat['commandes']),
            'courriel' => $resultat['courriel'],
        ]);

        return $this->redirectToRoute('client_panier_confirmation');
    }

    /** Écran de confirmation des dernières commandes validées ; sans elles, retour au panier. */
    #[Route('/panier/confirmation', name: 'client_panier_confirmation', methods: ['GET'])]
    public function confirmation(#[CurrentUser] Utilisateur $utilisateur, Request $request, CommandeRepository $commandes): Response
    {
        /** @var array{commandes?: list<int>, courriel?: bool} $derniere */
        $derniere = $request->getSession()->get(self::SESSION_VALIDEES, []);
        $validees = $commandes->trouverValideesDe($utilisateur, $derniere['commandes'] ?? []);
        if ([] === $validees) {
            return $this->redirectToRoute('client_panier');
        }

        return $this->render('panier/confirmation.html.twig', [
            'etape' => 3,
            'courriel' => $derniere['courriel'] ?? true,
            'commandes' => array_map(static fn (Commande $c): array => ['commande' => $c, 'plats' => Panier::platsDansLOrdre($c)], $validees),
        ]);
    }

    private function verifierJeton(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    /** @param list<TranslatableMessage> $messages */
    private function signaler(array $messages): void
    {
        foreach ($messages as $message) {
            $this->addFlash('err', $message->trans($this->traducteur));
        }
    }
}
