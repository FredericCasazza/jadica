<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Notification;
use App\Enum\TypeNotification;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des notifications non lues pour les tests, pour un nouvel administrateur.
 *
 * @extends PersistentObjectFactory<Notification>
 */
final class NotificationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Notification::class;
    }

    public function lue(): self
    {
        return $this->afterInstantiate(static fn (Notification $notification) => $notification->marquerLue());
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'destinataire' => UtilisateurFactory::new()->admin(),
            'type' => TypeNotification::NouvelleInscription,
            'message' => self::faker()->name().' s\'est inscrit',
            'lien' => '/gestion/utilisateurs',
            'dateCreation' => Clock::get()->now(),
        ];
    }
}
