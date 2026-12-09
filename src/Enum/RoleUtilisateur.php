<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Utilisateur;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rôle d'un compte tel que la gestion des utilisateurs le montre et le modifie (F2.8) : le plus élevé de ses rôles
 * enregistrés (§5 : ROLE_ADMIN ⊃ ROLE_CHEF ⊃ ROLE_CLIENT ⊃ ROLE_UTILISATEUR). « Sans accès » : ROLE_UTILISATEUR seul.
 * Libellés : role.* dans messages.fr.yaml.
 */
enum RoleUtilisateur: string implements TranslatableInterface
{
    case SansAcces = Utilisateur::ROLE_UTILISATEUR;
    case Client = Utilisateur::ROLE_CLIENT;
    case Chef = Utilisateur::ROLE_CHEF;
    case Administrateur = Utilisateur::ROLE_ADMIN;

    /** @param list<string> $roles rôles enregistrés d'un compte */
    public static function depuis(array $roles): self
    {
        foreach ([self::Administrateur, self::Chef, self::Client] as $role) {
            if (\in_array($role->value, $roles, true)) {
                return $role;
            }
        }

        return self::SansAcces;
    }

    /**
     * Rôles à enregistrer pour ce rôle (RG-22 : ROLE_UTILISATEUR est ajouté par Utilisateur::getRoles()).
     *
     * @return list<string>
     */
    public function rolesEnregistres(): array
    {
        return self::SansAcces === $this ? [] : [$this->value];
    }

    /**
     * Rôles enregistrés plus élevés que celui-ci : un compte qui en a un n'a pas ce rôle comme rôle le plus élevé.
     *
     * @return list<string>
     */
    public function rolesSuperieurs(): array
    {
        return match ($this) {
            self::SansAcces => [Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF, Utilisateur::ROLE_ADMIN],
            self::Client => [Utilisateur::ROLE_CHEF, Utilisateur::ROLE_ADMIN],
            self::Chef => [Utilisateur::ROLE_ADMIN],
            self::Administrateur => [],
        };
    }

    /** Clé de traduction du libellé. */
    public function cle(): string
    {
        return match ($this) {
            self::SansAcces => 'role.sans_acces',
            self::Client => 'role.client',
            self::Chef => 'role.chef',
            self::Administrateur => 'role.admin',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->cle(), locale: $locale);
    }
}
