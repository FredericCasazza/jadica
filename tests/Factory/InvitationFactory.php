<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Invitation;
use App\Entity\Utilisateur;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des invitations pour les tests : de client, pour un nouvel établissement, créées maintenant par un nouvel
 * administrateur, avec un jeton aléatoire (passer « jeton » pour le connaître).
 *
 * @extends PersistentObjectFactory<Invitation>
 */
final class InvitationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Invitation::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'prenom' => self::faker()->firstName(),
            'nom' => self::faker()->lastName(),
            'role' => Utilisateur::ROLE_CLIENT,
            'etablissement' => EtablissementFactory::new(),
            'creePar' => UtilisateurFactory::new()->admin(),
            'jeton' => bin2hex(random_bytes(32)),
            'maintenant' => Clock::get()->now(),
        ];
    }
}
