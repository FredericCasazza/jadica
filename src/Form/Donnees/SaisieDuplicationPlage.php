<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Kernel;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Duplication des menus d'une plage de dates (F3.10, DuplicationPlageType, RG-12) : premier et dernier jours à copier,
 * inclus, et premier jour de la plage cible, de même durée, à partir d'aujourd'hui et hors de la plage source.
 */
final class SaisieDuplicationPlage
{
    /** Durée maximale d'une plage, en jours (12 semaines : contre les fautes de frappe et les copies démesurées). */
    public const int JOURS_MAXIMUM = 84;

    #[Assert\NotNull(message: 'planning.plage.date_obligatoire')]
    public ?\DateTimeImmutable $du = null;

    #[Assert\NotNull(message: 'planning.plage.date_obligatoire')]
    public ?\DateTimeImmutable $au = null;

    #[Assert\NotNull(message: 'planning.plage.date_obligatoire')]
    public ?\DateTimeImmutable $vers = null;

    #[Assert\Callback]
    public function verifierPlages(ExecutionContextInterface $contexte): void
    {
        $aujourdhui = Clock::get()->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
        if (null !== $this->vers && $this->vers->format('Y-m-d') < $aujourdhui) {
            $contexte->buildViolation('planning.plage.cible_passee')->atPath('vers')->addViolation();
        }
        if (null === $this->du || null === $this->au) {
            return;
        }
        if ($this->au < $this->du) {
            $contexte->buildViolation('planning.plage.fin_avant_debut')->atPath('au')->addViolation();

            return;
        }

        $ecart = (int) $this->du->diff($this->au)->days;
        if ($ecart >= self::JOURS_MAXIMUM) {
            $contexte->buildViolation('planning.plage.trop_longue')->setParameter('%jours%', (string) self::JOURS_MAXIMUM)->atPath('au')->addViolation();
        } elseif (null !== $this->vers && $this->vers <= $this->au && $this->vers->modify(\sprintf('+%d days', $ecart)) >= $this->du) {
            $contexte->buildViolation('planning.plage.chevauchement')->atPath('vers')->addViolation();
        }
    }
}
