<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Invitation;
use App\Entity\Utilisateur;
use App\Exception\AdresseDejaInscriteException;
use App\Form\Donnees\NouvelleInvitation;
use App\Repository\InvitationRepository;
use App\Repository\UtilisateurRepository;
use App\Security\EmpreinteJeton;
use App\Service\Courrier;
use App\Service\Invitations;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Invitations (F2.5) : e-mail, jeton haché, validité de 7 jours et usage unique (RG-17), renvoi, création du compte. */
final class InvitationsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string EMAIL = 'camille.martin@exemple.fr';
    private const string JETON = 'jeton-de-test';

    public function testInviterEnregistreLInvitationEtEnvoieLeLien(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 14:05:00'));
        $administrateur = UtilisateurFactory::new()->admin()->create(['prenom' => 'Dominique', 'nom' => 'Leroy']);
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);

        $invitation = $this->service()->inviter($this->donnees(' Camille.Martin@Exemple.fr ', Utilisateur::ROLE_CLIENT, $etablissement), $administrateur);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('[2CA] Invitation à rejoindre 2CA', $email->getSubject());
        self::assertEquals([new Address(self::EMAIL, 'Camille Martin')], $email->getTo());
        self::assertEmailHtmlBodyContains($email, 'Bonjour Camille,');
        self::assertEmailHtmlBodyContains($email, 'Dominique Leroy vous invite à rejoindre 2CA, l&#039;outil de réservation des repas. Votre rôle : Client.');
        self::assertEmailHtmlBodyContains($email, 'Votre établissement : CSP Bellerive.');
        self::assertEmailTextBodyContains($email, 'valable jusqu\'au 16 décembre à 14 h 05');

        $jeton = $this->jetonDe($email);
        self::assertStringContainsString('/invitation/'.$jeton, (string) $email->getTextBody());
        self::assertSame(EmpreinteJeton::calculer($jeton), $this->empreinteEnBase($invitation), 'Le jeton est stocké haché.');
        self::assertSame(self::EMAIL, $invitation->getEmail());
        self::assertSame('Camille', $invitation->getPrenom());
        self::assertSame(Utilisateur::ROLE_CLIENT, $invitation->getRole());
        self::assertSame($etablissement->getId(), $invitation->getEtablissement()?->getId());
        self::assertSame($administrateur->getId(), $invitation->getCreePar()?->getId());
        self::assertEquals(new \DateTimeImmutable('2026-12-16 14:05:00'), $invitation->getDateExpiration());
        self::assertSame($invitation->getId(), $this->service()->trouverUtilisable($jeton)?->getId());
    }

    public function testUnAdministrateurInviteSansEtablissementEtLEMailLeDit(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();

        $invitation = $this->service()->inviter($this->donnees(self::EMAIL, Utilisateur::ROLE_ADMIN), $administrateur);

        self::assertNull($invitation->getEtablissement());
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHtmlBodyContains($email, 'Votre rôle : Administrateur.');
        self::assertEmailHtmlBodyNotContains($email, 'Votre établissement');
    }

    public function testUneNouvelleInvitationDeLaMemeAdresseRendLaPrecedenteInutilisable(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $this->service()->inviter($this->donnees(self::EMAIL, Utilisateur::ROLE_CHEF), $administrateur);
        $premierJeton = $this->jetonDe(self::getMailerMessage());

        self::mockTime(new \DateTimeImmutable('2026-12-10 08:00:00'));
        $this->service()->inviter($this->donnees(self::EMAIL, Utilisateur::ROLE_CHEF), $administrateur);
        $secondJeton = $this->jetonDe(self::getMailerMessage(1));

        self::assertNull($this->service()->trouverUtilisable($premierJeton), 'RG-17 : l\'ancien lien ne fonctionne plus.');
        self::assertNotNull($this->service()->trouverUtilisable($secondJeton));
        $premiere = $this->depot()->trouverParJeton($premierJeton);
        self::assertNotNull($premiere);
        self::assertEquals(new \DateTimeImmutable('2026-12-10 08:00:00'), $premiere->getDateExpiration());
        self::assertNull($premiere->getDateUtilisation());
    }

    public function testRenvoyerCreeUneNouvelleInvitationIdentiqueEtInvalideLAncienne(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $etablissement = EtablissementFactory::createOne();
        $ancienne = InvitationFactory::createOne(['email' => self::EMAIL, 'prenom' => 'Camille', 'nom' => 'Martin', 'role' => Utilisateur::ROLE_CLIENT, 'etablissement' => $etablissement, 'jeton' => self::JETON]);
        $administrateur = UtilisateurFactory::new()->admin()->create();
        self::mockTime(new \DateTimeImmutable('2026-12-20 09:00:00'));

        $nouvelle = $this->service()->renvoyer($ancienne, $administrateur);

        self::assertNotSame($ancienne->getId(), $nouvelle->getId());
        self::assertSame([self::EMAIL, 'Camille', 'Martin', Utilisateur::ROLE_CLIENT], [$nouvelle->getEmail(), $nouvelle->getPrenom(), $nouvelle->getNom(), $nouvelle->getRole()]);
        self::assertSame($etablissement->getId(), $nouvelle->getEtablissement()?->getId());
        self::assertSame($administrateur->getId(), $nouvelle->getCreePar()?->getId(), 'Créée par l\'administrateur qui renvoie.');
        self::assertEquals(new \DateTimeImmutable('2026-12-27 09:00:00'), $nouvelle->getDateExpiration());
        self::assertNull($this->service()->trouverUtilisable(self::JETON));
        self::assertNotNull($this->service()->trouverUtilisable($this->jetonDe(self::getMailerMessage())));
    }

    public function testUneInvitationUtiliseeNePeutPasEtreRenvoyee(): void
    {
        $invitation = InvitationFactory::createOne(['jeton' => self::JETON]);
        $invitation->marquerUtilisee(new \DateTimeImmutable());

        $this->expectException(\LogicException::class);
        $this->service()->renvoyer($invitation, UtilisateurFactory::new()->admin()->create());
    }

    public function testUneAdresseDejaInscriteNEstNiInviteeNiRelancee(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $invitation = InvitationFactory::createOne(['email' => self::EMAIL]);
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        foreach ([
            fn () => $this->service()->inviter($this->donnees('CAMILLE.martin@exemple.fr', Utilisateur::ROLE_CHEF), $administrateur),
            fn () => $this->service()->renvoyer($invitation, $administrateur),
        ] as $action) {
            try {
                $action();
                self::fail('Une adresse déjà inscrite doit être refusée.');
            } catch (AdresseDejaInscriteException $exception) {
                self::assertSame(self::EMAIL, $exception->email);
            }
        }

        self::assertEmailCount(0);
        self::assertCount(1, $this->depot()->findAll());
    }

    public function testAccepterCreeLeCompteAvecLeRoleEtLEtablissementPrevus(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $etablissement = EtablissementFactory::createOne();
        InvitationFactory::createOne(['email' => self::EMAIL, 'prenom' => 'Camille', 'nom' => 'Martin', 'role' => Utilisateur::ROLE_CHEF, 'etablissement' => $etablissement, 'jeton' => self::JETON]);
        self::mockTime(new \DateTimeImmutable('2026-12-12 18:30:00'));
        $invitation = $this->service()->trouverUtilisable(self::JETON);
        self::assertNotNull($invitation);

        $utilisateur = $this->service()->accepter($invitation, 'motdepasse-1');

        $relu = self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL);
        self::assertNotNull($relu);
        self::assertSame($utilisateur->getId(), $relu->getId());
        self::assertSame(['Camille', 'Martin'], [$relu->getPrenom(), $relu->getNom()]);
        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_UTILISATEUR], $relu->getRoles(), 'RG-22');
        self::assertSame($etablissement->getId(), $relu->getEtablissement()?->getId());
        self::assertTrue($relu->isActif());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($relu, 'motdepasse-1'));
        self::assertEquals(new \DateTimeImmutable('2026-12-12 18:30:00'), $invitation->getDateUtilisation());
        self::assertNull($this->service()->trouverUtilisable(self::JETON), 'RG-17 : une invitation ne sert qu\'une fois.');
    }

    public function testUneInvitationExpireeNePeutPasEtreAcceptee(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $invitation = InvitationFactory::createOne(['email' => self::EMAIL, 'jeton' => self::JETON]);
        self::mockTime(new \DateTimeImmutable('2026-12-16 10:00:00'));

        self::assertNull($this->service()->trouverUtilisable(self::JETON), 'RG-17 : 7 jours exactement.');
        try {
            $this->service()->accepter($invitation, 'motdepasse-1');
            self::fail('Une invitation expirée ne crée pas de compte.');
        } catch (\LogicException) {
        }
        self::assertNull(self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL));
    }

    public function testUnCompteCreeEntreTempsEmpecheLAcceptation(): void
    {
        $invitation = InvitationFactory::createOne(['email' => self::EMAIL, 'jeton' => self::JETON]);
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        self::assertTrue($this->service()->isAdresseInscrite($invitation));
        try {
            $this->service()->accepter($invitation, 'motdepasse-1');
            self::fail('L\'adresse a déjà un compte.');
        } catch (AdresseDejaInscriteException) {
        }
        self::assertNull($invitation->getDateUtilisation());
    }

    public function testUnJetonInconnuNeTrouveRien(): void
    {
        InvitationFactory::createOne(['jeton' => self::JETON]);

        self::assertNull($this->service()->trouverUtilisable('autre-jeton'));
        self::assertNull($this->service()->trouverUtilisable(EmpreinteJeton::calculer(self::JETON)), 'L\'empreinte n\'ouvre rien.');
    }

    public function testUnEnvoiImpossibleGardeLInvitationPourLaRenvoyer(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $conteneur = self::getContainer();
        $service = new Invitations(
            $conteneur->get(EntityManagerInterface::class),
            $this->depot(),
            $conteneur->get(UtilisateurRepository::class),
            $conteneur->get(UserPasswordHasherInterface::class),
            new Courrier($mailer, $conteneur->get(TranslatorInterface::class)),
            $conteneur->get(UrlGeneratorInterface::class),
            $conteneur->get(ClockInterface::class),
        );

        try {
            $service->inviter($this->donnees(self::EMAIL, Utilisateur::ROLE_CHEF), UtilisateurFactory::new()->admin()->create());
            self::fail('L\'échec de l\'envoi est signalé.');
        } catch (TransportException) {
        }

        self::assertCount(1, $this->depot()->trouverEnAttente());
    }

    private function donnees(string $email, string $role, ?\App\Entity\Etablissement $etablissement = null): NouvelleInvitation
    {
        $donnees = new NouvelleInvitation();
        $donnees->prenom = 'Camille';
        $donnees->nom = 'Martin';
        $donnees->email = $email;
        $donnees->role = $role;
        $donnees->etablissement = $etablissement;

        return $donnees;
    }

    private function service(): Invitations
    {
        return self::getContainer()->get(Invitations::class);
    }

    private function depot(): InvitationRepository
    {
        return self::getContainer()->get(InvitationRepository::class);
    }

    private function empreinteEnBase(Invitation $invitation): string
    {
        $empreinte = self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT jeton FROM invitation WHERE id = ?', [$invitation->getId()]);
        self::assertIsString($empreinte);

        return $empreinte;
    }

    private function jetonDe(?RawMessage $email): string
    {
        self::assertInstanceOf(Email::class, $email);
        if (1 !== preg_match('#/invitation/([0-9a-f]{64})#', (string) $email->getTextBody(), $correspondance)) {
            self::fail('Aucun lien d\'invitation dans l\'e-mail.');
        }

        return $correspondance[1];
    }
}
