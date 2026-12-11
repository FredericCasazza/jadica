<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Enum\OngletCommandes;
use App\Security\Voter\RepasVoter;
use App\Service\MesCommandes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Mes commandes » (F4.5, maquette #client-commandes) : liste par onglet (`?onglet=`, `?page=`) et détail d'une
 * commande, dans un dialogue (Turbo Frame « detail-commande ») ou seul sans JavaScript.
 *
 * Droits : client validé (RepasVoter::CONSULTER) ; le client ne voit que ses commandes (RG-10) : celle d'un autre, même
 * pour un chef ou un administrateur, est introuvable (décision de F4.5 ; ils la consultent dans l'espace gestion).
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class MesCommandesController extends AbstractController
{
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
}
