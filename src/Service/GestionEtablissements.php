<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Etablissement;
use App\Form\Donnees\SaisieEtablissement;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des établissements par un administrateur (F3.1) : création, modification du libellé, activation et
 * désactivation. Un établissement n'est jamais supprimé.
 *
 * Désactiver un établissement ne change rien d'autre : ses comptes gardent leur rattachement mais ne peuvent plus
 * réserver (RG-3), il n'est plus proposé dans les formulaires (RG-19) et une demande en attente pour lui ne peut plus
 * être acceptée (F2.6). Le réactiver rend tout cela possible de nouveau.
 */
final readonly class GestionEtablissements
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function creer(SaisieEtablissement $saisie): Etablissement
    {
        $etablissement = (new Etablissement())->setLibelle($saisie->libelle);
        $this->entityManager->persist($etablissement);
        $this->entityManager->flush();

        return $etablissement;
    }

    public function modifier(Etablissement $etablissement, SaisieEtablissement $saisie): void
    {
        $etablissement->setLibelle($saisie->libelle);
        $this->entityManager->flush();
    }

    public function changerStatut(Etablissement $etablissement, bool $actif): void
    {
        $etablissement->setActif($actif);
        $this->entityManager->flush();
    }
}
