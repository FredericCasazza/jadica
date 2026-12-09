<?php

declare(strict_types=1);

namespace App\Validator;

use App\Repository\UtilisateurRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class AdresseNonInscriteValidator extends ConstraintValidator
{
    public function __construct(private readonly UtilisateurRepository $utilisateurs)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AdresseNonInscrite) {
            throw new UnexpectedTypeException($constraint, AdresseNonInscrite::class);
        }

        if (!\is_string($value) || '' === trim($value)) {
            return;
        }

        if (null !== $this->utilisateurs->trouverParEmail($value)) {
            $this->context->buildViolation($constraint->message)
                ->setCode(AdresseNonInscrite::DEJA_INSCRITE)
                ->addViolation();
        }
    }
}
