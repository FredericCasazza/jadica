<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Mot de passe oublié (F2.4) : envoi d'un lien de réinitialisation valable 2 jours et utilisable une fois (RG-16),
 * puis changement du mot de passe. Le jeton n'est jamais enregistré, seule son empreinte (EmpreinteJeton).
 *
 * Rien ne doit révéler si un compte existe : demander() ne dit rien de ce qu'elle a fait.
 */
final readonly class ReinitialisationMotDePasse
{
    /** 32 octets aléatoires, soit 64 caractères hexadécimaux dans le lien. */
    private const int OCTETS_JETON = 32;

    public function __construct(
        private UtilisateurRepository $utilisateurs,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hacheur,
        private Courrier $courrier,
        private UrlGeneratorInterface $routeur,
        private ClockInterface $horloge,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Envoie un lien de réinitialisation au compte actif de cette adresse, s'il existe ; le nouveau lien remplace le
     * précédent. Un compte désactivé ne peut pas se connecter (RG-23) : il ne reçoit rien.
     */
    public function demander(string $email): void
    {
        $utilisateur = $this->utilisateurs->trouverParEmail($email);
        if (null === $utilisateur || !$utilisateur->isActif()) {
            return;
        }

        $jeton = bin2hex(random_bytes(self::OCTETS_JETON));
        $utilisateur->definirJetonReinitialisation($jeton, $this->horloge->now());
        $this->entityManager->flush();

        try {
            $this->courrier->envoyer(
                new Address($utilisateur->getEmail(), $utilisateur->getNomComplet()),
                'email.reinitialisation.sujet',
                'reinitialisation_mot_de_passe',
                [
                    'prenom' => $utilisateur->getPrenom(),
                    'lien' => $this->routeur->generate('mot_de_passe_oublie_nouveau', ['jeton' => $jeton], UrlGeneratorInterface::ABSOLUTE_URL),
                    'expiration' => $utilisateur->getDateExpirationJeton(),
                ],
            );
        } catch (TransportExceptionInterface $exception) {
            // Afficher l'échec révélerait que le compte existe : il est seulement journalisé.
            $this->logger->error('E-mail de réinitialisation du mot de passe non envoyé : {message}', [
                'message' => $exception->getMessage(),
                'utilisateur' => $utilisateur->getId(),
            ]);
        }
    }

    /** Le compte actif dont ce jeton est valide (RG-16 : ni expiré, ni déjà utilisé), sinon null. */
    public function trouverUtilisateur(string $jeton): ?Utilisateur
    {
        $utilisateur = $this->utilisateurs->trouverParJetonReinitialisation($jeton);

        return null !== $utilisateur
            && $utilisateur->isActif()
            && $utilisateur->isJetonReinitialisationValide($jeton, $this->horloge->now())
            ? $utilisateur
            : null;
    }

    /** Enregistre le nouveau mot de passe et rend le lien inutilisable (RG-16), en une seule écriture. */
    public function changerMotDePasse(Utilisateur $utilisateur, string $motDePasse): void
    {
        $utilisateur
            ->setMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse))
            ->consommerJetonReinitialisation();
        $this->entityManager->flush();
    }
}
