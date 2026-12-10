<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Kernel;
use App\Validator\RepasSansDoublon;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Nouveau repas (F3.5) ou repas modifié (F3.7), RepasType : date, période et établissements. Un seul repas par date,
 * période et établissement (RepasSansDoublon, le repas modifié exclu) ; pas de repas à une date passée (décision de
 * F3.5, reprise à la modification).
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

    /** F3.7 : repas modifié, exclu du contrôle d'unicité ; nul à la création. */
    public ?Repas $repas = null;

    /** F3.7 : saisie pré-remplie avec la date, la période et les établissements du repas à modifier. */
    public static function depuisRepas(Repas $repas): self
    {
        $saisie = new self();
        $saisie->repas = $repas;
        $saisie->date = $repas->getDate();
        $saisie->periode = $repas->getPeriode();
        $saisie->etablissements = array_values($repas->getEtablissements()->toArray());

        return $saisie;
    }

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
