<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Exception\DepublicationNonConfirmeeException;
use App\Exception\PlatNonProposableException;
use App\Exception\PlatNonRetirableException;
use App\Exception\RepasNonModifiableException;
use App\Exception\RepasNonPubliableException;
use App\Exception\RepasNonSupprimableException;
use App\Form\Donnees\SaisieRepas;
use App\Kernel;
use App\Repository\CategoriePlatRepository;
use App\Repository\CommandeRepository;
use App\Repository\PlatRepository;
use App\Repository\RepasRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Création et composition d'un repas par un administrateur (F3.5) : date, période et établissements ; plats proposés,
 * leur ordre dans chaque catégorie, plat du jour (RG-21) et suggestion du chef (un plat par catégorie au plus) ; date
 * limite calculée (RG-1) ou saisie à la main.
 *
 * Le repas est créé non publié (RG-2) ; publication et dépublication d'un repas ou d'une semaine (F3.6) ; modification
 * de la date, de la période et des établissements, retrait d'un plat et suppression gardés par RG-13 (F3.7).
 */
final readonly class GestionRepas
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CalculateurDateLimite $calculateur,
        private CategoriePlatRepository $categories,
        private RepasRepository $repas,
        private CommandeRepository $commandes,
        private PlatRepository $plats,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * RG-1, RG-2 : le repas est créé non publié, avec sa date limite calculée. F3.9 : les plats par défaut actifs des
     * catégories actives (RG-19) y sont proposés d'office, par intitulé, sans plat du jour ni suggestion du chef.
     */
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
        foreach ($this->plats->trouverParDefautProposables() as $plat) {
            $repas->proposerPlat($plat);
        }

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

    /**
     * F3.7 : change la date, la période et les établissements d'un repas (D-6). Si la date ou la période changent, la
     * date limite est recalculée (RG-1), même saisie à la main. Le repas reste publié s'il l'était. Les brouillons des
     * établissements retirés sont supprimés, sans avis (décision de F3.7).
     *
     * @throws RepasNonModifiableException si le repas est passé, si la date ou la période changent alors que des commandes
     *                                     sont validées, ou si un établissement retiré a des commandes validées
     */
    public function modifier(Repas $repas, SaisieRepas $saisie): void
    {
        if (null === $saisie->date || null === $saisie->periode) {
            throw new \LogicException('Saisie de repas incomplète : elle doit être validée avant d\'être appliquée.');
        }
        if ($repas->isPasse($this->horloge->now())) {
            throw new RepasNonModifiableException('repas.modification.passe');
        }

        $validees = $this->commandes->compterValideesParEtablissement($repas);
        $dateOuPeriodeChangent = $saisie->date->format('Y-m-d') !== $repas->getDate()?->format('Y-m-d') || $saisie->periode !== $repas->getPeriode();
        if ($dateOuPeriodeChangent && [] !== $validees) {
            throw new RepasNonModifiableException('repas.modification.date_avec_commandes', ['%count%' => array_sum($validees)]);
        }

        $retires = array_values(array_filter(
            $repas->getEtablissements()->toArray(),
            static fn (Etablissement $etablissement): bool => !\in_array($etablissement, $saisie->etablissements, true),
        ));
        $bloquants = array_values(array_filter($retires, static fn (Etablissement $e): bool => isset($validees[(int) $e->getId()])));
        if ([] !== $bloquants) {
            throw new RepasNonModifiableException('repas.modification.etablissements_avec_commandes', ['%etablissements%' => implode(', ', array_map(static fn (Etablissement $e): string => \sprintf('%s (%d)', $e->getLibelle(), $validees[(int) $e->getId()] ?? 0), $bloquants)), '%count%' => \count($bloquants)]);
        }

        $this->entityManager->wrapInTransaction(function () use ($repas, $saisie, $retires, $dateOuPeriodeChangent): void {
            $this->commandes->supprimerBrouillonsDesEtablissements($repas, $retires);
            $repas->setDate($saisie->date)->setPeriode($saisie->periode)->setEtablissements($saisie->etablissements);
            if ($dateOuPeriodeChangent) {
                $repas->setDateLimite($this->dateLimiteCalculee($repas));
            }
            $this->entityManager->flush();
        });
    }

    /**
     * Retire un plat proposé ; il disparaît des brouillons qui l'avaient choisi, sans avis (décision de F3.7).
     *
     * @throws PlatNonRetirableException si le plat est choisi dans une commande validée (RG-13)
     */
    public function retirer(Repas $repas, PlatRepas $platPropose): void
    {
        $validees = $this->commandes->compterValideesParPlatPropose($repas)[$platPropose->getId()] ?? 0;
        if ($validees > 0) {
            throw new PlatNonRetirableException($validees);
        }

        $repas->retirerPlatPropose($platPropose);
        $this->entityManager->flush();
    }

    /**
     * F3.7 : supprime un repas, avec ses plats proposés et ses commandes non validées (brouillons et annulées, sans avis :
     * décision de F3.7), en une transaction.
     *
     * @throws RepasNonSupprimableException si le repas a des commandes validées (RG-13 : on le dépublie)
     */
    public function supprimer(Repas $repas): void
    {
        $validees = $this->compterCommandes($repas)['validees'];
        if ($validees > 0) {
            throw new RepasNonSupprimableException($validees);
        }

        $this->entityManager->wrapInTransaction(function () use ($repas): void {
            $this->commandes->supprimerNonValideesDuRepas($repas);
            $this->entityManager->remove($repas);
            $this->entityManager->flush();
        });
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

    /**
     * F3.6 : le repas devient visible des convives (RG-2, RG-3).
     *
     * @throws RepasNonPubliableException si le repas n'a aucun plat
     */
    public function publier(Repas $repas): void
    {
        $repas->publier();
        $this->entityManager->flush();
    }

    /**
     * F3.6 : le repas disparaît aussitôt des écrans des convives, et ses commandes ne peuvent plus être modifiées ni
     * validées, seulement annulées (RG-3, RepasVoter, CommandeVoter). Elles sont conservées, sans avis aux convives, et
     * redeviennent modifiables si le repas est republié (décision de F3.6).
     *
     * @throws DepublicationNonConfirmeeException si le repas a des commandes en cours et que ce n'est pas confirmé
     */
    public function depublier(Repas $repas, bool $confirme): void
    {
        $compte = $this->compterCommandes($repas);
        $commandes = $compte['validees'] + $compte['brouillons'];
        if ($commandes > 0 && !$confirme) {
            throw new DepublicationNonConfirmeeException($commandes);
        }

        $repas->depublier();
        $this->entityManager->flush();
    }

    /**
     * F3.6 : publie, en une écriture, les repas non publiés de la semaine qui commence ce lundi ; ceux qui n'ont aucun
     * plat restent en brouillon et sont signalés. Les repas dont la date limite est passée sont publiés aussi (décision
     * de F3.6). Ceux des jours déjà passés de la semaine en cours sont laissés de côté (revue de F3.6) : la liste des
     * repas ne les montre pas, « Publier la semaine » ne publie que ce que l'administrateur voit.
     */
    public function publierSemaine(\DateTimeImmutable $lundi): PublicationSemaine
    {
        if ('1' !== $lundi->format('N')) {
            throw new \InvalidArgumentException('La semaine commence un lundi.');
        }

        $aujourdhui = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
        $du = max($lundi->format('Y-m-d'), $aujourdhui);

        $publies = [];
        $sansPlat = [];
        foreach ($this->repas->trouverNonPubliesEntre(new \DateTimeImmutable($du), $lundi->modify('+6 days')) as $repas) {
            if ($repas->isPubliable()) {
                $publies[] = $repas->publier();
            } else {
                $sansPlat[] = $repas;
            }
        }
        $this->entityManager->flush();

        return new PublicationSemaine($publies, $sansPlat);
    }

    /**
     * Commandes du repas par statut, annoncées avant de le dépublier (F3.6 : validées et brouillons) ou de le supprimer
     * (F3.7).
     *
     * @return array{validees: int, brouillons: int, annulees: int}
     */
    public function compterCommandes(Repas $repas): array
    {
        return $this->commandes->compterDuRepasParStatut($repas);
    }

    /**
     * RG-13 (F3.7) : plats proposés choisis dans des commandes validées, que la fiche ne permet pas de retirer.
     *
     * @return array<int, int> nombre de commandes validées, par identifiant de plat proposé
     */
    public function platsChoisisDansDesCommandesValidees(Repas $repas): array
    {
        return $this->commandes->compterValideesParPlatPropose($repas);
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
