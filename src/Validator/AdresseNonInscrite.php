<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/** L'adresse e-mail n'est celle d'aucun autre compte (invitation, F2.5 ; « Mon compte », F2.7 : voir SaisieDUnCompte). */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class AdresseNonInscrite extends Constraint
{
    public const string DEJA_INSCRITE = '5f0e3c1a-2ca0-4f25-9b1e-0d6a1c2f7e41';

    public string $message = 'utilisateur.email_deja_utilise';

    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
        $this->message = $message ?? $this->message;
    }
}
