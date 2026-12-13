<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Import\ImportAncienneApplication;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Import des données de l'ancienne application (F6.5), lancé à la main en recette puis à la bascule (F6.6,
 * docs/deploiement.md). Remplace toutes les données de la nouvelle base : demande confirmation, sauf avec --force.
 */
#[AsCommand(name: 'jadica:donnees:importer', description: 'Remplace les données de la nouvelle base par celles de l\'ancienne application (ANCIENNE_DATABASE_URL)')]
final readonly class ImporterDonneesCommand
{
    public function __construct(private ImportAncienneApplication $import)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Importe sans demander de confirmation')] bool $force = false,
    ): int {
        $io->title('Import des données de l\'ancienne application');
        if (!$force && !$io->confirm('Toutes les données de la nouvelle base (comptes, menus, plats, commandes, demandes, invitations, notifications) vont être remplacées. Continuer ?', false)) {
            $io->warning('Import abandonné : rien n\'a été modifié.');

            return Command::FAILURE;
        }

        $rapport = $this->import->importer();

        $lignes = [];
        foreach ($rapport->getTables() as $table) {
            $raisons = [];
            foreach ($rapport->getRaisons($table) as $raison => $nombre) {
                $raisons[] = \sprintf('%s : %d', $raison, $nombre);
            }
            $lignes[] = [$table, $rapport->getLues($table), $rapport->getImportees($table), $rapport->getIgnorees($table), implode("\n", $raisons)];
        }
        $io->table(['Ancienne table', 'Lues', 'Importées', 'Ignorées', 'Raisons'], $lignes);
        $io->listing([\sprintf('%d plat(s) créé(s) à partir des plats proposés dans les repas importés.', $rapport->getPlatsCrees()), ...$rapport->getSignalements()]);
        $io->success('Import terminé.');

        return Command::SUCCESS;
    }
}
