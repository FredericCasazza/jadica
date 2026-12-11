<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Composition d'un repas (F4.3) : le changement demandé est refusé, sans rien modifier. Une commande validée doit rester
 * complète après chaque changement (RG-7, RG-8, décision de F4.3) ; la remarque ne s'enregistre que sur une commande qui
 * a des plats.
 */
final class CompositionInvalideException extends \DomainException
{
    /** @param non-empty-list<TranslatableMessage> $manquements */
    public function __construct(public readonly array $manquements)
    {
        parent::__construct(implode(' ', array_map(static fn (TranslatableMessage $m): string => $m->getMessage(), $manquements)));
    }
}
