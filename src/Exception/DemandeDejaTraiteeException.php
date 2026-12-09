<?php

declare(strict_types=1);

namespace App\Exception;

/** La demande client a déjà été acceptée ou refusée, par exemple par un autre administrateur (F2.6). */
final class DemandeDejaTraiteeException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Cette demande a déjà été traitée.');
    }
}
