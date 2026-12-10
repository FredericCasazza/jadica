<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.5 : le plat ne peut pas être ajouté au repas (plat ou catégorie suspendus, plat déjà proposé). Le message est
 * une clé de traduction (domaine messages).
 */
final class PlatNonProposableException extends \RuntimeException
{
    public function __construct(public readonly string $cleMessage)
    {
        parent::__construct($cleMessage);
    }
}
