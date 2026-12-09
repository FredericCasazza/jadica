<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DemandeClient;
use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Inscription d'un visiteur (F2.3) : crée son compte, sans autre rôle que ROLE_UTILISATEUR (RG-22), et sa demande
 * pour devenir client de l'établissement choisi (RG-14, DemandesClient::deposer()), puis prévient les administrateurs
 * (§9). Le tout est enregistré dans une seule transaction : si une étape échoue, rien n'est enregistré.
 */
final readonly class Inscripteur
{
    /** Lien de la notification vers la fiche utilisateur de la gestion (F2.8). */
    public const string LIEN_UTILISATEUR = '/gestion/utilisateurs/%d';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hacheur,
        private Notificateur $notificateur,
        private DemandesClient $demandesClient,
    ) {
    }

    /**
     * @param Utilisateur $utilisateur nouveau compte, avec prénom, nom et e-mail déjà validés
     */
    public function inscrire(Utilisateur $utilisateur, Etablissement $etablissement, string $motDePasse): DemandeClient
    {
        $utilisateur->setRoles([])->setEtablissement(null);
        $utilisateur->setMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse));

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($utilisateur, $etablissement): DemandeClient {
            $entityManager->persist($utilisateur);
            // L'identifiant de l'utilisateur sert au lien de la notification.
            $entityManager->flush();

            $this->notificateur->notifier(
                TypeNotification::NouvelleInscription,
                ['%utilisateur%' => $utilisateur->getNomComplet()],
                \sprintf(self::LIEN_UTILISATEUR, $utilisateur->getId()),
            );

            return $this->demandesClient->deposer($utilisateur, $etablissement);
        });
    }
}
