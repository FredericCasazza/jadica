<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Commande;
use App\Enum\StatutCommande;
use App\Enum\TypeNotification;
use App\Exception\CommandeNonAnnulableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Annulation d'une commande validée par son propriétaire (F4.6, §8) : transition « annuler » du workflow, qui refait le
 * contrôle de la date limite (RG-9, D-3) et date l'annulation, puis notification « commande_annulee » aux chefs et
 * administrateurs (§9), dans la même transaction.
 *
 * Les droits (RG-9, RG-10) sont vérifiés avant, par CommandeVoter::ANNULER. Seule une commande validée s'annule ici
 * (décision de F4.6) : un brouillon se retire du panier. Le compte du client est verrouillé le temps de la transaction,
 * comme pour la composition et la validation du panier.
 */
final readonly class AnnulationCommande
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $commandeStateMachine,
        private Notificateur $notificateur,
    ) {
    }

    /**
     * @throws CommandeNonAnnulableException                                       si la commande n'est pas (ou plus) validée
     * @throws \Symfony\Component\Workflow\Exception\NotEnabledTransitionException si la date limite est atteinte (RG-9)
     */
    public function annuler(Commande $commande): void
    {
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            $this->entityManager->lock($commande->getUtilisateur(), LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($commande);
            if (StatutCommande::Validee !== $commande->getStatut()) {
                throw new CommandeNonAnnulableException('Seule une commande validée s\'annule.');
            }

            $this->commandeStateMachine->apply($commande, 'annuler');
            $this->notificateur->notifierCommande(TypeNotification::CommandeAnnulee, $commande);

            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $erreur) {
            $connexion->rollBack();
            throw $erreur;
        }
    }
}
