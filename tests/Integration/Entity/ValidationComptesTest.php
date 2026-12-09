<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Etablissement;
use App\Entity\Invitation;
use App\Entity\Notification;
use App\Entity\Parametre;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Contraintes de validation des utilisateurs, invitations, notifications et paramètres (§6). */
final class ValidationComptesTest extends KernelTestCase
{
    public function testLesChampsDeLUtilisateurSontControles(): void
    {
        $utilisateur = static fn (string $email, string $prenom, string $nom): Utilisateur => (new Utilisateur())->setEmail($email)->setPrenom($prenom)->setNom($nom);
        $emailDe180 = str_repeat('a', 169).'@exemple.fr';

        self::assertSame([], $this->erreurs($utilisateur($emailDe180, str_repeat('é', 60), str_repeat('é', 60))));
        self::assertSame(
            ['email', 'nom', 'prenom'],
            array_keys($this->erreurs($utilisateur('a'.$emailDe180, str_repeat('é', 61), str_repeat('é', 61)))),
            'Au-delà de 180 caractères, l\'e-mail ne tiendrait pas dans sa colonne.',
        );
        self::assertSame(['email', 'nom', 'prenom'], array_keys($this->erreurs($utilisateur('pas-un-email', '', ''))));
    }

    public function testUneInvitationCompleteEstValide(): void
    {
        self::assertSame([], $this->erreurs($this->invitation(Utilisateur::ROLE_CLIENT, new Etablissement())));
        self::assertSame([], $this->erreurs($this->invitation(Utilisateur::ROLE_CHEF, null)));
        self::assertSame([], $this->erreurs($this->invitation(Utilisateur::ROLE_ADMIN, null)));
    }

    public function testUneInvitationDeClientExigeUnEtablissement(): void
    {
        self::assertSame(
            ['etablissement' => ['Choisissez l\'établissement du client invité.']],
            $this->erreurs($this->invitation(Utilisateur::ROLE_CLIENT, null)),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function rolesRefuses(): iterable
    {
        yield 'utilisateur' => [Utilisateur::ROLE_UTILISATEUR];
        yield 'inconnu' => ['ROLE_SUPER_ADMIN'];
    }

    #[DataProvider('rolesRefuses')]
    public function testUneInvitationNeDonneQueClientChefOuAdministrateur(string $role): void
    {
        self::assertSame(['role'], array_keys($this->erreurs($this->invitation($role, null))));
    }

    public function testLesChampsDeLInvitationSontControles(): void
    {
        $invitation = new Invitation('pas-un-email', '', str_repeat('a', 61), Utilisateur::ROLE_CHEF, null, new Utilisateur(), 'jeton', new \DateTimeImmutable());

        self::assertSame(['email', 'prenom', 'nom'], array_keys($this->erreurs($invitation)));
        self::assertSame([], $this->erreurs(new Invitation('a@exemple.fr', 'A', str_repeat('a', 60), Utilisateur::ROLE_CHEF, null, new Utilisateur(), 'jeton', new \DateTimeImmutable())));
    }

    public function testLeMessageDUneNotificationEstLimiteA255Caracteres(): void
    {
        $notification = static fn (string $message, string $lien): Notification => new Notification(new Utilisateur(), TypeNotification::CommandeAnnulee, $message, $lien, new \DateTimeImmutable());

        self::assertSame([], $this->erreurs($notification(str_repeat('é', 255), str_repeat('a', 255))));
        self::assertSame(['message', 'lien'], array_keys($this->erreurs($notification(str_repeat('é', 256), str_repeat('a', 256)))));
        self::assertSame(['message'], array_keys($this->erreurs($notification('', '/'))));
    }

    public function testLesDureesDesParametresSontPositivesOuNulles(): void
    {
        self::assertSame([], $this->erreurs((new Parametre())->setDureeInactiviteSession(0)->setDureeConservationCommandes(0)));
        self::assertSame(
            ['dureeInactiviteSession', 'dureeConservationCommandes'],
            array_keys($this->erreurs((new Parametre())->setDureeInactiviteSession(-1)->setDureeConservationCommandes(-1))),
        );
    }

    private function invitation(string $role, ?Etablissement $etablissement): Invitation
    {
        return new Invitation('camille@exemple.fr', 'Camille', 'Martin', $role, $etablissement, new Utilisateur(), 'jeton', new \DateTimeImmutable());
    }

    /** @return array<string, list<string>> messages d'erreur, par propriété */
    private function erreurs(object $objet): array
    {
        $erreurs = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($objet) as $violation) {
            $erreurs[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $erreurs;
    }
}
