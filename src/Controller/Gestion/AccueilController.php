<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Security\Voter\GestionVoter;
use App\Service\TableauDeBord;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord de l'espace gestion (F5.4), pour les chefs et les administrateurs (security.yaml et GestionVoter).
 * Maquette : #gestion-accueil, sans contrats ni validation par la cuisine (hors périmètre).
 */
#[IsGranted(GestionVoter::ACCES)]
final class AccueilController extends AbstractController
{
    public function __construct(private readonly TableauDeBord $tableauDeBord)
    {
    }

    #[Route('/gestion', name: 'gestion_accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->render('gestion/accueil.html.twig', $this->tableauDeBord->construire());
    }
}
