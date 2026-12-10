<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\CategoriePlat;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des catégories de plats pour les tests. Par défaut : au libellé unique, facultative, sans limite de choix.
 *
 * @extends PersistentObjectFactory<CategoriePlat>
 */
final class CategoriePlatFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return CategoriePlat::class;
    }

    public function obligatoire(): self
    {
        return $this->with(['obligatoire' => true]);
    }

    public function limiteeA(int $limiteChoix): self
    {
        return $this->with(['limiteChoix' => $limiteChoix]);
    }

    public function inactive(): self
    {
        return $this->with(['actif' => false]);
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            // Libellé unique (F3.3) : chaque plat d'une fabrique crée sa catégorie.
            'libelle' => 'Catégorie '.self::faker()->unique()->numberBetween(1, 999999),
            'position' => self::faker()->numberBetween(1, 10),
            'limiteChoix' => CategoriePlat::SANS_LIMITE,
            'obligatoire' => false,
            'actif' => true,
        ];
    }
}
