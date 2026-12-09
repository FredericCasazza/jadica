<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\Voter\RepasVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page d'accueil provisoire : elle sera remplacée par le calendrier de réservation (lot L4).
 * Réservée aux clients validés ; les autres sont envoyés sur « Mon compte » (GestionnaireAccesRefuse).
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class AccueilController extends AbstractController
{
    #[Route('/', name: 'accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->render('accueil/accueil.html.twig');
    }
}
