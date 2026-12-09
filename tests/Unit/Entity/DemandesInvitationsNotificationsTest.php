<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DemandeClient;
use App\Entity\Etablissement;
use App\Entity\Invitation;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\StatutDemande;
use App\Enum\TypeNotification;
use App\Security\EmpreinteJeton;
use PHPUnit\Framework\TestCase;

/** Demandes client (RG-14, RG-15), invitations (RG-17) et notifications (§9). */
final class DemandesInvitationsNotificationsTest extends TestCase
{
    private const string JETON = 'jeton-secret-de-test';

    public function testUneDemandeNaitEnAttente(): void
    {
        $utilisateur = new Utilisateur();
        $nice = new Etablissement();
        $demande = new DemandeClient($utilisateur, $nice, new \DateTimeImmutable('2026-12-09 10:00'));

        self::assertSame(StatutDemande::EnAttente, $demande->getStatut());
        self::assertTrue($demande->isEnAttente());
        self::assertSame($utilisateur, $demande->getUtilisateur());
        self::assertSame($nice, $demande->getEtablissement());
        self::assertSame('2026-12-09 10:00', $demande->getDateCreation()->format('Y-m-d H:i'));
        self::assertNull($demande->getId());
        self::assertNull($demande->getMotifRefus());
        self::assertNull($demande->getDateTraitement());
        self::assertNull($demande->getTraiteePar());
    }

    public function testAccepterUneDemandeRendLUtilisateurClientDeLEtablissement(): void
    {
        $utilisateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_CHEF]);
        $nice = new Etablissement();
        $administrateur = new Utilisateur();
        $demande = new DemandeClient($utilisateur, $nice, new \DateTimeImmutable('2026-12-09 10:00'));

        $demande->accepter($administrateur, new \DateTimeImmutable('2026-12-10 08:00')); // RG-15

        self::assertSame(StatutDemande::Acceptee, $demande->getStatut());
        self::assertFalse($demande->isEnAttente());
        self::assertSame($nice, $utilisateur->getEtablissement());
        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
        self::assertSame($administrateur, $demande->getTraiteePar());
        self::assertSame('2026-12-10 08:00', $demande->getDateTraitement()?->format('Y-m-d H:i'));
    }

    public function testRefuserUneDemandeGardeLeMotifSansToucherALUtilisateur(): void
    {
        $utilisateur = new Utilisateur();
        $demande = new DemandeClient($utilisateur, new Etablissement(), new \DateTimeImmutable('2026-12-09 10:00'));

        $demande->refuser(new Utilisateur(), '  Vous ne faites pas partie de cette caserne. ', new \DateTimeImmutable('2026-12-10 08:00'));

        self::assertSame(StatutDemande::Refusee, $demande->getStatut());
        self::assertSame('Vous ne faites pas partie de cette caserne.', $demande->getMotifRefus());
        self::assertNull($utilisateur->getEtablissement());
        self::assertSame([Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
    }

    public function testLeMotifDeRefusEstFacultatif(): void
    {
        $demande = new DemandeClient(new Utilisateur(), new Etablissement(), new \DateTimeImmutable());

        $demande->refuser(new Utilisateur(), '   ', new \DateTimeImmutable());

        self::assertNull($demande->getMotifRefus());
    }

    /** @return iterable<string, array{callable(DemandeClient): void}> */
    public static function traitements(): iterable
    {
        yield 'accepter' => [static fn (DemandeClient $d) => $d->accepter(new Utilisateur(), new \DateTimeImmutable())];
        yield 'refuser' => [static fn (DemandeClient $d) => $d->refuser(new Utilisateur(), null, new \DateTimeImmutable())];
    }

    /** @param callable(DemandeClient): void $premierTraitement */
    #[\PHPUnit\Framework\Attributes\DataProvider('traitements')]
    public function testUneDemandeTraiteeNePeutPlusLEtre(callable $premierTraitement): void
    {
        foreach (self::traitements() as [$secondTraitement]) {
            $demande = new DemandeClient(new Utilisateur(), new Etablissement(), new \DateTimeImmutable());
            $premierTraitement($demande);

            try {
                $secondTraitement($demande);
                self::fail('Une demande traitée ne doit pas pouvoir l\'être une seconde fois.');
            } catch (\LogicException $exception) {
                self::assertSame('Cette demande a déjà été traitée.', $exception->getMessage());
            }
        }
    }

    public function testUneInvitationExpireAuBoutDeSeptJours(): void
    {
        $invitation = $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'));

        // RG-17
        self::assertSame('2026-12-16 10:00:00', $invitation->getDateExpiration()->format('Y-m-d H:i:s'));
        self::assertTrue($invitation->isUtilisable(new \DateTimeImmutable('2026-12-16 09:59:59')));
        self::assertFalse($invitation->isUtilisable(new \DateTimeImmutable('2026-12-16 10:00:00')));
    }

    public function testUneInvitationNeSertQuUneFois(): void
    {
        $invitation = $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'));

        $invitation->marquerUtilisee(new \DateTimeImmutable('2026-12-10 08:00:00'));

        self::assertSame('2026-12-10 08:00:00', $invitation->getDateUtilisation()?->format('Y-m-d H:i:s'));
        self::assertFalse($invitation->isUtilisable(new \DateTimeImmutable('2026-12-10 08:00:01'))); // RG-17
        $this->expectException(\LogicException::class);
        $invitation->marquerUtilisee(new \DateTimeImmutable('2026-12-10 08:00:01'));
    }

    public function testUneInvitationExpireeNePeutPasServir(): void
    {
        $invitation = $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'));

        $this->expectException(\LogicException::class);
        $invitation->marquerUtilisee(new \DateTimeImmutable('2026-12-16 10:00:00'));
    }

    public function testUneInvitationRemplaceeExpireALInstantMeme(): void
    {
        $invitation = $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'));

        $invitation->remplacer(new \DateTimeImmutable('2026-12-10 08:00:00'));

        // RG-17 (F2.5) : renvoyer une invitation invalide l'ancienne.
        self::assertSame('2026-12-10 08:00:00', $invitation->getDateExpiration()->format('Y-m-d H:i:s'));
        self::assertTrue($invitation->isUtilisable(new \DateTimeImmutable('2026-12-10 07:59:59')));
        self::assertFalse($invitation->isUtilisable(new \DateTimeImmutable('2026-12-10 08:00:00')));
        self::assertNull($invitation->getDateUtilisation(), 'Remplacée n\'est pas utilisée.');
    }

    public function testRemplacerUneInvitationDejaExpireeGardeSaDateDExpiration(): void
    {
        $invitation = $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'));

        $invitation->remplacer(new \DateTimeImmutable('2026-12-20 08:00:00'));

        self::assertSame('2026-12-16 10:00:00', $invitation->getDateExpiration()->format('Y-m-d H:i:s'));
    }

    public function testUneInvitationUtiliseeNePeutPasEtreRemplacee(): void
    {
        $invitation = $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $invitation->marquerUtilisee(new \DateTimeImmutable('2026-12-10 08:00:00'));

        $this->expectException(\LogicException::class);
        $invitation->remplacer(new \DateTimeImmutable('2026-12-10 09:00:00'));
    }

    public function testLeNomCompletDUneInvitation(): void
    {
        self::assertSame('Camille Martin', $this->invitation(new \DateTimeImmutable('2026-12-09 10:00:00'))->getNomComplet());
    }

    public function testLaCleDeTraductionDuRoleDUneInvitation(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-09 10:00:00');
        $administrateur = new Utilisateur();

        self::assertSame('role.client', (new Invitation('a@exemple.fr', 'A', 'B', Utilisateur::ROLE_CLIENT, new Etablissement(), $administrateur, self::JETON, $maintenant))->getCleRole());
        self::assertSame('role.chef', $this->invitation($maintenant)->getCleRole());
        self::assertSame('role.admin', (new Invitation('a@exemple.fr', 'A', 'B', Utilisateur::ROLE_ADMIN, null, $administrateur, self::JETON, $maintenant))->getCleRole());
    }

    public function testUneInvitationNeGardeQueLEmpreinteDuJeton(): void
    {
        $administrateur = new Utilisateur();
        $nice = new Etablissement();
        $invitation = new Invitation('  Camille.Martin@Exemple.FR ', ' Camille ', ' Martin ', Utilisateur::ROLE_CLIENT, $nice, $administrateur, self::JETON, new \DateTimeImmutable('2026-12-09 10:00'));

        self::assertTrue($invitation->correspondAuJeton(self::JETON));
        self::assertFalse($invitation->correspondAuJeton('autre-jeton'));
        self::assertStringNotContainsString(self::JETON, serialize($invitation));
        self::assertStringContainsString(EmpreinteJeton::calculer(self::JETON), serialize($invitation));
        self::assertSame('camille.martin@exemple.fr', $invitation->getEmail());
        self::assertSame('Camille', $invitation->getPrenom());
        self::assertSame('Martin', $invitation->getNom());
        self::assertSame(Utilisateur::ROLE_CLIENT, $invitation->getRole());
        self::assertSame($nice, $invitation->getEtablissement());
        self::assertSame($administrateur, $invitation->getCreePar());
        self::assertSame('2026-12-09 10:00', $invitation->getDateCreation()->format('Y-m-d H:i'));
        self::assertNull($invitation->getId());
        self::assertNull($invitation->getDateUtilisation());
    }

    public function testLEmpreinteDUnJetonEstUnSha256(): void
    {
        self::assertSame(hash('sha256', self::JETON), EmpreinteJeton::calculer(self::JETON));
        self::assertSame(64, \strlen(EmpreinteJeton::calculer(self::JETON)));
    }

    public function testUneNotificationNaitNonLue(): void
    {
        $destinataire = new Utilisateur();
        $notification = new Notification($destinataire, TypeNotification::NouvelleDemande, 'Camille Martin demande à rejoindre Caserne de Nice', '/gestion/demandes', new \DateTimeImmutable('2026-12-09 10:00'));

        self::assertFalse($notification->isLue());
        self::assertSame($destinataire, $notification->getDestinataire());
        self::assertSame(TypeNotification::NouvelleDemande, $notification->getType());
        self::assertSame('Camille Martin demande à rejoindre Caserne de Nice', $notification->getMessage());
        self::assertSame('/gestion/demandes', $notification->getLien());
        self::assertSame('2026-12-09 10:00', $notification->getDateCreation()->format('Y-m-d H:i'));
        self::assertNull($notification->getId());

        $notification->marquerLue();
        self::assertTrue($notification->isLue());
    }

    private function invitation(\DateTimeImmutable $maintenant): Invitation
    {
        return new Invitation('camille@exemple.fr', 'Camille', 'Martin', Utilisateur::ROLE_CHEF, null, new Utilisateur(), self::JETON, $maintenant);
    }
}
