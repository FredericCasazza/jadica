<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Commande;
use App\Service\VerificateurComposition;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Event\TransitionEvent;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gardes et effets du workflow « commande » (§8).
 *
 * - Toutes les transitions : la date limite du repas ne doit pas être atteinte (RG-9).
 * - « valider » : la commande n'est pas vide, ses catégories obligatoires ont un plat et leurs limites sont
 *   respectées (RG-7, RG-8).
 * - Chaque transition date la commande ; « reprendre » la vide de ses plats.
 */
final readonly class WorkflowCommandeSubscriber implements EventSubscriberInterface
{
    public const string CODE_DATE_LIMITE_ATTEINTE = 'date_limite_atteinte';
    public const string CODE_COMPOSITION_INCOMPLETE = 'composition_incomplete';

    public function __construct(
        private ClockInterface $horloge,
        private VerificateurComposition $verificateur,
        private TranslatorInterface $traducteur,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.commande.guard' => 'verifierDateLimite',
            'workflow.commande.guard.valider' => 'verifierComposition',
            'workflow.commande.transition.valider' => 'dater',
            'workflow.commande.transition.modifier' => 'dater',
            'workflow.commande.transition.annuler' => 'dater',
            'workflow.commande.transition.reprendre' => 'dater',
        ];
    }

    /** RG-9 */
    public function verifierDateLimite(GuardEvent $evenement): void
    {
        if ($this->commande($evenement)->getRepas()->isDateLimiteAtteinte($this->horloge->now())) {
            $evenement->addTransitionBlocker(new TransitionBlocker(
                $this->traducteur->trans('commande.garde.date_limite_atteinte'),
                self::CODE_DATE_LIMITE_ATTEINTE,
            ));
        }
    }

    /** RG-7, RG-8 */
    public function verifierComposition(GuardEvent $evenement): void
    {
        foreach ($this->verificateur->verifier($this->commande($evenement)) as $manquement) {
            $evenement->addTransitionBlocker(new TransitionBlocker($manquement->trans($this->traducteur), self::CODE_COMPOSITION_INCOMPLETE));
        }
    }

    public function dater(TransitionEvent $evenement): void
    {
        $commande = $this->commande($evenement);
        $maintenant = $this->horloge->now();

        match ($evenement->getTransition()?->getName()) {
            'valider' => $commande->enregistrerValidation($maintenant),
            'annuler' => $commande->enregistrerAnnulation($maintenant),
            'reprendre' => $commande->enregistrerReprise($maintenant),
            default => $commande->enregistrerModification($maintenant),
        };
    }

    private function commande(GuardEvent|TransitionEvent $evenement): Commande
    {
        $commande = $evenement->getSubject();
        \assert($commande instanceof Commande);

        return $commande;
    }
}
