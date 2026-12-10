<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * RG-13 (F3.7) : un repas qui a des commandes validées ne peut pas être supprimé ; on le dépublie.
 */
final class RepasNonSupprimableException extends \RuntimeException
{
    public function __construct(public readonly int $validees)
    {
        parent::__construct(\sprintf('Le repas a %d commande(s) validée(s) : il ne peut pas être supprimé.', $validees));
    }
}
