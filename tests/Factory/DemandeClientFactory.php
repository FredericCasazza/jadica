<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\DemandeClient;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des demandes client en attente pour les tests : d'un nouvel utilisateur, pour un nouvel établissement.
 *
 * @extends PersistentObjectFactory<DemandeClient>
 */
final class DemandeClientFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return DemandeClient::class;
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'utilisateur' => UtilisateurFactory::new(),
            'etablissement' => EtablissementFactory::new(),
            'dateCreation' => Clock::get()->now(),
        ];
    }
}
