<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\DemandeClient;
use App\Entity\Etablissement;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\StatutDemande;
use App\Enum\TypeNotification;
use App\Exception\DemandeDejaTraiteeException;
use App\Exception\DemandeEnAttenteException;
use App\Exception\EtablissementInactifException;
use App\Repository\DemandeClientRepository;
use App\Service\Courrier;
use App\Service\DemandesClient;
use App\Service\Notificateur;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Traitement des demandes client (F2.6) : RG-15, refus avec motif, e-mails, une seule décision par demande. */
final class DemandesClientTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->administrateur = UtilisateurFactory::new()->admin()->create(['prenom' => 'Dominique', 'nom' => 'Leroy']);
    }

    public function testAccepterRendLUtilisateurClientEtLePrevient(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 14:05:00'));
        $demande = $this->demande();

        $this->service()->accepter($demande, $this->administrateur);

        $this->entityManager()->clear();
        $enBase = $this->relire($demande);
        self::assertSame(StatutDemande::Acceptee, $enBase->getStatut());
        self::assertEquals(new \DateTimeImmutable('2026-12-09 14:05:00'), $enBase->getDateTraitement());
        self::assertSame($this->administrateur->getId(), $enBase->getTraiteePar()?->getId());
        $utilisateur = $enBase->getUtilisateur();
        self::assertContains(Utilisateur::ROLE_CLIENT, $utilisateur->getRoles(), 'RG-15 : rôle client.');
        self::assertSame($enBase->getEtablissement()->getId(), $utilisateur->getEtablissement()?->getId(), 'RG-15 : établissement demandé.');

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('[2CA] Votre accès aux menus est ouvert', $email->getSubject());
        self::assertEquals([new Address('camille.martin@exemple.fr', 'Camille Martin')], $email->getTo());
        self::assertEmailHtmlBodyContains($email, 'Bonjour Camille,');
        self::assertEmailHtmlBodyContains($email, 'vous êtes désormais client de CSP Bellerive.');
        self::assertEmailTextBodyContains($email, 'http://localhost:8000/');
    }

    /** F2.7 : une demande déposée est en attente et prévient les administrateurs (§9). */
    public function testDeposerCreeUneDemandeEnAttenteEtPrevientLesAdministrateurs(): void
    {
        $utilisateur = UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin']);
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);

        $demande = $this->service()->deposer($utilisateur, $etablissement);

        $this->entityManager()->clear();
        $enBase = $this->relire($demande);
        self::assertTrue($enBase->isEnAttente());
        self::assertSame($utilisateur->getId(), $enBase->getUtilisateur()->getId());
        self::assertSame($etablissement->getId(), $enBase->getEtablissement()->getId());
        $notifications = $this->entityManager()->getRepository(Notification::class)->findBy(['type' => TypeNotification::NouvelleDemande]);
        self::assertCount(1, $notifications, 'Une notification par administrateur.');
        self::assertSame($this->administrateur->getId(), $notifications[0]->getDestinataire()->getId());
        self::assertSame('Camille Martin demande à rejoindre CSP Bellerive', $notifications[0]->getMessage());
        self::assertSame('/gestion/demandes', $notifications[0]->getLien());
    }

    /** RG-14 : une seule demande en attente par utilisateur ; une demande refusée n'empêche pas d'en déposer une autre. */
    public function testDeposerEstRefuseSiUneDemandeEstDejaEnAttente(): void
    {
        $demande = $this->demande();
        $utilisateur = $demande->getUtilisateur();

        try {
            $this->service()->deposer($utilisateur, EtablissementFactory::createOne());
            self::fail('RG-14 : une seule demande en attente.');
        } catch (DemandeEnAttenteException) {
        }
        self::assertSame(1, DemandeClientFactory::count());

        $this->service()->refuser($demande, $this->administrateur, null);
        $nouvelle = $this->service()->deposer($utilisateur, EtablissementFactory::createOne());
        self::assertTrue($nouvelle->isEnAttente());
        self::assertSame(2, DemandeClientFactory::count());
    }

    public function testRefuserGardeLeMotifEtLeCommunique(): void
    {
        $demande = $this->demande();

        $this->service()->refuser($demande, $this->administrateur, "  Vous ne faites pas partie\nde cette caserne.  ");

        $this->entityManager()->clear();
        $enBase = $this->relire($demande);
        self::assertSame(StatutDemande::Refusee, $enBase->getStatut());
        self::assertSame("Vous ne faites pas partie\nde cette caserne.", $enBase->getMotifRefus());
        self::assertSame($this->administrateur->getId(), $enBase->getTraiteePar()?->getId());
        self::assertNotContains(Utilisateur::ROLE_CLIENT, $enBase->getUtilisateur()->getRoles());
        self::assertNull($enBase->getUtilisateur()->getEtablissement());

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('[2CA] Votre demande d\'accès', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'Votre demande pour rejoindre CSP Bellerive n&#039;a pas été acceptée.');
        self::assertEmailHtmlBodyContains($email, 'Vous ne faites pas partie');
        self::assertEmailTextBodyContains($email, "Motif indiqué par l'administrateur :\nVous ne faites pas partie\nde cette caserne.");
    }

    public function testUnRefusSansMotifNeParleDAucunMotif(): void
    {
        $demande = $this->demande();

        $this->service()->refuser($demande, $this->administrateur, '   ');

        self::assertNull($demande->getMotifRefus());
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailTextBodyNotContains($email, 'Motif');
        self::assertEmailHtmlBodyNotContains($email, 'Motif');
    }

    /** Une demande traitée entre-temps (par un autre administrateur) n'est ni modifiée ni annoncée une seconde fois. */
    #[TestWith(['accepter'])]
    #[TestWith(['refuser'])]
    public function testUneDemandeDejaTraiteeEnBaseNePeutPlusLEtre(string $action): void
    {
        $demande = $this->demande();
        // Traitée par un autre administrateur après que celui-ci a chargé la page.
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE demande_client SET statut = :statut WHERE id = :id',
            ['statut' => StatutDemande::Refusee->value, 'id' => $demande->getId()],
        );

        try {
            'accepter' === $action
                ? $this->service()->accepter($demande, $this->administrateur)
                : $this->service()->refuser($demande, $this->administrateur, 'Motif');
            self::fail('La demande est déjà traitée.');
        } catch (DemandeDejaTraiteeException) {
        }

        self::assertSame(StatutDemande::Refusee, $demande->getStatut(), 'Statut relu en base.');
        self::assertNull($demande->getTraiteePar());
        self::assertNull($demande->getMotifRefus());
        self::assertNotContains(Utilisateur::ROLE_CLIENT, $demande->getUtilisateur()->getRoles());
        self::assertTrue($this->entityManager()->isOpen(), 'L\'EntityManager reste utilisable.');
        self::assertEmailCount(0);
    }

    public function testUneDemandeAccepteeNePeutPasEtreRefuseeEnsuite(): void
    {
        $demande = $this->demande();
        $this->service()->accepter($demande, $this->administrateur);

        $this->expectException(DemandeDejaTraiteeException::class);
        $this->service()->refuser($demande, $this->administrateur, null);
    }

    public function testUnEtablissementDesactiveEmpecheLAcceptationMaisPasLeRefus(): void
    {
        $demande = $this->demande(EtablissementFactory::new()->inactif()->create(['libelle' => 'CS Fermé']));

        try {
            $this->service()->accepter($demande, $this->administrateur);
            self::fail('L\'établissement est désactivé.');
        } catch (EtablissementInactifException $exception) {
            self::assertSame('CS Fermé', $exception->libelle);
        }
        $this->entityManager()->clear();
        $demande = $this->relire($demande);
        self::assertTrue($demande->isEnAttente());
        self::assertNotContains(Utilisateur::ROLE_CLIENT, $demande->getUtilisateur()->getRoles());
        self::assertEmailCount(0);

        $administrateur = $this->entityManager()->find(Utilisateur::class, $this->administrateur->getId());
        self::assertNotNull($administrateur);
        $this->service()->refuser($demande, $administrateur, null);
        self::assertTrue($this->relire($demande)->isRefusee());
    }

    public function testUnEnvoiImpossibleGardeLaDecision(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $conteneur = self::getContainer();
        $service = new DemandesClient(
            $this->entityManager(),
            $conteneur->get(DemandeClientRepository::class),
            $conteneur->get(Notificateur::class),
            new Courrier($mailer, $conteneur->get(TranslatorInterface::class)),
            $conteneur->get(UrlGeneratorInterface::class),
            $conteneur->get(ClockInterface::class),
        );
        $demande = $this->demande();

        try {
            $service->accepter($demande, $this->administrateur);
            self::fail('L\'échec de l\'envoi est signalé.');
        } catch (TransportException) {
        }

        $this->entityManager()->clear();
        self::assertSame(StatutDemande::Acceptee, $this->relire($demande)->getStatut());
    }

    /** Demande de Camille Martin (sans rôle ni établissement) pour CSP Bellerive, sauf établissement donné. */
    private function demande(?Etablissement $etablissement = null): DemandeClient
    {
        return DemandeClientFactory::createOne([
            'utilisateur' => UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'camille.martin@exemple.fr', 'roles' => []]),
            'etablissement' => $etablissement ?? EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']),
        ]);
    }

    private function relire(DemandeClient $demande): DemandeClient
    {
        $enBase = $this->entityManager()->find(DemandeClient::class, $demande->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }

    private function service(): DemandesClient
    {
        return self::getContainer()->get(DemandesClient::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
