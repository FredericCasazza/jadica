<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Utilisateur;
use App\Repository\CommandeRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/** Nombre de repas du panier (brouillons encore validables), affiché sur le bouton « Ma commande » de l'en-tête (F4.4). */
final readonly class PanierExtension
{
    public function __construct(
        private CommandeRepository $commandes,
        private Security $securite,
        private ClockInterface $horloge,
    ) {
    }

    #[AsTwigFunction('repas_au_panier')]
    public function compter(): int
    {
        $utilisateur = $this->securite->getUser();

        return $utilisateur instanceof Utilisateur ? $this->commandes->compterBrouillonsValidablesDe($utilisateur, $this->horloge->now()) : 0;
    }
}
