<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Enum\OngletCommandes;
use App\Enum\StatutCommande;
use App\Kernel;
use App\Repository\CommandeRepository;
use App\Security\Voter\CommandeVoter;
use App\Security\Voter\RepasVoter;
use App\Service\AnnulationCommande;
use App\Service\MesCommandes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Mes commandes » (F4.5, maquette #client-commandes) : liste par onglet (`?onglet=`, `?page=`) et détail d'une
 * commande, dans un dialogue (Turbo Frame « detail-commande ») ou seul sans JavaScript ; annulation d'une commande
 * validée (F4.6).
 *
 * Droits : client validé (RepasVoter::CONSULTER) ; le client ne voit que ses commandes (RG-10) : celle d'un autre, même
 * pour un chef ou un administrateur, est introuvable (décision de F4.5 ; ils la consultent dans l'espace gestion).
 * Annuler : CommandeVoter::ANNULER (RG-9, D-3 : 403 après la date limite ou sur une commande déjà annulée).
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class MesCommandesController extends AbstractController
{
    public const string JETON_CSRF = 'mes_commandes';

    public function __construct(private readonly MesCommandes $mesCommandes)
    {
    }

    #[Route('/mes-commandes', name: 'client_commandes', methods: ['GET'])]
    public function liste(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapQueryParameter] ?string $onglet = null,
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $choisi = OngletCommandes::tryFrom((string) $onglet) ?? OngletCommandes::AVenir;

        return $this->render('commandes/liste.html.twig', $this->mesCommandes->construire($utilisateur, $choisi, $page));
    }

    #[Route('/mes-commandes/{id<\d+>}', name: 'client_commande', methods: ['GET'])]
    public function detail(#[CurrentUser] Utilisateur $utilisateur, int $id): Response
    {
        $detail = $this->mesCommandes->detail($utilisateur, $id) ?? throw $this->createNotFoundException('Commande introuvable.');

        return $this->render('commandes/detail.html.twig', $detail);
    }

    /**
     * « Annuler ce repas » (F4.6), après confirmation : la commande passe en annulée, chefs et administrateurs sont
     * notifiés. Seule une commande validée s'annule ici (décision de F4.6) : un brouillon se retire du panier.
     */
    #[Route('/mes-commandes/{id<\d+>}/annuler', name: 'client_commande_annuler', methods: ['POST'])]
    public function annuler(
        #[CurrentUser] Utilisateur $utilisateur,
        int $id,
        Request $request,
        CommandeRepository $commandes,
        AnnulationCommande $annulation,
        TranslatorInterface $traducteur,
    ): Response {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $commande = $commandes->trouverUneDe($utilisateur, $id) ?? throw $this->createNotFoundException('Commande introuvable.');
        $this->denyAccessUnlessGranted(CommandeVoter::ANNULER, $commande);
        if (StatutCommande::Validee !== $commande->getStatut()) {
            throw $this->createNotFoundException('Seule une commande validée s\'annule.');
        }

        try {
            $annulation->annuler($commande);
        } catch (NotEnabledTransitionException $refus) {
            throw $this->createAccessDeniedException('Date limite atteinte.', $refus);
        } catch (\LogicException) {
            // Déjà annulée entre-temps (double envoi) : rien à faire.
            return $this->redirectToRoute('client_commandes', ['onglet' => OngletCommandes::Annulees->value]);
        }

        $format = new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'EEEE d MMMM');
        $this->addFlash('ok', $traducteur->trans('mes_commandes.annulee', [
            '%repas%' => $format->format($commande->getRepas()->getDate() ?? new \DateTimeImmutable()).' · '.$commande->getRepas()->getPeriode()?->getLibelle(),
        ]));

        return $this->redirectToRoute('client_commandes');
    }
}
