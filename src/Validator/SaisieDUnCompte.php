<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Utilisateur;

/**
 * Saisie qui concerne un compte existant (« Mon compte », F2.7) : AdresseNonInscrite y accepte l'adresse de ce compte,
 * puisqu'il la garde.
 */
interface SaisieDUnCompte
{
    public function getCompte(): Utilisateur;
}
