<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Exception\PanierInvalideException;
use App\Kernel;
use App\Repository\CommandeRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Validation du panier (F4.4, §8 « confirmation du panier ») : tous les brouillons validables du client passent à
 * « validée », ou aucun (critère : tout ou rien).
 *
 * Dans une transaction, le compte du client verrouillé (comme ReservationRepas) : le panier est relu ; il doit être celui
 * que le client a vérifié (mêmes commandes) ; chaque commande doit pouvoir être validée (Panier::estValidable() : RG-3,
 * RG-9, RG-10, RG-19) et le workflow « valider » l'accepter (RG-7, RG-8, date limite). Un seul refus annule tout, et
 * chaque refus est expliqué. Une notification « commande_validee » est créée par commande (§9).
 *
 * Après l'enregistrement, un seul e-mail récapitulatif part pour toutes les commandes validées ensemble (critère) ; s'il
 * ne part pas, les commandes restent validées (décision de F4.4) et l'appelant le signale.
 */
final readonly class ValidationPanier
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CommandeRepository $commandes,
        private Panier $panier,
        private WorkflowInterface $commandeStateMachine,
        private Notificateur $notificateur,
        private Courrier $courrier,
        private UrlGeneratorInterface $routeur,
        private ClockInterface $horloge,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<int> $verifiees identifiants des commandes que le client a vérifiées (étape « Vérification »)
     *
     * @return array{commandes: non-empty-list<Commande>, courriel: bool} les commandes validées, et si le récapitulatif est parti
     *
     * @throws PanierInvalideException si une commande ne peut pas être validée : rien n'est validé
     */
    public function valider(Utilisateur $utilisateur, array $verifiees): array
    {
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            $this->entityManager->lock($utilisateur, LockMode::PESSIMISTIC_WRITE);
            $commandes = $this->aValider($utilisateur, $verifiees);

            $format = self::formatDate();
            foreach ($commandes as $commande) {
                $this->commandeStateMachine->apply($commande, 'valider');
                $this->notificateur->notifier(TypeNotification::CommandeValidee, [
                    '%utilisateur%' => $utilisateur->getNomComplet(),
                    '%date%' => (string) $format->format($commande->getRepas()->getDate() ?? throw new \LogicException('Repas sans date.')),
                    '%periode%' => (string) $commande->getRepas()->getPeriode()?->getLibelle(),
                ]);
            }

            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $erreur) {
            $connexion->rollBack();
            throw $erreur;
        }

        return ['commandes' => $commandes, 'courriel' => $this->envoyerRecapitulatif($utilisateur, $commandes)];
    }

    /**
     * Les brouillons validables relus sous verrou, qui doivent être ceux vérifiés par le client, chacun accepté par le
     * workflow.
     *
     * @param list<int> $verifiees
     *
     * @return non-empty-list<Commande>
     *
     * @throws PanierInvalideException
     */
    private function aValider(Utilisateur $utilisateur, array $verifiees): array
    {
        $brouillons = $this->commandes->trouverBrouillonsDe($utilisateur, $this->horloge->now());
        $commandes = [];
        $raisons = [];
        foreach ($brouillons as $brouillon) {
            $verifiee = \in_array($brouillon->getId(), $verifiees, true);
            if ($this->panier->estValidable($brouillon)) {
                if (!$verifiee) {
                    $raisons['change'] = new TranslatableMessage('panier.refus.change');
                }
                $commandes[] = $brouillon;
            } elseif ($verifiee) {
                $raisons[] = new TranslatableMessage('panier.refus.close', ['%repas%' => $this->libelle($brouillon)]);
            }
        }
        // Une commande vérifiée qui n'est plus un brouillon du panier (retirée, validée ailleurs) : le panier a changé.
        if ([] !== array_diff($verifiees, array_map(static fn (Commande $c): ?int => $c->getId(), $brouillons))) {
            $raisons['change'] = new TranslatableMessage('panier.refus.change');
        }
        if ([] === $commandes && [] === $raisons) {
            $raisons[] = new TranslatableMessage('panier.refus.vide');
        }

        foreach ($commandes as $commande) {
            $blocage = $this->commandeStateMachine->buildTransitionBlockerList($commande, 'valider');
            foreach ($blocage as $raison) {
                $raisons[] = new TranslatableMessage('panier.refus.commande', ['%repas%' => $this->libelle($commande), '%raison%' => $raison->getMessage()]);
            }
        }

        if ([] !== $raisons) {
            throw new PanierInvalideException(array_values($raisons));
        }

        return $commandes;
    }

    /** @param non-empty-list<Commande> $commandes */
    private function envoyerRecapitulatif(Utilisateur $utilisateur, array $commandes): bool
    {
        try {
            $this->courrier->envoyer(
                new Address($utilisateur->getEmail(), $utilisateur->getNomComplet()),
                'email.commandes_validees.sujet',
                'commandes_validees',
                [
                    'prenom' => $utilisateur->getPrenom(),
                    'commandes' => array_map(static fn (Commande $c): array => ['commande' => $c, 'plats' => Panier::platsDansLOrdre($c)], $commandes),
                    'lien' => $this->routeur->generate('accueil', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ],
            );
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error('Récapitulatif de commande non envoyé : {message}', ['message' => $erreur->getMessage(), 'utilisateur' => $utilisateur->getId()]);

            return false;
        }

        return true;
    }

    private function libelle(Commande $commande): string
    {
        $repas = $commande->getRepas();

        return self::formatDate()->format($repas->getDate() ?? new \DateTimeImmutable()).' · '.$repas->getPeriode()?->getLibelle();
    }

    private static function formatDate(): \IntlDateFormatter
    {
        return new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'EEEE d MMMM');
    }
}
