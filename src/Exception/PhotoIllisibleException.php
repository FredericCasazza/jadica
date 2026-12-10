<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * F3.4 : la photo envoyée passe les contrôles de format mais ne peut pas être lue (fichier abîmé ou piégé).
 */
final class PhotoIllisibleException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('La photo envoyée ne peut pas être lue.');
    }
}
