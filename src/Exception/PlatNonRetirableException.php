<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * RG-13 (F3.7) : un plat proposé déjà choisi dans une commande validée ne peut pas être retiré du repas.
 */
final class PlatNonRetirableException extends \RuntimeException
{
    public function __construct(public readonly int $validees)
    {
        parent::__construct(\sprintf('Le plat est choisi dans %d commande(s) validée(s) : il ne peut pas être retiré.', $validees));
    }
}
