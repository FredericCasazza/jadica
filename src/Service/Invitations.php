<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Etablissement;
use App\Entity\Invitation;
use App\Entity\Utilisateur;
use App\Exception\AdresseDejaInscriteException;
use App\Form\Donnees\NouvelleInvitation;
use App\Repository\InvitationRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Invitations (F2.5) : un administrateur invite une personne, qui reçoit un lien valable 7 jours et utilisable une fois
 * (RG-17) ; elle y choisit son mot de passe et son compte est créé avec le rôle et l'établissement prévus. Le jeton
 * n'est jamais enregistré, seule son empreinte (EmpreinteJeton).
 *
 * Une adresse n'a qu'une invitation utilisable : en créer une nouvelle (ou renvoyer) fait expirer les précédentes.
 */
final readonly class Invitations
{
    /** 32 octets aléatoires, soit 64 caractères hexadécimaux dans le lien. */
    private const int OCTETS_JETON = 32;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private InvitationRepository $invitations,
        private UtilisateurRepository $utilisateurs,
        private UserPasswordHasherInterface $hacheur,
        private Courrier $courrier,
        private UrlGeneratorInterface $routeur,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Enregistre l'invitation, fait expirer les précédentes de la même adresse, puis envoie l'e-mail.
     *
     * @throws AdresseDejaInscriteException si un compte existe déjà avec cette adresse
     * @throws TransportExceptionInterface  si l'e-mail n'est pas parti : l'invitation est enregistrée, à renvoyer
     */
    public function inviter(NouvelleInvitation $donnees, Utilisateur $administrateur): Invitation
    {
        return $this->creer($donnees->email, $donnees->prenom, $donnees->nom, $donnees->role, $donnees->etablissement, $administrateur);
    }

    /**
     * Renvoie une invitation qui n'a pas servi : une nouvelle, avec les mêmes informations et un nouveau lien, la
     * remplace (l'ancien lien ne fonctionne plus).
     *
     * @throws \LogicException              si elle a déjà servi
     * @throws AdresseDejaInscriteException si un compte existe désormais avec cette adresse
     * @throws TransportExceptionInterface  si l'e-mail n'est pas parti
     */
    public function renvoyer(Invitation $invitation, Utilisateur $administrateur): Invitation
    {
        if (null !== $invitation->getDateUtilisation()) {
            throw new \LogicException('Cette invitation a déjà servi.');
        }

        return $this->creer($invitation->getEmail(), $invitation->getPrenom(), $invitation->getNom(), $invitation->getRole(), $invitation->getEtablissement(), $administrateur);
    }

    /** RG-17 : l'invitation de ce jeton si elle est encore utilisable (ni expirée, ni remplacée, ni utilisée), sinon null. */
    public function trouverUtilisable(string $jeton): ?Invitation
    {
        $invitation = $this->invitations->trouverParJeton($jeton);

        return null !== $invitation && $invitation->isUtilisable($this->horloge->now())
            ? $invitation
            : null;
    }

    public function isAdresseInscrite(Invitation $invitation): bool
    {
        return null !== $this->utilisateurs->trouverParEmail($invitation->getEmail());
    }

    /**
     * Crée le compte de la personne invitée, avec le rôle et l'établissement prévus, et rend l'invitation inutilisable
     * (RG-17), en une seule transaction.
     *
     * @throws \LogicException              si l'invitation a expiré ou déjà servi
     * @throws AdresseDejaInscriteException si un compte a été créé entre-temps avec cette adresse
     */
    public function accepter(Invitation $invitation, string $motDePasse): Utilisateur
    {
        if ($this->isAdresseInscrite($invitation)) {
            throw new AdresseDejaInscriteException($invitation->getEmail());
        }

        $maintenant = $this->horloge->now();
        $invitation->marquerUtilisee($maintenant);

        $utilisateur = (new Utilisateur())
            ->setEmail($invitation->getEmail())
            ->setPrenom($invitation->getPrenom())
            ->setNom($invitation->getNom())
            ->setRoles([$invitation->getRole()])
            ->setEtablissement($invitation->getEtablissement());
        $utilisateur->setMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse));

        $this->entityManager->wrapInTransaction(static function (EntityManagerInterface $entityManager) use ($utilisateur): void {
            $entityManager->persist($utilisateur);
            $entityManager->flush();
        });

        return $utilisateur;
    }

    private function creer(string $email, string $prenom, string $nom, string $role, ?Etablissement $etablissement, Utilisateur $administrateur): Invitation
    {
        if (null !== $this->utilisateurs->trouverParEmail($email)) {
            throw new AdresseDejaInscriteException(mb_strtolower(trim($email)));
        }

        $maintenant = $this->horloge->now();
        $jeton = bin2hex(random_bytes(self::OCTETS_JETON));
        $invitation = new Invitation($email, $prenom, $nom, $role, $etablissement, $administrateur, $jeton, $maintenant);

        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($invitation, $maintenant): void {
            foreach ($this->invitations->trouverNonUtilisees($invitation->getEmail()) as $precedente) {
                $precedente->remplacer($maintenant);
            }
            $entityManager->persist($invitation);
            $entityManager->flush();
        });

        // Envoyé après l'enregistrement : un échec ne perd pas l'invitation, que l'administrateur peut renvoyer.
        $this->courrier->envoyer(
            new Address($invitation->getEmail(), $invitation->getNomComplet()),
            'email.invitation.sujet',
            'invitation',
            [
                'prenom' => $invitation->getPrenom(),
                'administrateur' => $administrateur->getNomComplet(),
                'role' => 'role.'.self::cleRole($role),
                'etablissement' => $etablissement?->getLibelle(),
                'lien' => $this->routeur->generate('invitation', ['jeton' => $jeton], UrlGeneratorInterface::ABSOLUTE_URL),
                'expiration' => $invitation->getDateExpiration(),
            ],
        );

        return $invitation;
    }

    /** Clé de traduction d'un rôle (role.client, role.chef, role.admin). */
    private static function cleRole(string $role): string
    {
        return strtolower(substr($role, \strlen('ROLE_')));
    }
}
