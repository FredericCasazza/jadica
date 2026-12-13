<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Utilisateur;
use App\Exception\DernierAdministrateurException;
use App\Repository\InvitationRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Purge des comptes inactifs (F6.4), lancée chaque nuit (PurgerComptesCommand) :
 *
 *  - un compte actif sans connexion (ou, jamais connecté, créé) depuis la durée d'inactivité moins le préavis reçoit un
 *    seul e-mail d'avertissement ; la date d'avertissement n'est enregistrée que si l'e-mail est parti (sinon il est
 *    retenté le lendemain) ;
 *  - un compte averti depuis le préavis et qui ne s'est pas reconnecté (une connexion vide la date d'avertissement)
 *    est supprimé comme par son titulaire (SuppressionCompte : ses commandes avec lui), puis reçoit un e-mail de
 *    confirmation ;
 *  - le dernier administrateur actif n'est ni averti ni supprimé (un avertissement déjà reçu est annulé) ; les comptes
 *    désactivés ne sont pas concernés (les désactiver annule leur avertissement) ;
 *  - les invitations, utilisées ou non, expirées depuis la durée de conservation des commandes sont supprimées
 *    (0 : jamais).
 *
 * Décisions du responsable du projet à l'analyse de F6.4.
 */
final readonly class PurgeComptesInactifs
{
    /**
     * @param int $dureeInactivite              en jours (paramètre duree_inactivite_comptes)
     * @param int $preavis                      en jours (paramètre preavis_suppression_comptes)
     * @param int $dureeConservationInvitations en jours (paramètre duree_conservation_commandes) ; 0 : jamais
     */
    public function __construct(
        private UtilisateurRepository $utilisateurs,
        private InvitationRepository $invitations,
        private SuppressionCompte $suppressionCompte,
        private EntityManagerInterface $entityManager,
        private Courrier $courrier,
        private UrlGeneratorInterface $routeur,
        private ClockInterface $horloge,
        private LoggerInterface $logger,
        #[Autowire('%duree_inactivite_comptes%')]
        private int $dureeInactivite,
        #[Autowire('%preavis_suppression_comptes%')]
        private int $preavis,
        #[Autowire('%duree_conservation_commandes%')]
        private int $dureeConservationInvitations,
    ) {
        if ($preavis < 1 || $dureeInactivite <= $preavis) {
            throw new \InvalidArgumentException(\sprintf('Le préavis (%d jours) doit être d\'au moins un jour et plus court que la durée d\'inactivité (%d jours).', $preavis, $dureeInactivite));
        }
        if ($dureeConservationInvitations < 0) {
            throw new \InvalidArgumentException(\sprintf('La durée de conservation des invitations doit être positive ou nulle (%d jours).', $dureeConservationInvitations));
        }
    }

    public function getDureeInactivite(): int
    {
        return $this->dureeInactivite;
    }

    public function getPreavis(): int
    {
        return $this->preavis;
    }

    /** Ce que la purge ferait, sans rien modifier ni envoyer (option --simulation). */
    public function simuler(): BilanPurgeComptes
    {
        return $this->executer(true);
    }

    public function purger(): BilanPurgeComptes
    {
        return $this->executer(false);
    }

    private function executer(bool $simulation): BilanPurgeComptes
    {
        $maintenant = $this->horloge->now();
        $administrateursActifs = $this->utilisateurs->compterAdministrateursActifs();
        $supprimes = $avertis = $epargnes = $echecs = 0;
        /** @var array<int, true> $epargnesALaSuppression comptés une seule fois, sans être avertis de nouveau ce jour */
        $epargnesALaSuppression = [];

        // Suppressions d'abord : le décompte des administrateurs restants vaut ensuite pour les avertissements.
        foreach ($this->utilisateurs->trouverInactifsASupprimer($this->joursAvant($maintenant, $this->preavis)) as $utilisateur) {
            if (!$this->peutPartir($utilisateur, $administrateursActifs)) {
                $this->epargner($utilisateur, $simulation, $epargnesALaSuppression);
                ++$epargnes;
                continue;
            }
            if ($simulation) {
                ++$supprimes;
                continue;
            }

            $destinataire = new Address($utilisateur->getEmail(), $utilisateur->getNomComplet());
            $prenom = $utilisateur->getPrenom();
            try {
                $this->suppressionCompte->supprimer($utilisateur);
            } catch (DernierAdministrateurException) {
                $this->epargner($utilisateur, $simulation, $epargnesALaSuppression);
                ++$epargnes;
                continue;
            }
            ++$supprimes;

            if (!$this->envoyer($destinataire, 'email.compte_supprime.sujet', 'compte_supprime', ['prenom' => $prenom])) {
                ++$echecs;
            }
        }

        $echeance = $this->joursApres($maintenant, $this->preavis);
        foreach ($this->utilisateurs->trouverInactifsAAvertir($this->joursAvant($maintenant, $this->dureeInactivite - $this->preavis)) as $utilisateur) {
            if (isset($epargnesALaSuppression[$utilisateur->getId()])) {
                continue;
            }
            if ($this->estAdministrateur($utilisateur) && $administrateursActifs <= 1) {
                ++$epargnes;
                continue;
            }
            if ($simulation) {
                ++$avertis;
                continue;
            }

            $envoye = $this->envoyer(
                new Address($utilisateur->getEmail(), $utilisateur->getNomComplet()),
                'email.compte_inactif.sujet',
                'compte_inactif',
                [
                    'prenom' => $utilisateur->getPrenom(),
                    'echeance' => $echeance,
                    'lien' => $this->routeur->generate('connexion', [], UrlGeneratorInterface::ABSOLUTE_URL),
                ],
            );
            if (!$envoye) {
                ++$echecs;
                continue;
            }
            $utilisateur->avertirDeLInactivite($maintenant);
            $this->entityManager->flush();
            ++$avertis;
        }

        return new BilanPurgeComptes($avertis, $supprimes, $epargnes, $echecs, $this->purgerInvitations($maintenant, $simulation));
    }

    /**
     * Le compte peut-il être supprimé, compte tenu des administrateurs actifs restants (décomptés à chaque
     * administrateur retenu, pour que la simulation dise la même chose que la purge) ?
     */
    private function peutPartir(Utilisateur $utilisateur, int &$administrateursActifs): bool
    {
        if (!$this->estAdministrateur($utilisateur)) {
            return true;
        }
        if ($administrateursActifs <= 1) {
            return false;
        }
        --$administrateursActifs;

        return true;
    }

    /**
     * Le dernier administrateur actif, averti quand il en restait un autre, n'est pas supprimé : son avertissement est
     * annulé, pour qu'il ne soit jamais supprimé sans un nouveau préavis le jour où un autre administrateur arrive.
     *
     * @param array<int, true> $epargnes
     */
    private function epargner(Utilisateur $utilisateur, bool $simulation, array &$epargnes): void
    {
        $epargnes[(int) $utilisateur->getId()] = true;
        if ($simulation) {
            return;
        }
        $utilisateur->annulerAvertissementInactivite();
        $this->entityManager->flush();
    }

    private function estAdministrateur(Utilisateur $utilisateur): bool
    {
        return \in_array(Utilisateur::ROLE_ADMIN, $utilisateur->getRoles(), true);
    }

    private function purgerInvitations(\DateTimeImmutable $maintenant, bool $simulation): int
    {
        if (0 === $this->dureeConservationInvitations) {
            return 0;
        }
        $instant = $this->joursAvant($maintenant, $this->dureeConservationInvitations);

        return $simulation
            ? $this->invitations->compterExpireesAvant($instant)
            : $this->invitations->supprimerExpireesAvant($instant);
    }

    /** @param array<string, mixed> $contexte */
    private function envoyer(Address $destinataire, string $sujet, string $modele, array $contexte): bool
    {
        try {
            $this->courrier->envoyer($destinataire, $sujet, $modele, $contexte);
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error('E-mail de purge des comptes inactifs non envoyé ({modele}) : {message}', ['modele' => $modele, 'message' => $erreur->getMessage()]);

            return false;
        }

        return true;
    }

    private function joursAvant(\DateTimeImmutable $instant, int $jours): \DateTimeImmutable
    {
        return $instant->modify(\sprintf('-%d days', $jours));
    }

    private function joursApres(\DateTimeImmutable $instant, int $jours): \DateTimeImmutable
    {
        return $instant->modify(\sprintf('+%d days', $jours));
    }
}
