<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Entity\Utilisateur;
use App\Enum\EtatCommande;
use App\Enum\OngletCommandes;
use App\Kernel;
use App\Repository\CommandeRepository;
use Psr\Clock\ClockInterface;

/**
 * « Mes commandes » du client (F4.5, maquette #client-commandes), heure de Paris : ses commandes seulement (RG-10).
 *
 * - Onglets « À venir », « Passées », « Annulées » avec leurs compteurs ; « À venir » sur une seule page, les autres
 *   paginés (décision de F4.5) ; commandes regroupées par semaine (du lundi au dimanche).
 * - Chaque commande avec son état (EtatCommande : un brouillon dont la date limite est atteinte n'est pas servi, RG-11)
 *   et la mention « Menu retiré » si son repas a été dépublié, retiré à l'établissement de la commande ou si sa période
 *   est suspendue (décision de F4.5 sur le point ouvert de F3.6).
 * - Détail : plats par catégorie, historique des dates ; « Modifiable jusqu'au … » est affiché par le gabarit si
 *   CommandeVoter::MODIFIER l'autorise.
 */
final readonly class MesCommandes
{
    public const int PAR_PAGE = 20;

    /** Période sur laquelle sont comptés les repas servis de l'en-tête (« ces trois dernières semaines »). */
    public const string SERVIS_DEPUIS = '-21 days';

    public function __construct(
        private CommandeRepository $commandes,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{
     *     onglet: OngletCommandes,
     *     compteurs: array{a-venir: int, passees: int, annulees: int},
     *     servis: int,
     *     semaines: list<array{lundi: \DateTimeImmutable, commandes: list<array{commande: Commande, plats: list<PlatRepas>, etat: EtatCommande, menuRetire: bool}>}>,
     *     page: int,
     *     pages: int,
     * }
     */
    public function construire(Utilisateur $utilisateur, OngletCommandes $onglet, int $page = 1): array
    {
        $maintenant = $this->maintenant();
        $compteurs = $this->commandes->compterParOngletDe($utilisateur, $maintenant, $maintenant->setTime(0, 0)->modify(self::SERVIS_DEPUIS));
        $servis = $compteurs['servis'];
        unset($compteurs['servis']);

        if (OngletCommandes::AVenir === $onglet) {
            $page = $pages = 1;
            $commandes = $this->commandes->trouverParOngletDe($utilisateur, $onglet, $maintenant);
        } else {
            $pages = max(1, (int) ceil($compteurs[$onglet->value] / self::PAR_PAGE));
            $page = min(max(1, $page), $pages);
            $commandes = $this->commandes->trouverParOngletDe($utilisateur, $onglet, $maintenant, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE);
        }

        $semaines = [];
        foreach ($commandes as $commande) {
            $lundi = SemaineIso::lundiDe($commande->getRepas()->getDebut());
            $semaines[$lundi->format('Y-m-d')]['lundi'] = $lundi;
            $semaines[$lundi->format('Y-m-d')]['commandes'][] = [
                'commande' => $commande,
                'plats' => Panier::platsDansLOrdre($commande),
                'etat' => EtatCommande::de($commande, $maintenant),
                'menuRetire' => self::menuRetire($commande),
            ];
        }

        return [
            'onglet' => $onglet,
            'compteurs' => $compteurs,
            'servis' => $servis,
            'semaines' => array_values($semaines),
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Détail d'une commande de l'utilisateur ; null si elle n'existe pas ou n'est pas à lui (RG-10).
     *
     * @return array{
     *     commande: Commande,
     *     etat: EtatCommande,
     *     menuRetire: bool,
     *     categories: list<array{categorie: CategoriePlat|null, plats: list<PlatRepas>}>,
     *     historique: list<array{evenement: string, date: \DateTimeImmutable}>,
     * }|null
     */
    public function detail(Utilisateur $utilisateur, int $id): ?array
    {
        $commande = $this->commandes->trouverUneDe($utilisateur, $id);

        return null === $commande ? null : $this->detailDe($commande);
    }

    /**
     * Détail d'une commande déjà chargée avec ses plats et leurs catégories : son état, la mention « Menu retiré », ses
     * plats par catégorie et son historique. Partagé avec le détail de la gestion (F5.1).
     *
     * @return array{
     *     commande: Commande,
     *     etat: EtatCommande,
     *     menuRetire: bool,
     *     categories: list<array{categorie: CategoriePlat|null, plats: list<PlatRepas>}>,
     *     historique: list<array{evenement: string, date: \DateTimeImmutable}>,
     * }
     */
    public function detailDe(Commande $commande): array
    {
        $etat = EtatCommande::de($commande, $this->maintenant());

        $categories = [];
        foreach (Panier::platsDansLOrdre($commande) as $propose) {
            $categorie = $propose->getPlat()->getCategorie();
            $cle = $categorie?->getId() ?? 0;
            $categories[$cle]['categorie'] = $categorie;
            $categories[$cle]['plats'][] = $propose;
        }

        return [
            'commande' => $commande,
            'etat' => $etat,
            'menuRetire' => self::menuRetire($commande),
            'categories' => array_values($categories),
            'historique' => self::historique($commande),
        ];
    }

    /**
     * Le repas de la commande n'est plus proposé à son établissement (RG-6) : dépublié, retiré à cet établissement, ou
     * d'une période suspendue (RG-19).
     */
    public static function menuRetire(Commande $commande): bool
    {
        $repas = $commande->getRepas();

        return !$repas->isPublie()
            || true !== $repas->getPeriode()?->isActif()
            || !$repas->getEtablissements()->contains($commande->getEtablissement());
    }

    /**
     * Dates connues de la commande (création, validation, annulation, dernière modification), dans l'ordre. La dernière
     * modification n'est montrée que si elle est postérieure, à la minute près (précision affichée), aux autres dates :
     * chaque validation ou annulation date aussi la modification.
     *
     * @return list<array{evenement: string, date: \DateTimeImmutable}>
     */
    public static function historique(Commande $commande): array
    {
        $evenements = array_filter([
            'creation' => $commande->getDateCreation(),
            'validation' => $commande->getDateValidation(),
            'annulation' => $commande->getDateAnnulation(),
        ]);
        $modification = $commande->getDateModification();
        $minute = static fn (\DateTimeImmutable $date): string => $date->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('YmdHi');
        if (null !== $modification && [] !== $evenements && $minute($modification) > max(array_map($minute, $evenements))) {
            $evenements['modification'] = $modification;
        }

        $historique = [];
        foreach ($evenements as $evenement => $date) {
            $historique[] = ['evenement' => $evenement, 'date' => $date];
        }
        usort($historique, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $historique;
    }

    private function maintenant(): \DateTimeImmutable
    {
        return $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
    }
}
