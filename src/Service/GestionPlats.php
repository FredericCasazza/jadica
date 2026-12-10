<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Plat;
use App\Exception\PhotoIllisibleException;
use App\Form\Donnees\SaisiePlat;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des fiches plats par un administrateur (F3.4) : création, modification (photo comprise), activation et
 * désactivation. Un plat n'est jamais supprimé.
 *
 * Désactiver un plat le retire des plats proposables dans un nouveau repas (PlatRepository::requeteProposables()) ;
 * les repas qui le proposent déjà le gardent, et l'affichent toujours.
 */
final readonly class GestionPlats
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PhotoPlat $photos,
    ) {
    }

    /** @throws PhotoIllisibleException rien n'est alors enregistré */
    public function creer(SaisiePlat $saisie): Plat
    {
        $plat = new Plat();
        $this->enregistrer($plat, $saisie);

        return $plat;
    }

    /** @throws PhotoIllisibleException le plat n'est alors pas modifié */
    public function modifier(Plat $plat, SaisiePlat $saisie): void
    {
        $this->enregistrer($plat, $saisie);
    }

    public function changerStatut(Plat $plat, bool $actif): void
    {
        $plat->setActif($actif);
        $this->entityManager->flush();
    }

    /**
     * La nouvelle photo est enregistrée d'abord : illisible, elle arrête tout avant que le plat ne change. L'ancienne
     * n'est supprimée qu'une fois le plat enregistré.
     */
    private function enregistrer(Plat $plat, SaisiePlat $saisie): void
    {
        if (null === $saisie->categorie) {
            throw new \LogicException('Saisie de plat incomplète : elle doit être validée avant d\'être appliquée.');
        }

        $anciennePhoto = $plat->getPhoto();
        $nouvellePhoto = null === $saisie->photo ? null : $this->photos->enregistrer($saisie->photo);

        $plat
            ->setLibelle($saisie->libelle)
            ->setCategorie($saisie->categorie)
            ->setDescription($saisie->description)
            ->setAllergenes($saisie->allergenes)
            ->setLabels($saisie->labels)
            ->setCalories($saisie->calories)
            ->setProteines($saisie->proteines)
            ->setGlucides($saisie->glucides)
            ->setLipides($saisie->lipides)
            ->setSel($saisie->sel)
            ->setForme($saisie->forme)
            ->setCouleurs($saisie->getCouleurs());

        if (null !== $nouvellePhoto) {
            $plat->setPhoto($nouvellePhoto);
        } elseif ($saisie->retirerPhoto) {
            $plat->setPhoto(null);
        }

        try {
            $this->entityManager->persist($plat);
            $this->entityManager->flush();
        } catch (\Throwable $erreur) {
            $this->photos->supprimer($nouvellePhoto);

            throw $erreur;
        }

        if ($anciennePhoto !== $plat->getPhoto()) {
            $this->photos->supprimer($anciennePhoto);
        }
    }
}
