<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Security\Voter\RepasVoter;
use App\Service\AccueilClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Accueil du client (F4.1, maquette #client-accueil) : prochain repas, prochaine clôture, semaine en cours, dernières
 * notifications. Réservé aux clients validés ; les autres sont envoyés sur « Mon compte » (GestionnaireAccesRefuse).
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class AccueilController extends AbstractController
{
    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(#[CurrentUser] Utilisateur $utilisateur, AccueilClient $accueil): Response
    {
        return $this->render('accueil/accueil.html.twig', $accueil->construire($utilisateur));
    }
}
