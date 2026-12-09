<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\Etablissement;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Security\Voter\NotificationVoter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** NotificationVoter : seul le destinataire gère sa notification, quel que soit son rôle. */
final class NotificationVoterTest extends KernelTestCase
{
    use DecisionsTrait;

    public function testSeulLeDestinataireActifGereSaNotification(): void
    {
        foreach (self::profils(new Etablissement()) as $profil => $utilisateur) {
            if (null !== $utilisateur) {
                $sienne = $this->notification($utilisateur);
                self::assertSame($utilisateur->isActif(), $this->accorde($utilisateur, NotificationVoter::GERER, $sienne), $profil.' : la sienne');
            }

            $dUnAutre = $this->notification((new Utilisateur())->setRoles([Utilisateur::ROLE_ADMIN]));
            self::assertFalse($this->accorde($utilisateur, NotificationVoter::GERER, $dUnAutre), $profil.' : celle d\'un autre');
        }
    }

    public function testLAttributSansNotificationNEstPasPrisEnCharge(): void
    {
        $administrateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_ADMIN]);

        self::assertFalse($this->accorde($administrateur, NotificationVoter::GERER));
        self::assertFalse($this->accorde($administrateur, NotificationVoter::GERER, new \stdClass()));
    }

    private function notification(Utilisateur $destinataire): Notification
    {
        return new Notification($destinataire, TypeNotification::NouvelleInscription, 'Message', null, new \DateTimeImmutable());
    }
}
