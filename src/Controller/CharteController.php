<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\FormeAssiette;
use App\Twig\Composants\Icone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue des composants de la charte, pour les vérifier à l'œil : environnement de développement uniquement. */
final class CharteController extends AbstractController
{
    #[Route('/_charte', name: 'charte', methods: ['GET'], env: 'dev')]
    public function charte(): Response
    {
        return $this->render('charte/charte.html.twig', [
            'formes' => FormeAssiette::cases(),
            'icones' => array_keys(Icone::CHEMINS),
        ]);
    }
}
