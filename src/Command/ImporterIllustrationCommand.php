<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Illustration\ImportIllustration;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Importe une illustration d'assiette fournie (« neutre » : l'assiette 2CA des plats sans photo) : fond blanc rendu
 * transparent, image ramenée à 480 pixels, enregistrée dans public/images/assiettes.
 */
#[AsCommand(name: 'jadica:illustration:importer', description: 'Importe une illustration d\'assiette (fond blanc rendu transparent, 480 px, WebP)')]
final readonly class ImporterIllustrationCommand
{
    public function __construct(private ImportIllustration $import)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Image source (WebP, PNG ou JPEG)')] string $fichier,
        #[Argument('Nom du fichier écrit, sans extension (« neutre » : assiette des plats sans photo)')] string $nom,
    ): int {
        try {
            $cible = $this->import->importer($fichier, $nom);
        } catch (\InvalidArgumentException $erreur) {
            $io->error($erreur->getMessage());

            return Command::INVALID;
        }
        $io->success(\sprintf('Illustration enregistrée : %s', $cible));

        return Command::SUCCESS;
    }
}
