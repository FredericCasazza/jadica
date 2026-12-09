<?php

declare(strict_types=1);

namespace App\Twig;

use App\Repository\DemandeClientRepository;
use Twig\Attribute\AsTwigFunction;

/** Nombre de demandes client en attente, affiché sur l'entrée « Demandes » de la barre latérale (F2.6). */
final readonly class DemandesExtension
{
    public function __construct(private DemandeClientRepository $demandes)
    {
    }

    #[AsTwigFunction('demandes_en_attente')]
    public function compterEnAttente(): int
    {
        return $this->demandes->compterEnAttente();
    }
}
