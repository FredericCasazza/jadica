<?php

declare(strict_types=1);

namespace App;

use App\Tests\Outillage\ChargeurGabaritsMemorise;
use App\Tests\Outillage\DepotAssetsMemorise;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    /** Fuseau de toutes les dates de l'application (repas, dates limites, commandes), quel que soit le serveur. */
    public const string FUSEAU = 'Europe/Paris';

    public function boot(): void
    {
        date_default_timezone_set(self::FUSEAU);

        parent::boot();
    }

    /**
     * Accélère les tests : sans debug, Symfony ne vérifie jamais la fraîcheur de son cache (vidé à chaque exécution,
     * tests/bootstrap.php). Inutile donc de relever les milliers de fichiers dont dépend le conteneur, à travers le
     * partage de fichiers Windows : sa compilation va deux fois plus vite.
     */
    protected function build(ContainerBuilder $container): void
    {
        if ('test' === $this->environment && !$this->debug) {
            $container->setResourceTracking(false);
        }
    }

    /**
     * Accélère les tests : le client de test redémarre le noyau à chaque requête, et Twig comme l'AssetMapper
     * cherchaient alors de nouveau leurs fichiers sur le disque (plus de 80 % du temps d'une requête à travers le
     * partage de fichiers Windows). En test, ces recherches sont gardées pour toute l'exécution (tests/Outillage).
     */
    public function process(ContainerBuilder $container): void
    {
        if ('test' !== $this->environment) {
            return;
        }

        $container->getDefinition('twig.loader.native_filesystem')->setClass(ChargeurGabaritsMemorise::class);
        $container->getDefinition('asset_mapper.repository')->setClass(DepotAssetsMemorise::class);
    }
}
