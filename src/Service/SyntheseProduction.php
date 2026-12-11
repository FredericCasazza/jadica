<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Form\Donnees\FiltreProduction;
use App\Repository\CommandeRepository;

/**
 * Synthèse de production (F5.2, maquette #gestion-commandes, « Synthèse de production ») : pour un jour, une période ou
 * toutes, un établissement ou tous, un bon de cuisine par période.
 *
 * Seules les commandes **validées** comptent (RG-11). Celles d'un menu retiré (repas dépublié, retiré à l'établissement
 * de la commande, période suspendue) ne sont pas comptées mais signalées (décision de F5.2, point ouvert du §13).
 *
 * Chaque bon : nombre de couverts (une commande = un couvert), quantités par plat, groupées par catégorie (ordre des
 * catégories, puis quantité décroissante), par établissement de la commande (RG-6) et au total ; couverts par
 * établissement ; liste nominative (convive, plats, remarque) triée par nom puis prénom. Les totaux sont calculés sur
 * les mêmes commandes que la liste nominative.
 *
 * @phpstan-type LignePlat array{plat: Plat, total: int, parEtablissement: array<int, int>}
 * @phpstan-type Bon array{
 *     periode: Periode,
 *     couverts: int,
 *     etablissements: list<Etablissement>,
 *     couvertsParEtablissement: array<int, int>,
 *     categories: list<array{categorie: CategoriePlat|null, plats: list<LignePlat>}>,
 *     convives: list<array{commande: Commande, plats: list<PlatRepas>}>,
 * }
 */
final readonly class SyntheseProduction
{
    public function __construct(private CommandeRepository $commandes)
    {
    }

    /**
     * @return array{bons: list<Bon>, couverts: int, retirees: int}
     */
    public function construire(FiltreProduction $filtre, \DateTimeImmutable $jour): array
    {
        $parPeriode = [];
        $periodes = [];
        $retirees = 0;
        $commandes = $this->commandes->trouverValideesPourLaProduction(
            $jour,
            null === $filtre->periode ? null : (int) $filtre->periode,
            null === $filtre->etablissement ? null : (int) $filtre->etablissement,
        );
        foreach ($commandes as $commande) {
            $periode = $commande->getRepas()->getPeriode();
            if (null === $periode || MesCommandes::menuRetire($commande)) {
                ++$retirees;
                continue;
            }
            // Les commandes arrivent triées par période, puis par convive : l'ordre est gardé.
            $periodes[(int) $periode->getId()] = $periode;
            $parPeriode[(int) $periode->getId()][] = $commande;
        }

        $bons = [];
        foreach ($parPeriode as $id => $commandesDeLaPeriode) {
            $bons[] = $this->bon($periodes[$id], $commandesDeLaPeriode);
        }

        return ['bons' => $bons, 'couverts' => array_sum(array_column($bons, 'couverts')), 'retirees' => $retirees];
    }

    /**
     * @param non-empty-list<Commande> $commandes
     *
     * @return Bon
     */
    private function bon(Periode $periode, array $commandes): array
    {
        $etablissements = [];
        $couvertsParEtablissement = [];
        $plats = [];
        $convives = [];
        foreach ($commandes as $commande) {
            $etablissement = $commande->getEtablissement();
            $idEtablissement = (int) $etablissement->getId();
            $etablissements[$idEtablissement] = $etablissement;
            $couvertsParEtablissement[$idEtablissement] = ($couvertsParEtablissement[$idEtablissement] ?? 0) + 1;

            $choisis = Panier::platsDansLOrdre($commande);
            foreach ($choisis as $propose) {
                $plat = $propose->getPlat();
                $ligne = $plats[(int) $plat->getId()] ?? ['plat' => $plat, 'total' => 0, 'parEtablissement' => []];
                ++$ligne['total'];
                $ligne['parEtablissement'][$idEtablissement] = ($ligne['parEtablissement'][$idEtablissement] ?? 0) + 1;
                $plats[(int) $plat->getId()] = $ligne;
            }
            $convives[] = ['commande' => $commande, 'plats' => $choisis];
        }

        $collateur = new \Collator('fr_FR');
        $etablissements = array_values($etablissements);
        usort($etablissements, static fn (Etablissement $a, Etablissement $b): int => (int) $collateur->compare($a->getLibelle(), $b->getLibelle()));

        return [
            'periode' => $periode,
            'couverts' => \count($commandes),
            'etablissements' => $etablissements,
            'couvertsParEtablissement' => $couvertsParEtablissement,
            'categories' => self::parCategorie($plats, $collateur),
            'convives' => $convives,
        ];
    }

    /**
     * Plats groupés par catégorie, dans l'ordre des catégories (RG-19 ; sans catégorie à la fin), puis par quantité
     * décroissante et par intitulé (maquette).
     *
     * @param array<int, LignePlat> $plats
     *
     * @return list<array{categorie: CategoriePlat|null, plats: list<LignePlat>}>
     */
    private static function parCategorie(array $plats, \Collator $collateur): array
    {
        $groupes = [];
        foreach ($plats as $ligne) {
            $categorie = $ligne['plat']->getCategorie();
            $cle = (int) $categorie?->getId();
            $groupes[$cle] ??= ['categorie' => $categorie, 'plats' => []];
            $groupes[$cle]['plats'][] = $ligne;
        }

        $groupes = array_values($groupes);
        usort($groupes, static fn (array $a, array $b): int => match (true) {
            null === $a['categorie'] => null === $b['categorie'] ? 0 : 1,
            null === $b['categorie'] => -1,
            default => CategoriePlat::comparerOrdre($a['categorie'], $b['categorie']),
        });

        return array_map(static function (array $groupe) use ($collateur): array {
            usort($groupe['plats'], static fn (array $a, array $b): int => $b['total'] <=> $a['total']
                ?: (int) $collateur->compare($a['plat']->getLibelle(), $b['plat']->getLibelle()));

            return $groupe;
        }, $groupes);
    }
}
