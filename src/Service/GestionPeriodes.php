<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Periode;
use App\Form\Donnees\SaisiePeriode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des périodes par un administrateur (F3.2) : création, modification, activation et désactivation. Une période
 * n'est jamais supprimée.
 *
 * Changer l'heure de début ou le délai de réservation ne touche pas les repas existants : leur date limite a été
 * calculée à leur création et enregistrée (RG-1). Désactiver une période la retire des formulaires (RG-19) ; ses repas
 * existants la gardent.
 */
final readonly class GestionPeriodes
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function creer(SaisiePeriode $saisie): Periode
    {
        $periode = new Periode();
        $this->appliquer($periode, $saisie);
        $this->entityManager->persist($periode);
        $this->entityManager->flush();

        return $periode;
    }

    public function modifier(Periode $periode, SaisiePeriode $saisie): void
    {
        $this->appliquer($periode, $saisie);
        $this->entityManager->flush();
    }

    public function changerStatut(Periode $periode, bool $actif): void
    {
        $periode->setActif($actif);
        $this->entityManager->flush();
    }

    private function appliquer(Periode $periode, SaisiePeriode $saisie): void
    {
        if (null === $saisie->heureDebut || null === $saisie->delaiReservation || null === $saisie->position) {
            throw new \LogicException('Saisie de période incomplète : elle doit être validée avant d\'être appliquée.');
        }

        $periode
            ->setLibelle($saisie->libelle)
            ->setHeureDebut($saisie->heureDebut)
            ->setDelaiReservation($saisie->delaiReservation)
            ->setPosition($saisie->position);
    }
}
