<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Exception\CompositionInvalideException;
use App\Exception\LimiteCategorieAtteinteException;
use App\Repository\CommandeRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Composition d'un repas par le client (F4.3) : chaque choix est enregistré aussitôt (décision de F4.3).
 *
 * - Le premier plat choisi crée la commande en brouillon, avec l'établissement du client (RG-6) ; un choix dans une
 *   commande annulée la reprend en brouillon (§8, transition « reprendre ») ; retirer le dernier plat d'un brouillon
 *   le supprime.
 * - RG-7 : une catégorie limitée à un plat le remplace ; au-delà d'une limite supérieure, le choix est refusé.
 * - Une commande validée reste validée et doit rester complète après chaque changement (RG-7, RG-8) : sinon, le
 *   changement est refusé.
 * - Chaque modification passe par le workflow (garde RG-9 et dates).
 *
 * Les droits (RG-3, RG-9, RG-10) sont vérifiés avant, par RepasVoter et CommandeVoter. Le changement est d'abord
 * essayé sur une copie non enregistrée de la commande : un refus ne modifie rien. Le compte du client est verrouillé le
 * temps de la transaction, pour qu'un double clic ne crée pas deux commandes du même repas (RG-5).
 */
final readonly class ReservationRepas
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CommandeRepository $commandes,
        private VerificateurComposition $verificateur,
        private WorkflowInterface $commandeStateMachine,
    ) {
    }

    /**
     * Choisit un plat proposé dans le repas ; dans une catégorie limitée à un plat, il remplace le plat déjà choisi.
     *
     * @throws LimiteCategorieAtteinteException si la limite de la catégorie est déjà atteinte (RG-7)
     * @throws CompositionInvalideException     si la commande validée deviendrait incomplète
     */
    public function choisir(Utilisateur $utilisateur, PlatRepas $platPropose): Commande
    {
        $commande = $this->modifier($utilisateur, $platPropose->getRepas(), true, static function (Commande $commande) use ($platPropose): void {
            $categorie = $platPropose->getPlat()->getCategorie();
            if (null !== $categorie && 1 === $categorie->getLimiteChoix()) {
                foreach ($commande->getPlatsChoisis()->toArray() as $choisi) {
                    if ($choisi !== $platPropose && $choisi->getPlat()->getCategorie() === $categorie) {
                        $commande->retirerPlat($choisi);
                    }
                }
            }
            $commande->choisirPlat($platPropose);
        });

        return $commande ?? throw new \LogicException('Un plat choisi crée toujours la commande.');
    }

    /**
     * Retire un plat choisi ; un brouillon qui n'a plus de plat est supprimé (null).
     *
     * @throws CompositionInvalideException si la commande validée deviendrait incomplète, ou s'il n'y a pas de commande
     */
    public function retirer(Utilisateur $utilisateur, PlatRepas $platPropose): ?Commande
    {
        return $this->modifier($utilisateur, $platPropose->getRepas(), false, static function (Commande $commande) use ($platPropose): void {
            $commande->retirerPlat($platPropose);
        });
    }

    /**
     * Retire les plats choisis d'une catégorie (« Retirer ») ; un brouillon qui n'a plus de plat est supprimé (null).
     *
     * @throws CompositionInvalideException si la commande validée deviendrait incomplète, ou s'il n'y a pas de commande
     */
    public function retirerCategorie(Utilisateur $utilisateur, Repas $repas, CategoriePlat $categorie): ?Commande
    {
        return $this->modifier($utilisateur, $repas, false, static function (Commande $commande) use ($categorie): void {
            foreach ($commande->getPlatsChoisis()->toArray() as $choisi) {
                if ($choisi->getPlat()->getCategorie() === $categorie) {
                    $commande->retirerPlat($choisi);
                }
            }
        });
    }

    /**
     * « Suggestion du chef » (décision de F4.3) : remplace la sélection par la composition suggérée (catégories actives,
     * RG-19), sans les plats qui contiennent un allergène signalé dans le profil (RG-20) : leur catégorie reste vide.
     *
     * @return list<PlatRepas> les plats suggérés écartés pour un allergène
     *
     * @throws CompositionInvalideException si aucun plat suggéré ne peut être retenu, ou si la commande validée deviendrait
     *                                      incomplète
     */
    public function appliquerSuggestion(Utilisateur $utilisateur, Repas $repas): array
    {
        $retenus = [];
        $ecartes = [];
        foreach ($repas->getPlatsProposes() as $platPropose) {
            if ($platPropose->isSuggestionChef() && true === $platPropose->getPlat()->getCategorie()?->isActif()) {
                if ([] === $utilisateur->getAllergenesSignalesDans($platPropose->getPlat())) {
                    $retenus[] = $platPropose;
                } else {
                    $ecartes[] = $platPropose;
                }
            }
        }
        if ([] === $retenus) {
            throw new CompositionInvalideException([new TranslatableMessage('composition.suggestion.inapplicable')]);
        }

        $this->modifier($utilisateur, $repas, true, static function (Commande $commande) use ($retenus): void {
            $commande->getPlatsChoisis()->clear();
            foreach ($retenus as $platPropose) {
                $commande->choisirPlat($platPropose);
            }
        });

        return $ecartes;
    }

    /**
     * « Retirer » un repas du panier (F4.4) : le brouillon est vidé, donc supprimé (comme le dernier plat retiré).
     *
     * @throws CompositionInvalideException s'il n'y a pas de commande
     * @throws \LogicException              si la commande n'est pas un brouillon
     */
    public function retirerDuPanier(Utilisateur $utilisateur, Repas $repas): void
    {
        $commande = $this->modifier($utilisateur, $repas, false, static function (Commande $commande): void {
            $commande->getPlatsChoisis()->clear();
        });
        if (null !== $commande) {
            throw new \LogicException('Seul un brouillon se retire du panier.');
        }
    }

    /**
     * Remarque pour la cuisine (« Ajouter au panier », « Enregistrer les modifications ») ; sa longueur est vérifiée
     * avant (formulaire).
     *
     * @throws CompositionInvalideException s'il n'y a pas encore de commande (aucun plat choisi)
     */
    public function enregistrerRemarque(Utilisateur $utilisateur, Repas $repas, ?string $remarque): Commande
    {
        $commande = $this->modifier($utilisateur, $repas, false, static function (Commande $commande) use ($remarque): void {
            $commande->setRemarque($remarque);
        });

        return $commande ?? throw new \LogicException('Une remarque ne vide pas la commande.');
    }

    /**
     * @param bool                     $creer      le changement peut créer la commande, ou reprendre une commande annulée
     * @param \Closure(Commande): void $changement appliqué d'abord à une copie, puis recopié sur la commande
     */
    private function modifier(Utilisateur $utilisateur, Repas $repas, bool $creer, \Closure $changement): ?Commande
    {
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            $this->entityManager->lock($utilisateur, LockMode::PESSIMISTIC_WRITE);
            $commande = $this->commandes->trouverDeLUtilisateurPour($utilisateur, $repas);
            $reprise = StatutCommande::Annulee === $commande?->getStatut();
            if (!$creer && (null === $commande || $reprise)) {
                throw new CompositionInvalideException([new TranslatableMessage('commande.composition.vide')]);
            }

            $essai = new Commande($utilisateur, $repas);
            if (null !== $commande) {
                $essai->setRemarque($commande->getRemarque());
                if (!$reprise) {
                    foreach ($commande->getPlatsChoisis() as $choisi) {
                        $essai->getPlatsChoisis()->add($choisi);
                    }
                }
            }
            $changement($essai);
            if (StatutCommande::Validee === $commande?->getStatut() && [] !== $manquements = $this->verificateur->verifier($essai)) {
                throw new CompositionInvalideException($manquements);
            }

            if (null === $commande) {
                $commande = $essai;
                $this->entityManager->persist($commande);
            } else {
                $this->commandeStateMachine->apply($commande, $reprise ? 'reprendre' : 'modifier');
                $commande->getPlatsChoisis()->clear();
                foreach ($essai->getPlatsChoisis() as $choisi) {
                    $commande->getPlatsChoisis()->add($choisi);
                }
                $commande->setRemarque($essai->getRemarque());
                if (StatutCommande::Brouillon === $commande->getStatut() && $commande->getPlatsChoisis()->isEmpty()) {
                    $this->entityManager->remove($commande);
                    $commande = null;
                }
            }

            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $erreur) {
            $connexion->rollBack();
            throw $erreur;
        }

        return $commande;
    }
}
