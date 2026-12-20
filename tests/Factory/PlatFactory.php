<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Plat;
use App\Enum\LabelPlat;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des plats pour les tests : actifs, dans une nouvelle catégorie, sans allergène ni label par défaut.
 *
 * @extends PersistentObjectFactory<Plat>
 */
final class PlatFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Plat::class;
    }

    /** Allergènes désignés par leur code (gluten, lait…). */
    public function avecAllergenes(string ...$codes): self
    {
        return $this->with(static fn (): array => ['allergenes' => AllergeneFactory::parCodes(...$codes)]);
    }

    public function avecLabels(LabelPlat ...$labels): self
    {
        return $this->with(['labels' => $labels]);
    }

    public function inactif(): self
    {
        return $this->with(['actif' => false]);
    }

    /** Plat par défaut de sa catégorie (F3.9). */
    public function parDefaut(): self
    {
        return $this->with(['parDefaut' => true]);
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            // Intitulé unique (F3.4 : unique dans sa catégorie).
            'libelle' => self::faker()->randomElement(['Velouté de potimarron', 'Blanquette de veau', 'Gratin dauphinois', 'Tarte aux pommes', 'Filet de colin, beurre blanc']).' '.self::faker()->unique()->numberBetween(1, 999999),
            'categorie' => CategoriePlatFactory::new(),
            'description' => self::faker()->sentence(),
            'calories' => self::faker()->numberBetween(80, 700),
            'proteines' => self::faker()->numberBetween(0, 40),
            'glucides' => self::faker()->numberBetween(0, 80),
            'lipides' => self::faker()->numberBetween(0, 40),
            'sel' => (string) self::faker()->randomFloat(2, 0, 3),
            'actif' => true,
        ];
    }
}
