<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Un administrateur ne peut pas se retirer son propre rôle administrateur, se désactiver ni supprimer son compte
 * depuis la gestion des utilisateurs (F2.8) : il passe par « Mon compte » pour la suppression.
 */
final class ModificationDeSoiException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Un administrateur ne peut pas se retirer son rôle, se désactiver ni se supprimer depuis la gestion.');
    }
}
