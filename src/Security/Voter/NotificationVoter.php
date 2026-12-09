<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * NOTIFICATION_GERER : seul le destinataire ouvre, marque comme lue ou supprime une notification (F2.2).
 *
 * @extends Voter<string, Notification>
 */
final class NotificationVoter extends Voter
{
    public const string GERER = 'NOTIFICATION_GERER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::GERER === $attribute && $subject instanceof Notification;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof Utilisateur || !$utilisateur->isActif()) {
            return false;
        }

        $destinataire = $subject->getDestinataire();

        return $destinataire === $utilisateur || (null !== $utilisateur->getId() && $utilisateur->getId() === $destinataire->getId());
    }
}
