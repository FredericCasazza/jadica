<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur l'espace gestion (§5) : chefs et administrateurs y accèdent ; seuls les administrateurs gèrent
 * le catalogue, les utilisateurs et les paramètres. Sans sujet.
 *
 * @extends Voter<string, mixed>
 */
final class GestionVoter extends Voter
{
    public const string ACCES = 'GESTION_ACCES';
    public const string CATALOGUE = 'GESTION_CATALOGUE';
    public const string UTILISATEURS = 'GESTION_UTILISATEURS';
    public const string PARAMETRES = 'GESTION_PARAMETRES';

    public function __construct(private readonly AccessDecisionManagerInterface $decideur)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::ACCES, self::CATALOGUE, self::UTILISATEURS, self::PARAMETRES], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof Utilisateur || !$utilisateur->isActif()) {
            return false;
        }

        $role = self::ACCES === $attribute ? Utilisateur::ROLE_CHEF : Utilisateur::ROLE_ADMIN;

        return $this->decideur->decide($token, [$role]);
    }
}
