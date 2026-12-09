<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DemandeClient;
use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Exception\DemandeDejaTraiteeException;
use App\Exception\DemandeEnAttenteException;
use App\Exception\EtablissementInactifException;
use App\Repository\DemandeClientRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Demandes client : dépôt par l'utilisateur (RG-14, F2.3 et F2.7), puis traitement par un administrateur (F2.6) :
 * accepter (RG-15) ou refuser avec un motif facultatif, et prévenir l'utilisateur par e-mail.
 *
 * Une demande n'est traitée qu'une fois : elle est relue et verrouillée dans la transaction, si bien que de deux
 * administrateurs qui agissent en même temps, le second est refusé. L'e-mail part après l'enregistrement : un échec
 * d'envoi ne défait pas la décision.
 */
final readonly class DemandesClient
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DemandeClientRepository $demandes,
        private Notificateur $notificateur,
        private Courrier $courrier,
        private UrlGeneratorInterface $routeur,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Dépose une demande pour devenir client de cet établissement (inscription, F2.3 ; nouvelle demande depuis « Mon
     * compte », F2.7) et prévient les administrateurs (§9). L'utilisateur doit déjà être enregistré.
     *
     * @throws DemandeEnAttenteException si l'utilisateur a déjà une demande en attente (RG-14)
     */
    public function deposer(Utilisateur $utilisateur, Etablissement $etablissement): DemandeClient
    {
        // Transaction tenue à la main, comme traiter() : un refus attendu (RG-14) ne doit pas fermer l'EntityManager.
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            // Le compte est verrouillé jusqu'à la fin de la transaction : deux envois simultanés ne créent pas deux
            // demandes en attente.
            $this->entityManager->lock($utilisateur, LockMode::PESSIMISTIC_WRITE);
            if (null !== $this->demandes->trouverEnAttente($utilisateur)) {
                throw new DemandeEnAttenteException();
            }

            $demande = new DemandeClient($utilisateur, $etablissement, $this->horloge->now());
            $this->entityManager->persist($demande);
            $this->notificateur->notifier(
                TypeNotification::NouvelleDemande,
                ['%utilisateur%' => $utilisateur->getNomComplet(), '%etablissement%' => $etablissement->getLibelle()],
                $this->routeur->generate('gestion_demandes'),
            );
            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $exception) {
            $connexion->rollBack();

            throw $exception;
        }

        return $demande;
    }

    /**
     * RG-15 : l'utilisateur devient client de l'établissement demandé.
     *
     * @throws DemandeDejaTraiteeException   si la demande a déjà été acceptée ou refusée
     * @throws EtablissementInactifException si l'établissement demandé a été désactivé entre-temps
     * @throws TransportExceptionInterface   si l'e-mail n'est pas parti : la demande est acceptée
     */
    public function accepter(DemandeClient $demande, Utilisateur $administrateur): void
    {
        $this->traiter($demande, function (DemandeClient $demande) use ($administrateur): void {
            if (!$demande->getEtablissement()->isActif()) {
                throw new EtablissementInactifException($demande->getEtablissement()->getLibelle());
            }
            $demande->accepter($administrateur, $this->horloge->now());
        });

        $this->prevenir($demande, 'email.demande_acceptee.sujet', 'demande_acceptee', [
            'lien' => $this->routeur->generate('accueil', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /**
     * Refuse la demande ; le motif, facultatif, est communiqué à l'utilisateur.
     *
     * @throws DemandeDejaTraiteeException si la demande a déjà été acceptée ou refusée
     * @throws TransportExceptionInterface si l'e-mail n'est pas parti : la demande est refusée
     */
    public function refuser(DemandeClient $demande, Utilisateur $administrateur, ?string $motif): void
    {
        $this->traiter($demande, function (DemandeClient $demande) use ($administrateur, $motif): void {
            $demande->refuser($administrateur, $motif, $this->horloge->now());
        });

        $this->prevenir($demande, 'email.demande_refusee.sujet', 'demande_refusee', [
            'motif' => $demande->getMotifRefus(),
        ]);
    }

    /** @param callable(DemandeClient): void $decision */
    private function traiter(DemandeClient $demande, callable $decision): void
    {
        // Transaction tenue à la main : wrapInTransaction() fermerait l'EntityManager sur un refus attendu (demande déjà
        // traitée, établissement désactivé), qui ne modifie rien.
        $connexion = $this->entityManager->getConnection();
        $connexion->beginTransaction();
        try {
            // Relue en base et verrouillée jusqu'à la fin de la transaction : son statut est celui du moment.
            $this->entityManager->refresh($demande, LockMode::PESSIMISTIC_WRITE);
            if (!$demande->isEnAttente()) {
                throw new DemandeDejaTraiteeException();
            }
            $decision($demande);
            $this->entityManager->flush();
            $connexion->commit();
        } catch (\Throwable $exception) {
            $connexion->rollBack();

            throw $exception;
        }
    }

    /** @param array<string, mixed> $contexte */
    private function prevenir(DemandeClient $demande, string $sujet, string $modele, array $contexte): void
    {
        $utilisateur = $demande->getUtilisateur();
        $this->courrier->envoyer(
            new Address($utilisateur->getEmail(), $utilisateur->getNomComplet()),
            $sujet,
            $modele,
            [
                'prenom' => $utilisateur->getPrenom(),
                'etablissement' => $demande->getEtablissement()->getLibelle(),
                ...$contexte,
            ],
        );
    }
}
