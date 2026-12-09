<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DemandeClient;
use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Exception\DernierAdministrateurException;
use App\Exception\ModificationDeSoiException;
use App\Form\Donnees\FicheUtilisateur;
use App\Repository\DemandeClientRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Gestion des utilisateurs par un administrateur (F2.8) : modification de la fiche d'un compte et suppression.
 *
 * Un administrateur ne peut pas se retirer son rôle administrateur ni se désactiver, ni supprimer son propre compte
 * ici (« Mon compte » s'en charge, F2.7). La session du compte modifié suit les règles de F2.6 : elle est fermée s'il
 * perd un rôle, est désactivé ou change d'adresse, et mise à jour s'il gagne un rôle.
 */
final readonly class GestionUtilisateurs
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DemandeClientRepository $demandes,
        private SuppressionCompte $suppressionCompte,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Applique la fiche au compte. S'il a désormais accès aux menus (un rôle client ou plus et un établissement), sa
     * demande client en attente est acceptée d'office, sans e-mail (décision de l'analyse) : aucune demande ne reste en
     * attente pour un compte qui a déjà l'accès.
     *
     * @return DemandeClient|null la demande acceptée d'office
     *
     * @throws ModificationDeSoiException si l'administrateur se retire son rôle ou se désactive
     */
    public function modifier(Utilisateur $compte, FicheUtilisateur $fiche, Utilisateur $administrateur): ?DemandeClient
    {
        if ($compte === $administrateur && (RoleUtilisateur::Administrateur !== $fiche->role || !$fiche->actif)) {
            throw new ModificationDeSoiException();
        }

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($compte, $fiche, $administrateur): ?DemandeClient {
            $compte
                ->setPrenom(trim($fiche->prenom))
                ->setNom(trim($fiche->nom))
                ->setEmail($fiche->email)
                ->setRolePrincipal($fiche->role)
                ->setEtablissement($fiche->etablissement)
                ->setActif($fiche->actif);

            $demande = $this->accepterDOffice($compte, $administrateur);
            $entityManager->flush();

            return $demande;
        });
    }

    /**
     * Supprime le compte et ses commandes (SuppressionCompte).
     *
     * @return int nombre de commandes supprimées
     *
     * @throws ModificationDeSoiException     si l'administrateur vise son propre compte
     * @throws DernierAdministrateurException si c'est le dernier administrateur actif
     */
    public function supprimer(Utilisateur $compte, Utilisateur $administrateur): int
    {
        if ($compte === $administrateur) {
            throw new ModificationDeSoiException();
        }

        return $this->suppressionCompte->supprimer($compte);
    }

    private function accepterDOffice(Utilisateur $compte, Utilisateur $administrateur): ?DemandeClient
    {
        if (RoleUtilisateur::SansAcces === $compte->getRolePrincipal() || null === $compte->getEtablissement()) {
            return null;
        }

        $demande = $this->demandes->trouverEnAttente($compte);
        if (null === $demande) {
            return null;
        }
        // Relue et verrouillée : un autre administrateur a pu la traiter entre-temps (F2.6).
        $this->entityManager->refresh($demande, LockMode::PESSIMISTIC_WRITE);
        if (!$demande->isEnAttente()) {
            return null;
        }
        $demande->accepterDOffice($administrateur, $this->horloge->now());

        return $demande;
    }
}
