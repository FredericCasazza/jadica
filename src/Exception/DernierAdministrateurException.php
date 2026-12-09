<?php

declare(strict_types=1);

namespace App\Exception;

/** Le dernier administrateur actif ne peut pas supprimer son compte : plus personne ne pourrait gérer l'application (F2.7). */
final class DernierAdministrateurException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Le dernier administrateur actif ne peut pas supprimer son compte.');
    }
}
