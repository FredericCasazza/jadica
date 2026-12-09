<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Security\Voter\GestionVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Accueil provisoire de l'espace gestion (chefs et administrateurs : security.yaml et GestionVoter) :
 * il sera remplacé par le tableau de bord (F5.4).
 */
#[IsGranted(GestionVoter::ACCES)]
final class AccueilController extends AbstractController
{
    #[Route('/gestion', name: 'gestion_accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->render('gestion/accueil.html.twig');
    }
}
