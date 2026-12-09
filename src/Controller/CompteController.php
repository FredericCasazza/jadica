<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\DemandeClientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * « Mon compte », version minimale (F2.1) : identité, établissement et état de la demande client. Ouvert à tout
 * utilisateur connecté (security.yaml) ; F2.7 y ajoute les modifications et les préférences.
 */
final class CompteController extends AbstractController
{
    #[Route('/mon-compte', name: 'compte', methods: ['GET'])]
    public function compte(#[CurrentUser] Utilisateur $utilisateur, DemandeClientRepository $demandes): Response
    {
        return $this->render('compte/compte.html.twig', [
            'utilisateur' => $utilisateur,
            'demande' => $demandes->trouverDerniere($utilisateur),
        ]);
    }
}
