<?php

declare(strict_types=1);

namespace App\Tests\Outillage;

use Twig\Loader\FilesystemLoader;

/**
 * Chargeur de gabarits Twig des tests (voir Kernel::process()) : Twig cherche chaque gabarit sur le disque (is_file,
 * realpath) à chaque requête, lentement à travers le partage de fichiers Windows. Les chemins trouvés sont gardés
 * pour toute l'exécution ; les gabarits introuvables sont cherchés à chaque fois, comme d'habitude.
 *
 * Mémoire statique : le client de test redémarre le noyau, donc recrée ce service, à chaque requête.
 */
final class ChargeurGabaritsMemorise extends FilesystemLoader
{
    /** @var array<string, string> */
    private static array $chemins = [];

    protected function findTemplate(string $name, bool $throw = true): ?string
    {
        if (isset(self::$chemins[$name])) {
            return self::$chemins[$name];
        }

        $chemin = parent::findTemplate($name, $throw);
        if (null !== $chemin) {
            self::$chemins[$name] = $chemin;
        }

        return $chemin;
    }
}
