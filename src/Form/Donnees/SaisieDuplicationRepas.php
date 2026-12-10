<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Periode;
use App\Entity\Repas;
use App\Kernel;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Duplication d'un repas (F3.8, DuplicationRepasType, RG-12) : date (aujourd'hui ou plus tard) et période de la copie.
 * L'unicité date + période + établissement est contrôlée par DuplicationRepas, qui connaît les établissements copiés.
 */
final class SaisieDuplicationRepas
{
    #[Assert\NotNull(message: 'repas.date_obligatoire')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull(message: 'repas.periode_obligatoire')]
    public ?Periode $periode = null;

    /** Proposition : le même jour de la semaine suivante, à la même période si elle est active. */
    public static function depuisRepas(Repas $repas): self
    {
        $saisie = new self();
        $saisie->date = $repas->getDate()?->modify('+7 days');
        $saisie->periode = true === $repas->getPeriode()?->isActif() ? $repas->getPeriode() : null;

        return $saisie;
    }

    /** Décision de F3.5, reprise ici : pas de repas à une date passée. */
    #[Assert\Callback]
    public function verifierDate(ExecutionContextInterface $contexte): void
    {
        $aujourdhui = Clock::get()->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
        if (null !== $this->date && $this->date->format('Y-m-d') < $aujourdhui) {
            $contexte->buildViolation('repas.date_passee')->atPath('date')->addViolation();
        }
    }
}
