<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.3 : l'ordre envoyé ne contient pas exactement toutes les catégories (liste modifiée entre-temps, ou ordre forgé).
 */
final class OrdreCategoriesPerimeException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('L\'ordre envoyé ne correspond pas à la liste des catégories.');
    }
}
