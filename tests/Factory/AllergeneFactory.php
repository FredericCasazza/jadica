<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Allergene;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Les 14 allergènes sont déjà en base (migration) : cette fabrique sert à les retrouver,
 * par exemple AllergeneFactory::find(['code' => 'gluten']), pas à en créer.
 *
 * @extends PersistentObjectFactory<Allergene>
 */
final class AllergeneFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Allergene::class;
    }

    /** @return list<Allergene> les allergènes portant ces codes */
    public static function parCodes(string ...$codes): array
    {
        return array_values(array_map(static fn (string $code): Allergene => self::find(['code' => $code]), $codes));
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'code' => self::faker()->unique()->lexify('test_??????'),
            'libelle' => self::faker()->word(),
        ];
    }
}
