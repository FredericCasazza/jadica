<?php

declare(strict_types=1);

namespace App\Twig\Composants;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Cloche de l'en-tête (F2.2, maquette : bouton « notifs ») : nombre de notifications non lues de l'utilisateur
 * connecté et menu déroulant des dernières. <twig:Cloche />.
 */
#[AsTwigComponent('Cloche')]
final class Cloche
{
    /** Nombre de notifications montrées dans le menu déroulant. */
    public const int NOMBRE = 5;

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly Security $securite,
    ) {
    }

    public function getNonLues(): int
    {
        $utilisateur = $this->utilisateur();

        return null === $utilisateur ? 0 : $this->notifications->compterNonLues($utilisateur);
    }

    /** @return list<Notification> */
    public function getDernieres(): array
    {
        $utilisateur = $this->utilisateur();

        return null === $utilisateur ? [] : $this->notifications->trouverDernieres($utilisateur, self::NOMBRE);
    }

    private function utilisateur(): ?Utilisateur
    {
        $utilisateur = $this->securite->getUser();

        return $utilisateur instanceof Utilisateur ? $utilisateur : null;
    }
}
