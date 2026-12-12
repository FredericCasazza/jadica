<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\PurgeCommandes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purge des commandes (F6.2, RG-18), lancée chaque nuit par une tâche planifiée OVH (docs/deploiement.md).
 */
#[AsCommand(name: 'jadica:commandes:purger', description: 'Supprime les commandes des repas plus anciens que la durée de conservation, et les notifications aussi anciennes')]
final readonly class PurgerCommandesCommand
{
    public function __construct(private PurgeCommandes $purge)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Affiche ce qui serait supprimé, sans rien supprimer')] bool $simulation = false,
    ): int {
        $bilan = $simulation ? $this->purge->simuler() : $this->purge->purger();

        if (null === $bilan->premierJourConserve) {
            $io->success('Conservation illimitée (durée 0) : rien n\'est supprimé.');

            return Command::SUCCESS;
        }

        $message = \sprintf(
            'Conservation de %d jours, avant le %s : %d commande(s) et %d notification(s) %s.',
            $this->purge->getDureeConservation(),
            $bilan->premierJourConserve->format('d/m/Y'),
            $bilan->commandes,
            $bilan->notifications,
            $simulation ? 'seraient supprimées' : 'supprimées',
        );

        if ($simulation) {
            $io->note($message.' Simulation : rien n\'a été supprimé.');
        } else {
            $io->success($message);
        }

        return Command::SUCCESS;
    }
}
