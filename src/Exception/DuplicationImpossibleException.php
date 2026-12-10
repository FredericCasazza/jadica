<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.8 : la duplication d'un repas est impossible (date passée, période suspendue, aucun établissement actif, ou
 * établissement déjà servi à cette date et pour cette période). Le message est une clé de traduction (domaine
 * messages), avec ses paramètres.
 */
final class DuplicationImpossibleException extends \RuntimeException
{
    /** @param array<string, int|string> $parametres */
    public function __construct(public readonly string $cleMessage, public readonly array $parametres = [])
    {
        parent::__construct($cleMessage);
    }
}
