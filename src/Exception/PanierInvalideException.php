<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Validation du panier (F4.4) refusée, sans rien valider (tout ou rien) : panier vide ou changé depuis la vérification,
 * repas devenu impossible à commander (date limite atteinte, RG-9 ; RG-3), commande incomplète (RG-7, RG-8).
 */
final class PanierInvalideException extends \DomainException
{
    /** @param non-empty-list<TranslatableMessage> $raisons */
    public function __construct(public readonly array $raisons)
    {
        parent::__construct(implode(' ', array_map(static fn (TranslatableMessage $m): string => $m->getMessage(), $raisons)));
    }
}
