<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Vérifie qu'une commande peut être validée : elle n'est pas vide, chaque catégorie obligatoire a au moins un plat
 * (RG-8) et aucune catégorie ne dépasse sa limite de choix (RG-7).
 *
 * Les catégories obligatoires prises en compte sont celles, actives (RG-19), des plats proposés dans le repas :
 * le client ne peut pas choisir dans une catégorie absente du repas.
 */
final class VerificateurComposition
{
    /** @return list<TranslatableMessage> les manquements, dans l'ordre des catégories ; vide si la commande est complète */
    public function verifier(Commande $commande): array
    {
        if ($commande->getPlatsChoisis()->isEmpty()) {
            return [new TranslatableMessage('commande.composition.vide')];
        }

        $manquements = [];
        foreach ($this->categoriesDuRepas($commande) as $categorie) {
            $nombre = $commande->compterPlatsDeCategorie($categorie);

            if ($categorie->isObligatoire() && $categorie->isActif() && 0 === $nombre) {
                $manquements[] = new TranslatableMessage('commande.composition.categorie_obligatoire', ['%categorie%' => $categorie->getLibelle()]);
            }
            if (CategoriePlat::SANS_LIMITE !== $categorie->getLimiteChoix() && $nombre > $categorie->getLimiteChoix()) {
                $manquements[] = new TranslatableMessage('commande.composition.limite_depassee', [
                    '%categorie%' => $categorie->getLibelle(),
                    '%count%' => $categorie->getLimiteChoix(),
                ]);
            }
        }

        return $manquements;
    }

    /** @return list<CategoriePlat> les catégories des plats proposés dans le repas, par position */
    private function categoriesDuRepas(Commande $commande): array
    {
        $categories = [];
        foreach ($commande->getRepas()->getPlatsProposes() as $platPropose) {
            $categorie = $platPropose->getPlat()->getCategorie();
            if (null !== $categorie && !\in_array($categorie, $categories, true)) {
                $categories[] = $categorie;
            }
        }
        usort($categories, static fn (CategoriePlat $a, CategoriePlat $b): int => $a->getPosition() <=> $b->getPosition());

        return $categories;
    }
}
