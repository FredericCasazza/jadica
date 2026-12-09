<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limite les erreurs sur le mot de passe actuel demandé dans « Mon compte » (F2.7 : changement d'e-mail, de mot de
 * passe, suppression du compte) : 5 par minute et par compte, comme la connexion. Une session laissée ouverte ne
 * permet donc pas d'essayer des mots de passe en série.
 */
final readonly class EssaisMotDePasse
{
    public function __construct(private RateLimiterFactoryInterface $motDePasseActuelLimiter)
    {
    }

    /** Plus aucun essai permis pour l'instant : le mot de passe saisi n'est pas pris en compte. */
    public function sontEpuises(Utilisateur $utilisateur): bool
    {
        return 0 === $this->limiteur($utilisateur)->consume(0)->getRemainingTokens();
    }

    public function compterEchec(Utilisateur $utilisateur): void
    {
        $this->limiteur($utilisateur)->consume();
    }

    /** Un mot de passe juste remet le compteur à zéro. */
    public function effacer(Utilisateur $utilisateur): void
    {
        $this->limiteur($utilisateur)->reset();
    }

    private function limiteur(Utilisateur $utilisateur): LimiterInterface
    {
        return $this->motDePasseActuelLimiter->create('compte-'.$utilisateur->getId());
    }
}
