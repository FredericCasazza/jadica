<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\PurgeComptesInactifs;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purge des comptes inactifs (F6.4), lancée chaque nuit par une tâche planifiée OVH (docs/deploiement.md). Échoue si un
 * e-mail n'a pas pu partir, pour que la tâche planifiée envoie son rapport.
 */
#[AsCommand(name: 'jadica:comptes:purger', description: 'Avertit, puis supprime avec leurs commandes, les comptes sans connexion depuis longtemps ; supprime les invitations expirées depuis longtemps')]
final readonly class PurgerComptesCommand
{
    public function __construct(private PurgeComptesInactifs $purge)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Affiche ce qui serait fait, sans rien modifier ni envoyer')] bool $simulation = false,
    ): int {
        $bilan = $simulation ? $this->purge->simuler() : $this->purge->purger();

        $message = \sprintf(
            'Comptes sans connexion depuis %d jours, avertis %d jours avant : %d compte(s) %s, %d compte(s) %s ; %d invitation(s) expirée(s) %s.',
            $this->purge->getDureeInactivite(),
            $this->purge->getPreavis(),
            $bilan->avertis,
            $simulation ? 'seraient avertis' : 'avertis',
            $bilan->supprimes,
            $simulation ? 'seraient supprimés' : 'supprimés',
            $bilan->invitations,
            $simulation ? 'seraient supprimées' : 'supprimées',
        );
        if ($bilan->epargnes > 0) {
            $message .= \sprintf(' %d compte(s) conservé(s) : dernier administrateur actif.', $bilan->epargnes);
        }

        if ($simulation) {
            $io->note($message.' Simulation : rien n\'a été modifié ni envoyé.');

            return Command::SUCCESS;
        }

        if ($bilan->echecsEnvoi > 0) {
            $io->error($message.\sprintf(' %d e-mail(s) non envoyé(s) (voir le journal) : les avertissements seront retentés demain.', $bilan->echecsEnvoi));

            return Command::FAILURE;
        }

        $io->success($message);

        return Command::SUCCESS;
    }
}
