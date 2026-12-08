<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Utilisateur;
use PHPUnit\Framework\TestCase;

final class UtilisateurTest extends TestCase
{
    public function testLeRoleUtilisateurEstToujoursPresent(): void
    {
        $utilisateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_CHEF]);

        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
    }

    public function testLEmailEstNormalise(): void
    {
        $utilisateur = (new Utilisateur())->setEmail('  Camille.Martin@Exemple.FR ');

        self::assertSame('camille.martin@exemple.fr', $utilisateur->getEmail());
    }

    public function testLaSessionNeContientPasLeHashDuMotDePasse(): void
    {
        $utilisateur = (new Utilisateur())->setMotDePasse('$2y$04$hash-secret');

        self::assertStringNotContainsString('hash-secret', serialize($utilisateur));
    }
}
