<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Commande;
use App\Entity\Notification;
use App\Enum\TypeNotification;
use App\Kernel;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Crée les notifications internes (§9) : une par destinataire du type (TypeNotification::rolesDestinataires()),
 * actif et qui reçoit ce type dans ses préférences.
 *
 * Les notifications sont seulement persistées : l'appelant les enregistre (flush) avec l'action qui les déclenche,
 * dans la même transaction, pour qu'une action annulée ne laisse aucune notification.
 */
final readonly class Notificateur
{
    public function __construct(
        private UtilisateurRepository $utilisateurs,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $traducteur,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @param array<string, string> $parametres valeurs du message notification.message.<type>, par exemple
     *                                          ['%utilisateur%' => 'Camille Martin']
     * @param string|null           $lien       URL interne vers l'objet de la notification
     *
     * @return int nombre de notifications créées
     */
    public function notifier(TypeNotification $type, array $parametres, ?string $lien = null): int
    {
        $message = mb_strimwidth($this->traducteur->trans('notification.message.'.$type->value, $parametres), 0, 255, '…');
        $maintenant = $this->horloge->now();

        $destinataires = $this->utilisateurs->trouverDestinatairesNotification($type);
        foreach ($destinataires as $destinataire) {
            $this->entityManager->persist(new Notification($destinataire, $type, $message, $lien, $maintenant));
        }

        return \count($destinataires);
    }

    /**
     * Notification d'une commande validée ou annulée (§9) : « Prénom Nom a validé sa commande du jeudi 17 décembre
     * Déjeuner ». Sans lien tant que le détail en gestion (F5.1) n'existe pas (décision de F4.4).
     *
     * @return int nombre de notifications créées
     */
    public function notifierCommande(TypeNotification $type, Commande $commande): int
    {
        $repas = $commande->getRepas();
        $format = new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'EEEE d MMMM');

        return $this->notifier($type, [
            '%utilisateur%' => $commande->getUtilisateur()->getNomComplet(),
            '%date%' => (string) $format->format($repas->getDate() ?? throw new \LogicException('Repas sans date.')),
            '%periode%' => (string) $repas->getPeriode()?->getLibelle(),
        ]);
    }
}
