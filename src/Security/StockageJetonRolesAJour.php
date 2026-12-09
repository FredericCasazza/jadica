<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Garde à jour les rôles du jeton de sécurité d'une session ouverte (F2.6).
 *
 * Symfony fige les rôles dans le jeton à la connexion. Quand un utilisateur gagne un rôle (demande client acceptée),
 * Utilisateur::isEqualTo() laisse sa session ouverte ; le jeton relu de la session, que le pare-feu range ici avant
 * le contrôle d'accès, est alors recréé avec les rôles relus en base : l'utilisateur accède aux menus dès sa
 * requête suivante. Un rôle retiré ferme toujours la session (isEqualTo()), il n'arrive donc jamais ici.
 *
 * Remplace la classe du service security.untracked_token_storage (services.yaml) : le pare-feu « lazy » exige un
 * TokenStorage, une décoration ne conviendrait pas.
 */
final class StockageJetonRolesAJour extends TokenStorage
{
    public function setToken(?TokenInterface $token): void
    {
        parent::setToken(null === $token ? null : self::mettreAJour($token));
    }

    private static function mettreAJour(TokenInterface $jeton): TokenInterface
    {
        $utilisateur = $jeton->getUser();
        if (!$jeton instanceof UsernamePasswordToken || !$utilisateur instanceof Utilisateur) {
            return $jeton;
        }

        $rolesDuJeton = $jeton->getRoleNames();
        $rolesDuCompte = $utilisateur->getRoles();
        sort($rolesDuJeton);
        sort($rolesDuCompte);
        if ($rolesDuJeton === $rolesDuCompte) {
            return $jeton;
        }

        $aJour = new UsernamePasswordToken($utilisateur, $jeton->getFirewallName(), $utilisateur->getRoles());
        $aJour->setAttributes($jeton->getAttributes());

        return $aJour;
    }
}
