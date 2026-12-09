<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une commande (RG-9, RG-10).
 *
 * - COMMANDE_VOIR : le propriétaire, un chef ou un administrateur.
 * - COMMANDE_MODIFIER : le propriétaire, commande non annulée, avant la date limite, repas encore réservable
 *   par lui (REPAS_RESERVER, RG-3).
 * - COMMANDE_VALIDER : idem, commande en brouillon. La composition (RG-7, RG-8) reste vérifiée par le workflow,
 *   qui l'explique au client au lieu de refuser l'accès.
 * - COMMANDE_ANNULER : le propriétaire, commande non annulée, avant la date limite, même si le repas a été
 *   dépublié depuis.
 *
 * Le workflow « commande » refait les contrôles de date limite au moment de la transition.
 *
 * @extends Voter<string, Commande>
 */
final class CommandeVoter extends Voter
{
    public const string VOIR = 'COMMANDE_VOIR';
    public const string MODIFIER = 'COMMANDE_MODIFIER';
    public const string VALIDER = 'COMMANDE_VALIDER';
    public const string ANNULER = 'COMMANDE_ANNULER';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decideur,
        private readonly ClockInterface $horloge,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Commande
            && \in_array($attribute, [self::VOIR, self::MODIFIER, self::VALIDER, self::ANNULER], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof Utilisateur || !$utilisateur->isActif()) {
            return false;
        }

        $proprietaire = $this->estProprietaire($utilisateur, $subject);
        if (self::VOIR === $attribute) {
            return $proprietaire || $this->decideur->decide($token, [GestionVoter::ACCES]);
        }

        if (!$proprietaire
            || StatutCommande::Annulee === $subject->getStatut()
            || $subject->getRepas()->isDateLimiteAtteinte($this->horloge->now())
        ) {
            return false;
        }

        return match ($attribute) {
            self::ANNULER => true,
            self::VALIDER => StatutCommande::Brouillon === $subject->getStatut() && $this->peutReserver($token, $subject),
            default => $this->peutReserver($token, $subject),
        };
    }

    private function estProprietaire(Utilisateur $utilisateur, Commande $commande): bool
    {
        $proprietaire = $commande->getUtilisateur();

        return $proprietaire === $utilisateur || (null !== $utilisateur->getId() && $utilisateur->getId() === $proprietaire->getId());
    }

    private function peutReserver(TokenInterface $token, Commande $commande): bool
    {
        return $this->decideur->decide($token, [RepasVoter::RESERVER], $commande->getRepas());
    }
}
