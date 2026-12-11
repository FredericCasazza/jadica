<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Entity\Utilisateur;
use App\Repository\CommandeRepository;
use App\Security\Voter\CommandeVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Panier du client (F4.4, maquette #client-panier) : ses brouillons dont le repas n'a pas encore commencé.
 *
 * - « À valider » : les brouillons encore validables (CommandeVoter::VALIDER : RG-3, RG-9, RG-10 ; période active,
 *   RG-19), avec ce qu'il reste à compléter (RG-7, RG-8) et l'alerte de clôture proche.
 * - « Non validés à temps » (décision de F4.4) : les autres (date limite atteinte, repas dépublié ou retiré à
 *   l'établissement, période suspendue). Ils ne seront pas servis (RG-11), ne se retirent plus (RG-9) et ne bloquent
 *   pas la validation des autres.
 *
 * Les droits sont ceux de l'utilisateur connecté, qui est le propriétaire des brouillons.
 */
final readonly class Panier
{
    public function __construct(
        private CommandeRepository $commandes,
        private VerificateurComposition $verificateur,
        private AuthorizationCheckerInterface $autorisations,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{
     *     commandes: list<array{commande: Commande, plats: list<PlatRepas>, manquements: list<TranslatableMessage>, clotureProche: bool}>,
     *     nonValidees: list<array{commande: Commande, plats: list<PlatRepas>}>,
     *     complet: bool,
     * }
     */
    public function construire(Utilisateur $utilisateur): array
    {
        $maintenant = $this->horloge->now();
        $commandes = [];
        $nonValidees = [];
        foreach ($this->commandes->trouverBrouillonsDe($utilisateur, $maintenant) as $commande) {
            if (!$this->estValidable($commande)) {
                $nonValidees[] = ['commande' => $commande, 'plats' => self::platsDansLOrdre($commande)];
                continue;
            }
            $dateLimite = $commande->getRepas()->getDateLimite();
            $commandes[] = [
                'commande' => $commande,
                'plats' => self::platsDansLOrdre($commande),
                'manquements' => $this->verificateur->verifier($commande),
                'clotureProche' => null !== $dateLimite && $dateLimite <= $maintenant->modify(CompositionRepas::CLOTURE_PROCHE),
            ];
        }

        return [
            'commandes' => $commandes,
            'nonValidees' => $nonValidees,
            'complet' => [] !== $commandes && [] === array_merge(...array_column($commandes, 'manquements')),
        ];
    }

    /** Le brouillon peut-il encore être validé par l'utilisateur connecté ? */
    public function estValidable(Commande $commande): bool
    {
        return true === $commande->getRepas()->getPeriode()?->isActif()
            && $this->autorisations->isGranted(CommandeVoter::VALIDER, $commande);
    }

    /**
     * Plats choisis dans l'ordre des catégories (RG-19), puis de leur position dans la catégorie.
     *
     * @return list<PlatRepas>
     */
    public static function platsDansLOrdre(Commande $commande): array
    {
        $plats = $commande->getPlatsChoisis()->toArray();
        usort($plats, static function (PlatRepas $a, PlatRepas $b): int {
            $categorieA = $a->getPlat()->getCategorie();
            $categorieB = $b->getPlat()->getCategorie();
            if ($categorieA !== $categorieB && null !== $categorieA && null !== $categorieB) {
                return CategoriePlat::comparerOrdre($categorieA, $categorieB);
            }

            return $a->getPosition() <=> $b->getPosition();
        });

        return $plats;
    }
}
