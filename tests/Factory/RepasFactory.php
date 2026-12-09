<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Service\CalculateurDateLimite;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des repas pour les tests : dans une semaine, non publiés (RG-2), pour un nouvel établissement,
 * date limite calculée (RG-1) sauf si elle est fournie.
 *
 * @extends PersistentObjectFactory<Repas>
 */
final class RepasFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Repas::class;
    }

    public function publie(): self
    {
        return $this->with(['publie' => true]);
    }

    public function pour(Etablissement ...$etablissements): self
    {
        return $this->with(['etablissements' => $etablissements]);
    }

    /** Propose ces plats, dans l'ordre ; le premier est le plat du jour. */
    public function avecPlats(Plat ...$plats): self
    {
        return $this->afterInstantiate(static function (Repas $repas) use ($plats): void {
            foreach ($plats as $plat) {
                $repas->proposerPlat($plat);
            }
            $repas->designerPlatDuJour($repas->getPlatsProposes()->first() ?: null);
        });
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'date' => new \DateTimeImmutable('+7 days'),
            'periode' => PeriodeFactory::new(),
            'etablissements' => [EtablissementFactory::new()],
            'publie' => false,
        ];
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(static function (Repas $repas): void {
            if (null === $repas->getDateLimite() && null !== $repas->getDate() && null !== $repas->getPeriode()) {
                $repas->setDateLimite(new CalculateurDateLimite()->calculer($repas->getDate(), $repas->getPeriode()));
            }
        });
    }
}
