<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.7 : la date, la période ou les établissements du repas ne peuvent pas être modifiés (repas passé, date ou période
 * changées alors que des commandes sont validées, établissement retiré qui a des commandes validées). Le message est
 * une clé de traduction (domaine messages), avec ses paramètres.
 */
final class RepasNonModifiableException extends \RuntimeException
{
    /** @param array<string, int|string> $parametres */
    public function __construct(public readonly string $cleMessage, public readonly array $parametres = [])
    {
        parent::__construct($cleMessage);
    }
}
