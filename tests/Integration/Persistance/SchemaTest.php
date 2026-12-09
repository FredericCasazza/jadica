<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * La base de test est construite par les migrations, depuis une base vide (ResetDatabase) :
 * le schéma obtenu doit correspondre exactement au mapping des entités.
 */
final class SchemaTest extends KernelTestCase
{
    use ResetDatabase;

    public function testLeMappingDesEntitesEstValide(): void
    {
        self::assertSame([], $this->validateur()->validateMapping());
    }

    public function testLesMigrationsProduisentLeSchemaDesEntites(): void
    {
        // La table de suivi des migrations n'a pas d'entité : elle n'est pas un écart.
        $ecarts = array_filter(
            $this->validateur()->getUpdateSchemaList(),
            static fn (string $requete): bool => !str_contains($requete, 'doctrine_migration_versions'),
        );

        self::assertSame([], array_values($ecarts));
    }

    private function validateur(): SchemaValidator
    {
        return new SchemaValidator(self::getContainer()->get(EntityManagerInterface::class));
    }
}
