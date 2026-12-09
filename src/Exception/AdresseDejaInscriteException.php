<?php

declare(strict_types=1);

namespace App\Exception;

/** Un compte existe déjà avec l'adresse d'une invitation (F2.5) : elle ne peut être ni envoyée ni acceptée. */
final class AdresseDejaInscriteException extends \DomainException
{
    public function __construct(public readonly string $email)
    {
        parent::__construct(\sprintf('Un compte existe déjà avec l\'adresse %s.', $email));
    }
}
