<?php

declare(strict_types=1);

namespace App\Service;

use App\Kernel;
use App\Repository\CommandeRepository;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Purge des commandes (F6.2, RG-18) : les commandes, tous statuts, dont le repas date d'avant le premier jour conservé
 * (aujourd'hui, heure de Paris, moins la durée de conservation) sont supprimées, ainsi que les notifications créées
 * avant ce jour (décision de l'analyse de F6.2). Une durée de 0 ne supprime rien. Suppressions en masse, sans charger
 * les lignes (D-8), dans une transaction.
 */
final readonly class PurgeCommandes
{
    /** Durée qui désactive la purge (RG-18). */
    public const int JAMAIS = 0;

    /**
     * @param int $dureeConservation en jours (paramètre duree_conservation_commandes)
     */
    public function __construct(
        private CommandeRepository $commandes,
        private NotificationRepository $notifications,
        private EntityManagerInterface $entityManager,
        private ClockInterface $horloge,
        #[Autowire('%duree_conservation_commandes%')]
        private int $dureeConservation,
    ) {
        if ($dureeConservation < self::JAMAIS) {
            throw new \InvalidArgumentException(\sprintf('La durée de conservation des commandes doit être positive ou nulle (%d jours).', $dureeConservation));
        }
    }

    public function getDureeConservation(): int
    {
        return $this->dureeConservation;
    }

    /**
     * Premier jour conservé, à minuit heure de Paris : les commandes des repas d'avant ce jour sont purgées. Nul si la
     * purge est désactivée (durée 0).
     */
    public function premierJourConserve(): ?\DateTimeImmutable
    {
        if (self::JAMAIS === $this->dureeConservation) {
            return null;
        }

        return $this->horloge->now()
            ->setTimezone(new \DateTimeZone(Kernel::FUSEAU))
            ->setTime(0, 0)
            ->modify(\sprintf('-%d days', $this->dureeConservation));
    }

    /** Ce que la purge supprimerait, sans rien supprimer (option --simulation). */
    public function simuler(): BilanPurge
    {
        $jour = $this->premierJourConserve();
        if (null === $jour) {
            return new BilanPurge(null, 0, 0);
        }

        return new BilanPurge($jour, $this->commandes->compterDontLeRepasEstAvant($jour), $this->notifications->compterAvant($jour));
    }

    public function purger(): BilanPurge
    {
        $jour = $this->premierJourConserve();
        if (null === $jour) {
            return new BilanPurge(null, 0, 0);
        }

        return $this->entityManager->wrapInTransaction(fn (): BilanPurge => new BilanPurge(
            $jour,
            $this->commandes->supprimerDontLeRepasEstAvant($jour),
            $this->notifications->supprimerAvant($jour),
        ));
    }
}
