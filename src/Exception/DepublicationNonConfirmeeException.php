<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.6 : le repas a des commandes en cours ; le dépublier demande une confirmation, qui n'a pas été donnée (page
 * affichée avant que les commandes n'arrivent, ou requête forgée).
 */
final class DepublicationNonConfirmeeException extends \RuntimeException
{
    public function __construct(public readonly int $commandes)
    {
        parent::__construct(\sprintf('Le repas a %d commande(s) en cours : la dépublication doit être confirmée.', $commandes));
    }
}
