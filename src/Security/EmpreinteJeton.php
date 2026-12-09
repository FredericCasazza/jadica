<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Empreinte d'un jeton envoyé par e-mail (réinitialisation du mot de passe, invitation) : seule l'empreinte est
 * enregistrée en base, pour qu'une fuite de la base ne donne pas de lien utilisable.
 *
 * Les jetons sont des chaînes aléatoires longues : un SHA-256 sans sel suffit et permet de les retrouver par index.
 */
final class EmpreinteJeton
{
    public static function calculer(string $jeton): string
    {
        return hash('sha256', $jeton);
    }
}
