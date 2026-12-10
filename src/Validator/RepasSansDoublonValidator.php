<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Etablissement;
use App\Form\Donnees\SaisieRepas;
use App\Repository\RepasRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class RepasSansDoublonValidator extends ConstraintValidator
{
    public function __construct(private readonly RepasRepository $repas)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof RepasSansDoublon) {
            throw new UnexpectedTypeException($constraint, RepasSansDoublon::class);
        }
        if (!$value instanceof SaisieRepas) {
            throw new UnexpectedValueException($value, SaisieRepas::class);
        }
        if (null === $value->date || null === $value->periode) {
            return;
        }

        $enConflit = $this->repas->trouverEtablissementsEnConflit($value->date, $value->periode, $value->etablissements, $value->repas);
        if ([] !== $enConflit) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('%etablissements%', implode(', ', array_map(static fn (Etablissement $e): string => $e->getLibelle(), $enConflit)))
                ->setPlural(\count($enConflit))
                ->atPath('etablissements')
                ->addViolation();
        }
    }
}
