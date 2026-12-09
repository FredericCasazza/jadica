<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * RG-23 : un compte désactivé ne peut plus se connecter.
 *
 * Le contrôle a lieu après la vérification du mot de passe : sans le bon mot de passe, le message reste
 * « identifiants invalides » et ne révèle pas que le compte existe.
 */
final class VerificateurUtilisateur implements UserCheckerInterface
{
    public const string COMPTE_DESACTIVE = 'connexion.compte_desactive';

    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof Utilisateur && !$user->isActif()) {
            throw new CustomUserMessageAccountStatusException(self::COMPTE_DESACTIVE);
        }
    }
}
