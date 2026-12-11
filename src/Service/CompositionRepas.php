<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Allergene;
use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Enum\StatutCommande;
use App\Kernel;
use App\Repository\CommandeRepository;
use App\Repository\PlatRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Page de composition d'un repas (F4.3, maquette #client-jour), heure de Paris : bandeau des jours de la semaine pour
 * la période (repris des menus, MenusSemaine), repas publié du jour pour l'établissement du client (RG-3, D-2), sa
 * commande, ses catégories actives (RG-19) dans l'ordre de leur position, chaque plat proposé (choisi, désactivé par la
 * limite de sa catégorie, allergènes signalés : RG-20) et le plateau.
 *
 * Sans N+1 : la semaine en une requête (plats et catégories compris), la commande et ses plats choisis, les allergènes
 * des plats du jour. L'appelant vérifie que l'utilisateur est un client validé (RepasVoter::CONSULTER) et que la
 * période est active.
 */
final readonly class CompositionRepas
{
    /** Délai sous lequel l'alerte « Clôture dans … » s'affiche (F4.3). */
    public const string CLOTURE_PROCHE = '+24 hours';

    public function __construct(
        private MenusSemaine $menus,
        private CommandeRepository $commandes,
        private PlatRepository $plats,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @param \DateTimeImmutable $date le jour, à minuit (heure de Paris)
     *
     * @return array{
     *     maintenant: \DateTimeImmutable,
     *     date: \DateTimeImmutable,
     *     lundi: \DateTimeImmutable,
     *     ecart: int,
     *     suivante: bool,
     *     periodes: list<Periode>,
     *     periode: Periode,
     *     jours: list<array{date: \DateTimeImmutable, aujourdhui: bool, repas: Repas|null, etat: EtatCreneau, action: 'composer'|'modifier'|'voir'|null}>,
     *     repas: Repas|null,
     *     etat: EtatCreneau,
     *     commande: Commande|null,
     *     annulee: bool,
     *     categories: list<array{categorie: CategoriePlat, choisis: int, plats: list<array{propose: PlatRepas, choisi: bool, desactive: bool, signales: list<Allergene>}>}>,
     *     plateau: list<array{categorie: CategoriePlat, plats: list<PlatRepas>}>,
     *     calories: int|null,
     *     suggestion: bool,
     *     clotureProche: bool,
     * }
     */
    public function construire(Utilisateur $utilisateur, \DateTimeImmutable $date, Periode $periode): array
    {
        $maintenant = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $semaine = $this->menus->construire($utilisateur, SemaineIso::lundiDe($date), $periode->getId());

        $jour = null;
        foreach ($semaine['jours'] as $unJour) {
            if ($unJour['date']->format('Y-m-d') === $date->format('Y-m-d')) {
                $jour = $unJour;
            }
        }
        $jour ?? throw new \LogicException('Le jour appartient à sa semaine.');
        $repas = $jour['repas'];

        $commande = null === $repas ? null : $this->commandes->trouverDeLUtilisateurPour($utilisateur, $repas);
        $annulee = StatutCommande::Annulee === $commande?->getStatut();
        $choisis = null === $commande || $annulee ? [] : $commande->getPlatsChoisis()->toArray();

        $categories = [];
        $plateau = [];
        $calories = null;
        if (null !== $repas) {
            $this->plats->chargerAllergenes(array_map(static fn (PlatRepas $p) => $p->getPlat(), $repas->getPlatsProposes()->toArray()));
            foreach (self::categoriesActives($repas) as $categorie) {
                $proposes = $repas->getPlatsProposesDeCategorie($categorie);
                $choisisDeLaCategorie = array_values(array_filter($proposes, static fn (PlatRepas $p): bool => \in_array($p, $choisis, true)));
                $limiteAtteinte = $categorie->getLimiteChoix() > 1 && \count($choisisDeLaCategorie) >= $categorie->getLimiteChoix();
                $categories[] = [
                    'categorie' => $categorie,
                    'choisis' => \count($choisisDeLaCategorie),
                    'plats' => array_map(static fn (PlatRepas $propose): array => [
                        'propose' => $propose,
                        'choisi' => \in_array($propose, $choisisDeLaCategorie, true),
                        'desactive' => $limiteAtteinte && !\in_array($propose, $choisisDeLaCategorie, true),
                        'signales' => $utilisateur->getAllergenesSignalesDans($propose->getPlat()),
                    ], $proposes),
                ];
                if ([] !== $choisisDeLaCategorie || $categorie->isObligatoire()) {
                    $plateau[] = ['categorie' => $categorie, 'plats' => $choisisDeLaCategorie];
                }
                foreach ($choisisDeLaCategorie as $choisi) {
                    if (null !== $choisi->getPlat()->getCalories()) {
                        $calories = ($calories ?? 0) + $choisi->getPlat()->getCalories();
                    }
                }
            }
        }

        $dateLimite = $repas?->getDateLimite();

        return [
            'maintenant' => $maintenant,
            'date' => $date,
            'lundi' => $semaine['lundi'],
            'ecart' => $semaine['ecart'],
            'suivante' => $semaine['suivante'],
            'periodes' => $semaine['periodes'],
            'periode' => $periode,
            'jours' => $semaine['jours'],
            'repas' => $repas,
            'etat' => $jour['etat'],
            'commande' => $annulee ? null : $commande,
            'annulee' => $annulee,
            'categories' => $categories,
            'plateau' => $plateau,
            'calories' => $calories,
            'suggestion' => null !== $repas && self::aUneSuggestion($repas),
            'clotureProche' => null !== $dateLimite && $maintenant < $dateLimite && $dateLimite <= $maintenant->modify(self::CLOTURE_PROCHE),
        ];
    }

    /**
     * Catégories actives des plats proposés (RG-19), dans l'ordre de la composition.
     *
     * @return list<CategoriePlat>
     */
    private static function categoriesActives(Repas $repas): array
    {
        $categories = [];
        foreach ($repas->getPlatsProposes() as $propose) {
            $categorie = $propose->getPlat()->getCategorie();
            if (null !== $categorie && $categorie->isActif()) {
                $categories[(int) $categorie->getId()] = $categorie;
            }
        }
        $categories = array_values($categories);
        usort($categories, CategoriePlat::comparerOrdre(...));

        return $categories;
    }

    /** Le repas a-t-il une composition suggérée par le chef, dans une catégorie active ? */
    private static function aUneSuggestion(Repas $repas): bool
    {
        foreach ($repas->getPlatsProposes() as $propose) {
            if ($propose->isSuggestionChef() && true === $propose->getPlat()->getCategorie()?->isActif()) {
                return true;
            }
        }

        return false;
    }
}
