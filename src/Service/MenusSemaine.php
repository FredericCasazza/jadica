<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Allergene;
use App\Entity\CategoriePlat;
use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Kernel;
use App\Repository\CommandeRepository;
use App\Repository\PeriodeRepository;
use App\Repository\PlatRepository;
use App\Repository\RepasRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Menus de la semaine du client (F4.2, maquette #client-menus), heure de Paris : pour une période, les 7 jours de la
 * semaine avec leur état (EtatCreneau, F4.1) et l'action proposée, les plats par catégorie et par jour, les allergènes
 * du profil présents dans chaque plat (RG-20).
 *
 * Seuls les repas publiés (RG-2) des périodes actives (RG-19, revue de F4.1), servis à l'établissement du client (RG-3,
 * D-2), et les catégories actives, dans l'ordre de leur position (RG-19). Cinq requêtes au plus, sans N+1 : repas de la
 * semaine, périodes actives, commandes du client, allergènes du profil et des plats (seulement s'il en a signalé),
 * semaine suivante. L'appelant vérifie que l'utilisateur est un client validé (RepasVoter::CONSULTER).
 */
final readonly class MenusSemaine
{
    public function __construct(
        private RepasRepository $repas,
        private PeriodeRepository $periodes,
        private CommandeRepository $commandes,
        private PlatRepository $plats,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * $periode : identifiant de la période demandée ; inconnue, suspendue ou absente : la première période active qui a
     * un menu dans la semaine, sinon la première période active.
     *
     * @return array{
     *     maintenant: \DateTimeImmutable,
     *     lundi: \DateTimeImmutable,
     *     ecart: int,
     *     suivante: bool,
     *     periodes: list<Periode>,
     *     periode: Periode|null,
     *     jours: list<array{date: \DateTimeImmutable, aujourdhui: bool, repas: Repas|null, etat: EtatCreneau, action: 'composer'|'modifier'|'voir'|null}>,
     *     categories: list<array{categorie: CategoriePlat, plats: list<list<PlatRepas>>}>,
     *     alertes: array<int, list<Allergene>>,
     *     allergenesSignales: list<Allergene>,
     *     vide: bool,
     * }
     */
    public function construire(Utilisateur $utilisateur, \DateTimeImmutable $lundi, ?int $periode = null): array
    {
        if ('1' !== $lundi->format('N')) {
            throw new \InvalidArgumentException('La semaine commence un lundi.');
        }
        $etablissement = $utilisateur->getEtablissement() ?? throw new \LogicException('Le client n\'a pas d\'établissement.');
        $maintenant = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $dimanche = $lundi->modify('+6 days');

        /** @var list<Periode> $periodes */
        $periodes = $this->periodes->requeteActives()->getQuery()->getResult();
        $repasParPeriode = [];
        foreach ($this->repas->trouverSemaine($lundi, $etablissement, publies: true) as $unRepas) {
            $date = $unRepas->getDate() ?? throw new \LogicException('Repas sans date.');
            $repasParPeriode[(int) $unRepas->getPeriode()?->getId()][$date->format('Y-m-d')] = $unRepas;
        }
        $choisie = self::choisirPeriode($periodes, $repasParPeriode, $periode);
        $repasDeLaPeriode = null === $choisie ? [] : ($repasParPeriode[(int) $choisie->getId()] ?? []);

        $commandeParRepas = [];
        if ([] !== $repasDeLaPeriode) {
            foreach ($this->commandes->trouverDeLUtilisateurEntre($utilisateur, $lundi, $dimanche) as $commande) {
                $commandeParRepas[(int) $commande->getRepas()->getId()] = $commande;
            }
        }

        $jours = [];
        for ($jour = $lundi; $jour <= $dimanche; $jour = $jour->modify('+1 day')) {
            $unRepas = $repasDeLaPeriode[$jour->format('Y-m-d')] ?? null;
            $commande = null === $unRepas ? null : ($commandeParRepas[(int) $unRepas->getId()] ?? null);
            $etat = EtatCreneau::determiner($unRepas, $commande, $maintenant);
            $jours[] = [
                'date' => $jour,
                'aujourdhui' => $jour->format('Y-m-d') === $maintenant->format('Y-m-d'),
                'repas' => $unRepas,
                'etat' => $etat,
                'action' => null === $unRepas ? null : self::action($etat, $unRepas, $maintenant),
            ];
        }

        $categories = self::categories(array_column($jours, 'repas'));
        $allergenesSignales = array_values($utilisateur->getAllergenesASignaler()->toArray());
        $ordre = new \Collator('fr');
        usort($allergenesSignales, static fn (Allergene $a, Allergene $b): int => (int) $ordre->compare($a->getLibelle(), $b->getLibelle()));

        return [
            'maintenant' => $maintenant,
            'lundi' => $lundi,
            'ecart' => SemaineIso::ecart($lundi, $maintenant),
            'suivante' => $this->repas->existePublieApres($etablissement, $dimanche),
            'periodes' => $periodes,
            'periode' => $choisie,
            'jours' => $jours,
            'categories' => $categories,
            'alertes' => [] === $allergenesSignales ? [] : $this->alertes($utilisateur, $categories),
            'allergenesSignales' => $allergenesSignales,
            'vide' => [] === $repasDeLaPeriode,
        ];
    }

    /**
     * Action proposée pour un jour qui a un menu : composer le repas (à commander), modifier la commande (brouillon, ou
     * validée avant la date limite, RG-9), sinon la voir.
     *
     * @return 'composer'|'modifier'|'voir'
     */
    public static function action(EtatCreneau $etat, Repas $repas, \DateTimeImmutable $maintenant): string
    {
        return match ($etat) {
            EtatCreneau::ACommander => 'composer',
            EtatCreneau::Brouillon => 'modifier',
            EtatCreneau::Commande => $repas->isDateLimiteAtteinte($maintenant) ? 'voir' : 'modifier',
            default => 'voir',
        };
    }

    /**
     * @param list<Periode>                    $periodes        actives, dans l'ordre d'affichage
     * @param array<int, array<string, Repas>> $repasParPeriode
     */
    private static function choisirPeriode(array $periodes, array $repasParPeriode, ?int $demandee): ?Periode
    {
        foreach ($periodes as $periode) {
            if ($periode->getId() === $demandee) {
                return $periode;
            }
        }
        foreach ($periodes as $periode) {
            if (isset($repasParPeriode[(int) $periode->getId()])) {
                return $periode;
            }
        }

        return $periodes[0] ?? null;
    }

    /**
     * Lignes de la grille : les catégories actives qui ont au moins un plat dans la semaine (RG-19), dans l'ordre de leur
     * position ; pour chacune, les plats proposés de chaque jour, dans leur ordre.
     *
     * @param list<Repas|null> $repasParJour
     *
     * @return list<array{categorie: CategoriePlat, plats: list<list<PlatRepas>>}>
     */
    private static function categories(array $repasParJour): array
    {
        $categories = [];
        foreach ($repasParJour as $unRepas) {
            foreach ($unRepas?->getPlatsProposes() ?? [] as $propose) {
                $categorie = $propose->getPlat()->getCategorie();
                if ($categorie instanceof CategoriePlat && $categorie->isActif()) {
                    $categories[(int) $categorie->getId()] = $categorie;
                }
            }
        }
        usort($categories, CategoriePlat::comparerOrdre(...));

        return array_map(static fn (CategoriePlat $categorie): array => [
            'categorie' => $categorie,
            'plats' => array_map(static fn (?Repas $unRepas): array => $unRepas?->getPlatsProposesDeCategorie($categorie) ?? [], $repasParJour),
        ], $categories);
    }

    /**
     * RG-20 : pour chaque plat affiché qui contient un allergène signalé dans le profil, ces allergènes (identifiant du
     * plat => allergènes). Les allergènes des plats sont chargés en une requête.
     *
     * @param list<array{categorie: CategoriePlat, plats: list<list<PlatRepas>>}> $categories
     *
     * @return array<int, list<Allergene>>
     */
    private function alertes(Utilisateur $utilisateur, array $categories): array
    {
        $plats = [];
        foreach ($categories as $ligne) {
            foreach ($ligne['plats'] as $proposes) {
                foreach ($proposes as $propose) {
                    $plats[(int) $propose->getPlat()->getId()] = $propose->getPlat();
                }
            }
        }
        $this->plats->chargerAllergenes(array_values($plats));

        return array_filter(array_map($utilisateur->getAllergenesSignalesDans(...), $plats), static fn (array $allergenes): bool => [] !== $allergenes);
    }
}
