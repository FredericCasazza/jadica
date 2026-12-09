<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Repas;
use App\Entity\Utilisateur;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès aux menus et réservation d'un repas.
 *
 * - REPAS_CONSULTER (sans sujet) : l'utilisateur est un client validé : actif, rôle client, rattaché à un
 *   établissement actif. Exigé par les pages de l'espace client ; à défaut, l'utilisateur est envoyé sur
 *   « Mon compte » (GestionnaireAccesRefuse).
 * - REPAS_RESERVER (sujet : Repas) : RG-3 ; le repas est publié, sa date limite n'est pas atteinte et il est
 *   proposé à l'établissement de ce client validé.
 *
 * @extends Voter<string, Repas|null>
 */
final class RepasVoter extends Voter
{
    public const string CONSULTER = 'REPAS_CONSULTER';
    public const string RESERVER = 'REPAS_RESERVER';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decideur,
        private readonly ClockInterface $horloge,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (self::CONSULTER === $attribute && null === $subject)
            || (self::RESERVER === $attribute && $subject instanceof Repas);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();
        if (!$utilisateur instanceof Utilisateur || !$this->estClientValide($utilisateur, $token)) {
            return false;
        }

        if (!$subject instanceof Repas) {
            return true;
        }

        return $subject->isPublie()
            && !$subject->isDateLimiteAtteinte($this->horloge->now())
            && $subject->getEtablissements()->contains($utilisateur->getEtablissement());
    }

    private function estClientValide(Utilisateur $utilisateur, TokenInterface $token): bool
    {
        return $utilisateur->isActif()
            && true === $utilisateur->getEtablissement()?->isActif()
            && $this->decideur->decide($token, [Utilisateur::ROLE_CLIENT]);
    }
}
