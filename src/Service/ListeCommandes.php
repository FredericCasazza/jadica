<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Enum\EtatCommande;
use App\Form\Donnees\FiltreCommandes;
use App\Kernel;
use App\Repository\CommandeRepository;
use Psr\Clock\ClockInterface;

/**
 * Liste des commandes de la gestion (F5.1, maquette #gestion-commandes, « Liste des commandes »), heure de Paris :
 * commandes des repas d'une semaine, filtrées (convive, numéro, plat, période, établissement, statut), 50 par page,
 * sans N+1 ; compteurs par statut pour les onglets ; détail en lecture seule, quel que soit le convive.
 *
 * Chaque commande avec son état (EtatCommande : un brouillon dont la date limite est atteinte n'est pas servi, RG-11) et
 * la mention « Menu retiré » (comme dans « Mes commandes », F4.5).
 */
final readonly class ListeCommandes
{
    public const int PAR_PAGE = 50;

    public function __construct(
        private CommandeRepository $commandes,
        private MesCommandes $mesCommandes,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{
     *     compteurs: array{tous: int, brouillon: int, validee: int, annulee: int},
     *     lignes: list<array{commande: Commande, plats: list<PlatRepas>, etat: EtatCommande, menuRetire: bool}>,
     *     total: int,
     *     page: int,
     *     pages: int,
     * }
     */
    public function construire(FiltreCommandes $filtre, \DateTimeImmutable $lundi, int $page = 1): array
    {
        $parStatut = $this->commandes->compterParStatutPourLaGestion($filtre, $lundi);
        $compteurs = ['tous' => array_sum($parStatut)] + $parStatut;
        $total = $compteurs[null === $filtre->statut ? 'tous' : $filtre->statut->value];
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        $lignes = $total > 0
            ? $this->lignes($this->commandes->rechercherPourLaGestion($filtre, $lundi, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE))
            : [];

        return ['compteurs' => $compteurs, 'lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Toutes les commandes de la semaine selon les filtres, sans pagination (export CSV, F5.3).
     *
     * @return list<array{commande: Commande, plats: list<PlatRepas>, etat: EtatCommande, menuRetire: bool}>
     */
    public function toutes(FiltreCommandes $filtre, \DateTimeImmutable $lundi): array
    {
        return $this->lignes($this->commandes->rechercherToutesPourLaGestion($filtre, $lundi));
    }

    /**
     * @param list<Commande> $commandes
     *
     * @return list<array{commande: Commande, plats: list<PlatRepas>, etat: EtatCommande, menuRetire: bool}>
     */
    private function lignes(array $commandes): array
    {
        $maintenant = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));

        return array_map(static fn (Commande $commande): array => [
            'commande' => $commande,
            'plats' => Panier::platsDansLOrdre($commande),
            'etat' => EtatCommande::de($commande, $maintenant),
            'menuRetire' => MesCommandes::menuRetire($commande),
        ], $commandes);
    }

    /**
     * Détail d'une commande, quel que soit son convive ; null si elle n'existe pas.
     *
     * @return array{
     *     commande: Commande,
     *     etat: EtatCommande,
     *     menuRetire: bool,
     *     categories: list<array{categorie: CategoriePlat|null, plats: list<PlatRepas>}>,
     *     historique: list<array{evenement: string, date: \DateTimeImmutable}>,
     * }|null
     */
    public function detail(int $id): ?array
    {
        $commande = $this->commandes->trouverPourLaGestion($id);

        return null === $commande ? null : $this->mesCommandes->detailDe($commande);
    }
}
