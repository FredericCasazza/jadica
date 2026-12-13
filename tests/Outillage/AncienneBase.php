<?php

declare(strict_types=1);

namespace App\Tests\Outillage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/**
 * Base de l'ancienne application pour les tests de l'import (F6.5) : connexion « ancienne » (une base par processus de
 * ParaTest, hors des transactions de DAMA), créée au besoin avec la structure de tests/Fixtures/ancienne_base.sql, et
 * vidée avant chaque test.
 */
trait AncienneBase
{
    private const array TABLES_ANCIENNES = [
        'configuration', 'customer_request', 'dish', 'dish_category', 'establishment', 'meal', 'meal_establishment',
        'notification', 'order_dish', 'orders', 'period', 'user',
    ];

    private static function preparerAncienneBase(): void
    {
        $parametres = self::ancienneBase()->getParams();
        $nom = $parametres['dbname'] ?? throw new \LogicException('Base « ancienne » sans nom.');
        unset($parametres['dbname'], $parametres['url']);
        $serveur = DriverManager::getConnection($parametres);
        $serveur->executeStatement(\sprintf('CREATE DATABASE IF NOT EXISTS %s CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $serveur->quoteSingleIdentifier($nom)));
        $serveur->close();

        $ancienne = self::ancienneBase();
        $ancienne->executeStatement((string) file_get_contents(\dirname(__DIR__).'/Fixtures/ancienne_base.sql'));
        foreach (self::TABLES_ANCIENNES as $table) {
            $ancienne->executeStatement('DELETE FROM '.$ancienne->quoteSingleIdentifier($table));
        }
    }

    /** @param array<string, mixed> $ligne */
    private static function ancienneLigne(string $table, array $ligne): void
    {
        $ancienne = self::ancienneBase();
        $ancienne->insert($ancienne->quoteSingleIdentifier($table), $ligne);
    }

    private static function ancienneBase(): Connection
    {
        return self::getContainer()->get('doctrine.dbal.ancienne_connection');
    }
}
