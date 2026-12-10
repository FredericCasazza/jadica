<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Periode;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des périodes pour les tests. Par défaut : un service à 12 h, au libellé unique, réservable jusqu'à 48 h avant ;
 * dejeuner() et diner() donnent les libellés réels (une seule fois chacun par test : libellé unique).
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
            // Libellé unique (F3.2) : chaque repas d'une fabrique crée sa période.
            'libelle' => 'Service '.self::faker()->unique()->numberBetween(1, 999999),
            'heureDebut' => new \DateTimeImmutable('12:00'),
            'delaiReservation' => 48,
            'position' => 1,
            'actif' => true,
        ];
    }
}
