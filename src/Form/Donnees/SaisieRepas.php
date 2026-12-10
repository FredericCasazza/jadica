<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Kernel;
use App\Validator\RepasSansDoublon;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Nouveau repas (F3.5, RepasType) : date, période et établissements. Un seul repas par date, période et
 * établissement (RepasSansDoublon) ; pas de repas à une date passée (décision de F3.5).
 */
#[RepasSansDoublon]
final class SaisieRepas
{
    #[Assert\NotNull(message: 'repas.date_obligatoire')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull(message: 'repas.periode_obligatoire')]
    public ?Periode $periode = null;

    /** @var list<Etablissement> */
    #[Assert\Count(min: 1, minMessage: 'repas.etablissements_obligatoires')]
    public array $etablissements = [];

    /** Décision de F3.5 : la date du repas est aujourd'hui ou plus tard. */
    #[Assert\Callback]
    public function verifierDate(ExecutionContextInterface $contexte): void
    {
        $aujourdhui = Clock::get()->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
        if (null !== $this->date && $this->date->format('Y-m-d') < $aujourdhui) {
            $contexte->buildViolation('repas.date_passee')->atPath('date')->addViolation();
        }
    }
}
