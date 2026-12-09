<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DemandeClient;
use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Inscription d'un visiteur (F2.3) : crée son compte, sans autre rôle que ROLE_UTILISATEUR (RG-22), et sa demande
 * pour devenir client de l'établissement choisi (RG-14), puis prévient les administrateurs (§9). Le tout est enregistré
 * dans une seule transaction : si une étape échoue, rien n'est enregistré.
 */
final readonly class Inscripteur
{
    /** Liens des notifications vers les pages de gestion à venir : la fiche utilisateur (F2.8) et les demandes (F2.6). */
    public const string LIEN_UTILISATEUR = '/gestion/utilisateurs/%d';
    public const string LIEN_DEMANDES = '/gestion/demandes';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hacheur,
        private Notificateur $notificateur,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @param Utilisateur $utilisateur nouveau compte, avec prénom, nom et e-mail déjà validés
     */
    public function inscrire(Utilisateur $utilisateur, Etablissement $etablissement, string $motDePasse): DemandeClient
    {
        $utilisateur->setRoles([])->setEtablissement(null);
        $utilisateur->setMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse));
        $demande = new DemandeClient($utilisateur, $etablissement, $this->horloge->now());

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($utilisateur, $demande): DemandeClient {
            $entityManager->persist($utilisateur);
            $entityManager->persist($demande);
            // L'identifiant de l'utilisateur sert au lien de la notification.
            $entityManager->flush();

            $nomComplet = $utilisateur->getNomComplet();
            $this->notificateur->notifier(
                TypeNotification::NouvelleInscription,
                ['%utilisateur%' => $nomComplet],
                \sprintf(self::LIEN_UTILISATEUR, $utilisateur->getId()),
            );
            $this->notificateur->notifier(
                TypeNotification::NouvelleDemande,
                ['%utilisateur%' => $nomComplet, '%etablissement%' => $demande->getEtablissement()->getLibelle()],
                self::LIEN_DEMANDES,
            );
            $entityManager->flush();

            return $demande;
        });
    }
}
