<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Repas;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Date limite d'un repas saisie à la main (RG-1, F3.5, DateLimiteType). Décision de F3.5 : elle ne tombe pas après le
 * début du repas ; une date déjà passée reste permise (clôture anticipée).
 */
final class SaisieDateLimite
{
    #[Assert\NotNull(message: 'repas.date_limite_obligatoire')]
    public ?\DateTimeImmutable $dateLimite;

    public function __construct(private readonly Repas $repas)
    {
        $this->dateLimite = $repas->getDateLimite();
    }

    #[Assert\Callback]
    public function verifierAvantLeRepas(ExecutionContextInterface $contexte): void
    {
        if (null !== $this->dateLimite && $this->dateLimite > $this->repas->getDebut()) {
            $contexte->buildViolation('repas.date_limite_apres_repas')
                ->setParameter('%debut%', $this->repas->getDebut()->format('d/m/Y H:i'))
                ->atPath('dateLimite')
                ->addViolation();
        }
    }
}
