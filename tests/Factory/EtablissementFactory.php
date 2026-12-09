<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Etablissement;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des établissements pour les tests (« Caserne de … », libellé unique).
 *
 * @extends PersistentObjectFactory<Etablissement>
 */
final class EtablissementFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Etablissement::class;
    }

    public function inactif(): self
    {
        return $this->with(['actif' => false]);
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'libelle' => 'Caserne de '.self::faker()->unique()->city(),
            'actif' => true,
        ];
    }
}
