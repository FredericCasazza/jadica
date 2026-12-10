<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Unicité d'un repas (F3.5, §6) : un seul repas par date, période et établissement. S'applique à une saisie qui a les
 * propriétés date, periode et etablissements ; l'erreur, sur les établissements, nomme ceux qui ont déjà un repas.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class RepasSansDoublon extends Constraint
{
    public string $message = 'repas.doublon';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
