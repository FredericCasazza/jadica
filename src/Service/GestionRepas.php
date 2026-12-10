<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Exception\PlatNonProposableException;
use App\Form\Donnees\SaisieRepas;
use App\Repository\CategoriePlatRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création et composition d'un repas par un administrateur (F3.5) : date, période et établissements ; plats proposés,
 * leur ordre dans chaque catégorie, plat du jour (RG-21) et suggestion du chef (un plat par catégorie au plus) ; date
 * limite calculée (RG-1) ou saisie à la main.
 *
 * Le repas est créé non publié (RG-2) ; la publication vient avec F3.6, la modification de la date, de la période et
 * des établissements et la suppression avec F3.7 (RG-13).
 */
final readonly class GestionRepas
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CalculateurDateLimite $calculateur,
        private CategoriePlatRepository $categories,
    ) {
    }

    /** RG-1, RG-2 : le repas est créé non publié, avec sa date limite calculée. */
    public function creer(SaisieRepas $saisie): Repas
    {
        if (null === $saisie->date || null === $saisie->periode) {
            throw new \LogicException('Saisie de repas incomplète : elle doit être validée avant d\'être appliquée.');
        }

        $repas = new Repas()
            ->setDate($saisie->date)
            ->setPeriode($saisie->periode)
            ->setEtablissements($saisie->etablissements);
        $repas->setDateLimite($this->calculateur->calculer($saisie->date, $saisie->periode));

        $this->entityManager->persist($repas);
        $this->entityManager->flush();

        return $repas;
    }

    /**
     * Propose un plat, après ceux de sa catégorie.
     *
     * @throws PlatNonProposableException si le plat est suspendu, si sa catégorie l'est (RG-19), ou s'il est déjà proposé
     */
    public function proposer(Repas $repas, Plat $plat): PlatRepas
    {
        if (!$plat->isActif() || !$plat->getCategorie()?->isActif()) {
            throw new PlatNonProposableException('repas.composition.plat_non_proposable');
        }
        foreach ($repas->getPlatsProposes() as $platPropose) {
            if ($platPropose->getPlat() === $plat) {
                throw new PlatNonProposableException('repas.composition.plat_deja_propose');
            }
        }

        $platPropose = $repas->proposerPlat($plat);
        $this->entityManager->flush();

        return $platPropose;
    }

    public function retirer(Repas $repas, PlatRepas $platPropose): void
    {
        $repas->retirerPlatPropose($platPropose);
        $this->entityManager->flush();
    }

    public function deplacer(Repas $repas, PlatRepas $platPropose, bool $monter): void
    {
        $repas->deplacerPlatPropose($platPropose, $monter);
        $this->entityManager->flush();
    }

    /** RG-21 : le plat devient le plat du jour (l'ancien ne l'est plus) ; s'il l'était déjà, le repas n'en a plus. */
    public function basculerPlatDuJour(Repas $repas, PlatRepas $platPropose): void
    {
        $repas->designerPlatDuJour($platPropose->isPlatDuJour() ? null : $platPropose);
        $this->entityManager->flush();
    }

    public function basculerSuggestion(Repas $repas, PlatRepas $platPropose): void
    {
        $repas->basculerSuggestion($platPropose);
        $this->entityManager->flush();
    }

    /** RG-1 : date limite modifiée à la main (bornée par SaisieDateLimite). */
    public function modifierDateLimite(Repas $repas, \DateTimeImmutable $dateLimite): void
    {
        $repas->setDateLimite($dateLimite);
        $this->entityManager->flush();
    }

    /** RG-1 : date limite remise à sa valeur calculée. */
    public function recalculerDateLimite(Repas $repas): void
    {
        $repas->setDateLimite($this->dateLimiteCalculee($repas));
        $this->entityManager->flush();
    }

    /** RG-1 : date limite calculée du repas (pour la comparer à celle enregistrée, peut-être saisie à la main). */
    public function dateLimiteCalculee(Repas $repas): \DateTimeImmutable
    {
        $date = $repas->getDate() ?? throw new \LogicException('Le repas n\'a pas de date.');
        $periode = $repas->getPeriode() ?? throw new \LogicException('Le repas n\'a pas de période.');

        return $this->calculateur->calculer($date, $periode);
    }

    /**
     * Catégories de la composition, dans l'ordre de la composition (CategoriePlat::comparerOrdre()), chacune avec ses
     * plats proposés dans leur ordre : les catégories actives (RG-19), plus celles, désactivées, qui ont encore des
     * plats dans ce repas.
     *
     * @return list<array{categorie: CategoriePlat, plats: list<PlatRepas>}>
     */
    public function composition(Repas $repas): array
    {
        /** @var list<CategoriePlat> $categories */
        $categories = $this->categories->requeteActives()->getQuery()->getResult();
        foreach ($repas->getPlatsProposes() as $platPropose) {
            $categorie = $platPropose->getPlat()->getCategorie();
            if (null !== $categorie && !\in_array($categorie, $categories, true)) {
                $categories[] = $categorie;
            }
        }
        usort($categories, CategoriePlat::comparerOrdre(...));

        return array_map(static fn (CategoriePlat $categorie): array => [
            'categorie' => $categorie,
            'plats' => $repas->getPlatsProposesDeCategorie($categorie),
        ], $categories);
    }
}
