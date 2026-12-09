<?php

declare(strict_types=1);

namespace App\Exception;

/** RG-14 : l'utilisateur a déjà une demande client en attente ; il ne peut pas en déposer une autre (F2.7). */
final class DemandeEnAttenteException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Une demande est déjà en attente.');
    }
}
