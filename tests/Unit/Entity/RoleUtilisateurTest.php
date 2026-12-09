<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Rôle le plus élevé d'un compte, montré et modifié par la gestion des utilisateurs (F2.8, §5, RG-22). */
final class RoleUtilisateurTest extends TestCase
{
    /** @return iterable<string, array{list<string>, RoleUtilisateur}> */
    public static function roles(): iterable
    {
        yield 'aucun rôle' => [[], RoleUtilisateur::SansAcces];
        yield 'rôle de base seul' => [[Utilisateur::ROLE_UTILISATEUR], RoleUtilisateur::SansAcces];
        yield 'client' => [[Utilisateur::ROLE_CLIENT], RoleUtilisateur::Client];
        yield 'chef' => [[Utilisateur::ROLE_CHEF], RoleUtilisateur::Chef];
        yield 'administrateur devenu client par une demande' => [[Utilisateur::ROLE_ADMIN, Utilisateur::ROLE_CLIENT], RoleUtilisateur::Administrateur];
        yield 'chef et client, dans le désordre' => [[Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF], RoleUtilisateur::Chef];
        yield 'rôle inconnu' => [['ROLE_INCONNU'], RoleUtilisateur::SansAcces];
    }

    /** @param list<string> $roles */
    #[DataProvider('roles')]
    public function testLeRolePrincipalEstLePlusEleve(array $roles, RoleUtilisateur $attendu): void
    {
        self::assertSame($attendu, RoleUtilisateur::depuis($roles));
        self::assertSame($attendu, (new Utilisateur())->setRoles($roles)->getRolePrincipal());
    }

    public function testDonnerUnRoleRemplaceLesRolesEnregistres(): void
    {
        $utilisateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_CLIENT])->setEtablissement(new Etablissement());

        $utilisateur->setRolePrincipal(RoleUtilisateur::Chef);
        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());

        $utilisateur->setRolePrincipal(RoleUtilisateur::SansAcces);
        self::assertSame([Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles(), 'RG-22');
        self::assertNotNull($utilisateur->getEtablissement(), 'Le rôle ne touche pas à l\'établissement.');
    }

    /** Garder le même rôle ne retire aucun rôle : la session du compte n'est pas fermée (isEqualTo()). */
    public function testGarderLeMemeRoleGardeTousLesRoles(): void
    {
        $administrateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_ADMIN, Utilisateur::ROLE_CLIENT]);

        $administrateur->setRolePrincipal(RoleUtilisateur::Administrateur);

        self::assertSame([Utilisateur::ROLE_ADMIN, Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $administrateur->getRoles());
    }

    public function testChaqueRoleALaCleDeSonLibelle(): void
    {
        self::assertSame(
            ['role.sans_acces', 'role.client', 'role.chef', 'role.admin'],
            array_map(static fn (RoleUtilisateur $role): string => $role->cle(), RoleUtilisateur::cases()),
        );
    }
}
