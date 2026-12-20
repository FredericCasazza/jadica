<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.9 : le plat ne peut pas devenir un plat par défaut de la catégorie (plat d'une autre catégorie, plat suspendu).
 * Le message est une clé de traduction (domaine messages).
 */
final class PlatParDefautRefuseException extends \RuntimeException
{
    public function __construct(public readonly string $cleMessage)
    {
        parent::__construct($cleMessage);
    }
}
