<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Accueil provisoire de l'espace gestion (réservé aux chefs et administrateurs par security.yaml) :
 * il sera remplacé par le tableau de bord (F5.4).
 */
final class AccueilController extends AbstractController
{
    #[Route('/gestion', name: 'gestion_accueil', methods: ['GET'])]
    public function accueil(): Response
    {
        return $this->render('gestion/accueil.html.twig');
    }
}
