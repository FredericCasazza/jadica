<?php

declare(strict_types=1);

namespace App\Tests\Outillage;

use Symfony\Component\AssetMapper\AssetMapperRepository;

/**
 * Dépôt d'assets des tests (voir Kernel::process()) : chaque page appelle importmap(), qui cherche chaque fichier JS
 * et CSS dans assets/, soit des dizaines d'accès disque par requête, très lents à travers le partage de fichiers
 * Windows. Les réponses sont gardées pour toute l'exécution, les assets ne changeant pas pendant les tests.
 *
 * Mémoire statique : le client de test redémarre le noyau, donc recrée ce service, à chaque requête.
 *
 * La classe mère n'est « final » qu'en commentaire (@final), et les services de l'AssetMapper attendent ce type
 * précis : l'étendre est le seul moyen de la remplacer. Réservé aux tests, à revoir si Symfony la rend vraiment finale.
 *
 * @phpstan-ignore class.extendsFinalByPhpDoc
 */
final class DepotAssetsMemorise extends AssetMapperRepository
{
    /** @var array<string, ?string> */
    private static array $chemins = [];

    /** @var array<string, ?string> */
    private static array $cheminsLogiques = [];

    public function find(string $logicalPath): ?string
    {
        if (!\array_key_exists($logicalPath, self::$chemins)) {
            self::$chemins[$logicalPath] = parent::find($logicalPath);
        }

        return self::$chemins[$logicalPath];
    }

    public function findLogicalPath(string $filesystemPath): ?string
    {
        if (!\array_key_exists($filesystemPath, self::$cheminsLogiques)) {
            self::$cheminsLogiques[$filesystemPath] = parent::findLogicalPath($filesystemPath);
        }

        return self::$cheminsLogiques[$filesystemPath];
    }
}
