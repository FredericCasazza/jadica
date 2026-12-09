<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Periode;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des périodes pour les tests. Par défaut : un déjeuner à 12 h, réservable jusqu'à 48 h avant.
 *
 * @extends PersistentObjectFactory<Periode>
 */
final class PeriodeFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Periode::class;
    }

    public function dejeuner(): self
    {
        return $this->with(['libelle' => 'Déjeuner', 'heureDebut' => new \DateTimeImmutable('12:00'), 'position' => 1]);
    }

    public function diner(): self
    {
        return $this->with(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
    }

    public function inactive(): self
    {
        return $this->with(['actif' => false]);
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'libelle' => 'Déjeuner',
            'heureDebut' => new \DateTimeImmutable('12:00'),
            'delaiReservation' => 48,
            'position' => 1,
            'actif' => true,
        ];
    }
}
