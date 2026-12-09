<?php

declare(strict_types=1);

namespace App\Exception;

/** L'établissement demandé a été désactivé : la demande ne peut plus être acceptée, seulement refusée (F2.6). */
final class EtablissementInactifException extends \DomainException
{
    public function __construct(public readonly string $libelle)
    {
        parent::__construct(\sprintf('L\'établissement %s est désactivé.', $libelle));
    }
}
