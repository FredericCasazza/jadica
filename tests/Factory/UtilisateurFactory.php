<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des utilisateurs pour les tests. Mot de passe commun : MOT_DE_PASSE.
 *
 * @extends PersistentObjectFactory<Utilisateur>
 */
final class UtilisateurFactory extends PersistentObjectFactory
{
    public const string MOT_DE_PASSE = 'motdepasse-de-test';

    public static function class(): string
    {
        return Utilisateur::class;
    }

    /** Client rattaché à cet établissement, ou à un nouvel établissement. */
    public function client(?Etablissement $etablissement = null): self
    {
        return $this->with([
            'roles' => [Utilisateur::ROLE_CLIENT],
            'etablissement' => $etablissement ?? EtablissementFactory::new(),
        ]);
    }

    public function chef(): self
    {
        return $this->with(['roles' => [Utilisateur::ROLE_CHEF]]);
    }

    public function admin(): self
    {
        return $this->with(['roles' => [Utilisateur::ROLE_ADMIN]]);
    }

    public function inactif(): self
    {
        return $this->with(['actif' => false]);
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'prenom' => self::faker()->firstName(),
            'nom' => self::faker()->lastName(),
            'roles' => [],
            // Hash bcrypt de coût minimal : reconnu par l'algorithme « auto » de Symfony.
            'motDePasse' => password_hash(self::MOT_DE_PASSE, \PASSWORD_BCRYPT, ['cost' => 4]),
        ];
    }
}
