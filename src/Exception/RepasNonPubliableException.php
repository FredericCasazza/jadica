<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.6 : le repas ne peut pas être publié, faute de plat proposé (critère de F3.5, Repas::isPubliable()).
 */
final class RepasNonPubliableException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Un repas sans plat ne peut pas être publié.');
    }
}
