<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Utilisateur;
use App\Exception\DernierAdministrateurException;
use App\Repository\CommandeRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Suppression d'un compte et de ses commandes, par son titulaire (« Mon compte », F2.7) ou par un administrateur
 * (gestion des utilisateurs, F2.8). Le dernier administrateur actif n'est jamais supprimé : plus personne ne pourrait
 * gérer l'application.
 */
final readonly class SuppressionCompte
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UtilisateurRepository $utilisateurs,
        private CommandeRepository $commandes,
    ) {
    }

    public function peutSupprimer(Utilisateur $utilisateur): bool
    {
        return !$utilisateur->isActif()
            || !\in_array(Utilisateur::ROLE_ADMIN, $utilisateur->getRoles(), true)
            || $this->utilisateurs->compterAdministrateursActifs() > 1;
    }

    /**
     * Supprime le compte et ses commandes. Ses demandes et ses notifications partent avec lui (ON DELETE CASCADE) ; les
     * demandes qu'il a traitées et les invitations qu'il a créées sont conservées, sans auteur (ON DELETE SET NULL).
     *
     * @return int nombre de commandes supprimées
     *
     * @throws DernierAdministrateurException si c'est le dernier administrateur actif
     */
    public function supprimer(Utilisateur $utilisateur): int
    {
        if (!$this->peutSupprimer($utilisateur)) {
            throw new DernierAdministrateurException();
        }

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($utilisateur): int {
            $nombre = $this->commandes->supprimerDeLUtilisateur($utilisateur);
            $entityManager->remove($utilisateur);
            $entityManager->flush();

            return $nombre;
        });
    }
}
