<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Entity\PlatRepas;
use App\Form\Donnees\FiltreCommandes;
use App\Service\ListeCommandes;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Export CSV de la liste des commandes de la gestion (F5.3) : la liste affichée (semaine, recherche, période,
 * établissement, statut ; décision de F5.3), toutes les pages, une ligne par commande, dans l'ordre de la liste.
 *
 * Colonnes : numéro, date, période, établissement de la commande (RG-6), nom, prénom, plats (ordre des catégories),
 * état (« Non validée à temps » pour un brouillon dont la date limite est atteinte, RG-11 ; « Menu retiré »), remarque.
 */
final readonly class ExportCommandes
{
    public function __construct(
        private ListeCommandes $liste,
        private TranslatorInterface $traducteur,
    ) {
    }

    public function csv(FiltreCommandes $filtre, \DateTimeImmutable $lundi): Response
    {
        return Csv::reponse($this->lignes($filtre, $lundi), 'commandes-'.$lundi->format('o-\\SW').'.csv');
    }

    /**
     * @return list<list<string|int|null>>
     */
    public function lignes(FiltreCommandes $filtre, \DateTimeImmutable $lundi): array
    {
        $lignes = [array_map(
            fn (string $colonne): string => $this->traducteur->trans('export.commandes.'.$colonne),
            ['numero', 'date', 'periode', 'etablissement', 'nom', 'prenom', 'plats', 'statut', 'remarque'],
        )];
        foreach ($this->liste->toutes($filtre, $lundi) as $ligne) {
            $commande = $ligne['commande'];
            $repas = $commande->getRepas();
            $statut = $ligne['etat']->trans($this->traducteur);
            if ($ligne['menuRetire']) {
                $statut .= ' · '.$this->traducteur->trans('mes_commandes.menu_retire');
            }
            $lignes[] = [
                $commande->getId(),
                $repas->getDate()?->format('d/m/Y'),
                $repas->getPeriode()?->getLibelle(),
                $commande->getEtablissement()->getLibelle(),
                $commande->getUtilisateur()->getNom(),
                $commande->getUtilisateur()->getPrenom(),
                implode(', ', array_map(static fn (PlatRepas $propose): string => $propose->getPlat()->getLibelle(), $ligne['plats'])),
                $statut,
                $commande->getRemarque(),
            ];
        }

        return $lignes;
    }
}
