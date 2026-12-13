<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Utilisateur;
use App\Service\PurgeComptesInactifs;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Purge des comptes inactifs (F6.4) avec les durées configurées (365 jours, préavis de 30 jours) : le 13 décembre 2026
 * à 3 h, un compte sans connexion depuis le 12 janvier 2026 à 3 h est averti ; un compte averti au plus tard le
 * 13 novembre 2026 à 3 h est supprimé. Invitations supprimées 90 jours après leur expiration (avant le 14 septembre 2026
 * à 3 h).
 */
final class PurgeComptesInactifsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string MAINTENANT = '2026-12-13 03:00';
    private const string SEUIL_AVERTISSEMENT = '2026-01-12 03:00';
    private const string SEUIL_SUPPRESSION = '2026-11-13 03:00';

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable(self::MAINTENANT));
    }

    public function testLesDureesConfigureesSontDUnAnEtDUnMois(): void
    {
        self::assertSame(365, $this->purge()->getDureeInactivite());
        self::assertSame(30, $this->purge()->getPreavis());
    }

    public function testUnCompteInactifDepuis11MoisRecoitUnSeulEMailDAvertissement(): void
    {
        $inactif = $this->compte('inactif@exemple.fr', self::SEUIL_AVERTISSEMENT, prenom: 'Camille');
        $this->compte('recent@exemple.fr', '2026-01-12 03:01');

        $bilan = $this->purge()->purger();

        self::assertSame(1, $bilan->avertis);
        self::assertSame(0, $bilan->supprimes);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('inactif@exemple.fr', $email->getTo()[0]->getAddress());
        self::assertSame('[2CA] Votre compte sera bientôt supprimé', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'Bonjour Camille,');
        self::assertEmailHtmlBodyContains($email, 'Suppression à partir du 12 janvier 2027.');
        self::assertEmailHtmlBodyContains($email, 'il suffit de vous connecter avant cette date');
        self::assertEmailTextBodyContains($email, 'http://localhost:8000/connexion');
        $this->rafraichir($inactif);
        self::assertEquals(new \DateTimeImmutable(self::MAINTENANT), $inactif->getDateAvertissementInactivite());

        $this->purge()->purger();
        self::assertEmailCount(1, null, 'Un seul avertissement : rien de plus à la purge suivante.');
    }

    public function testUnCompteJamaisConnecteCompteDepuisSaCreation(): void
    {
        self::mockTime(new \DateTimeImmutable(self::SEUIL_AVERTISSEMENT));
        $ancien = $this->compte('ancien@exemple.fr', null);
        self::mockTime(new \DateTimeImmutable('2026-01-12 03:01'));
        $this->compte('recent@exemple.fr', null);
        self::mockTime(new \DateTimeImmutable(self::MAINTENANT));

        self::assertSame(1, $this->purge()->purger()->avertis);

        $this->rafraichir($ancien);
        self::assertNotNull($ancien->getDateAvertissementInactivite());
        self::assertSame('ancien@exemple.fr', $this->destinataire());
    }

    public function testUnCompteAvertiDepuisUnMoisEstSupprimeAvecSesCommandesEtRecoitLaConfirmation(): void
    {
        $supprime = $this->compte('supprime@exemple.fr', '2025-11-01 10:00', self::SEUIL_SUPPRESSION, prenom: 'Dominique');
        CommandeFactory::new()->validee()->create(['utilisateur' => $supprime]);
        CommandeFactory::createOne(['utilisateur' => $supprime]);
        $preavisEnCours = $this->compte('preavis@exemple.fr', '2025-11-01 10:00', '2026-11-13 03:01');
        CommandeFactory::createOne(['utilisateur' => $preavisEnCours]);

        $bilan = $this->purge()->purger();

        self::assertSame(1, $bilan->supprimes);
        self::assertSame(0, $bilan->avertis, 'Le compte en préavis a déjà été averti.');
        self::assertSame(['preavis@exemple.fr'], $this->emails());
        self::assertSame(1, CommandeFactory::count());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('supprime@exemple.fr', $email->getTo()[0]->getAddress());
        self::assertSame('[2CA] Votre compte a été supprimé', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'Bonjour Dominique,');
        self::assertEmailTextBodyContains($email, 'votre compte 2CA a été supprimé, ainsi que vos commandes');
    }

    public function testUnCompteQuiSeReconnecteNEstPasSupprime(): void
    {
        $compte = $this->compte('revenu@exemple.fr', '2025-11-01 10:00', '2026-11-01 03:00');
        $compte->setDerniereConnexion(new \DateTimeImmutable('2026-11-20 09:00'));
        $this->entityManager()->flush();

        $bilan = $this->purge()->purger();

        self::assertSame(0, $bilan->supprimes);
        self::assertSame(0, $bilan->avertis);
        self::assertSame(['revenu@exemple.fr'], $this->emails());
        self::assertEmailCount(0);
    }

    public function testLeDernierAdministrateurActifNEstNiAvertiNiSupprime(): void
    {
        $seul = $this->compte('admin@exemple.fr', '2025-01-01 10:00', '2026-10-01 03:00', administrateur: true);
        $this->compte('desactive@exemple.fr', '2025-01-01 10:00', administrateur: true, actif: false);

        $bilan = $this->purge()->purger();

        self::assertSame(0, $bilan->supprimes);
        self::assertSame(1, $bilan->epargnes);
        self::assertContains('admin@exemple.fr', $this->emails());
        self::assertEmailCount(0);

        $seul = UtilisateurFactory::find(['email' => 'admin@exemple.fr']);
        $seul->setDerniereConnexion(new \DateTimeImmutable('2025-01-01 10:00'));
        $this->entityManager()->flush();
        $bilan = $this->purge()->purger();
        self::assertSame(0, $bilan->avertis, 'Le dernier administrateur actif n\'est pas averti non plus.');
        self::assertSame(1, $bilan->epargnes);
        self::assertEmailCount(0);
    }

    public function testDeDeuxAdministrateursInactifsLePlusRecemmentConnecteEstConserve(): void
    {
        $this->compte('ancien@exemple.fr', '2025-01-01 10:00', '2026-10-01 03:00', administrateur: true);
        $this->compte('recent@exemple.fr', '2025-06-01 10:00', '2026-10-01 03:00', administrateur: true);

        $simulation = $this->purge()->simuler();
        $bilan = $this->purge()->purger();

        self::assertSame(1, $bilan->supprimes);
        self::assertSame(1, $bilan->epargnes);
        self::assertEquals($bilan, $simulation, 'La simulation annonce ce que fait la purge.');
        self::assertSame(['recent@exemple.fr'], $this->emails());
    }

    public function testLAdministrateurEpargneNEstPasSupprimeSansNouvelAvertissementQuandUnAutreArrive(): void
    {
        $this->compte('ancien@exemple.fr', '2025-01-01 10:00', '2026-10-01 03:00', administrateur: true);
        $this->compte('recent@exemple.fr', '2025-06-01 10:00', '2026-10-01 03:00', administrateur: true);
        $this->purge()->purger();

        $epargne = UtilisateurFactory::find(['email' => 'recent@exemple.fr']);
        self::assertNull($epargne->getDateAvertissementInactivite(), 'Son avertissement est annulé.');
        $bilan = $this->purge()->purger();
        self::assertSame([0, 0, 1], [$bilan->avertis, $bilan->supprimes, $bilan->epargnes], 'Épargné, compté une fois par purge.');

        // Un nouvel administrateur arrive : l'ancien est averti, pas supprimé d'emblée.
        $this->compte('nouvel-admin@exemple.fr', '2026-12-12 10:00', administrateur: true);
        $bilan = $this->purge()->purger();
        self::assertSame([1, 0], [$bilan->avertis, $bilan->supprimes]);
        self::assertContains('recent@exemple.fr', $this->emails());
    }

    public function testUnCompteAvertiPuisDesactiveEtReactiveEstAvertiDeNouveau(): void
    {
        $compte = $this->compte('reactive@exemple.fr', '2025-01-01 10:00', '2026-10-01 03:00');
        $compte->setActif(false);
        $this->entityManager()->flush();
        $compte->setActif(true);
        $this->entityManager()->flush();

        $bilan = $this->purge()->purger();

        self::assertSame([1, 0], [$bilan->avertis, $bilan->supprimes], 'Réactivé, il reçoit un nouveau préavis.');
        self::assertSame('reactive@exemple.fr', $this->destinataire());
    }

    public function testLesComptesDesactivesNeSontPasConcernes(): void
    {
        $this->compte('desactive@exemple.fr', '2024-01-01 10:00', actif: false);
        $this->compte('desactive-averti@exemple.fr', '2024-01-01 10:00', '2026-01-01 03:00', actif: false);

        $bilan = $this->purge()->purger();

        self::assertSame(0, $bilan->avertis);
        self::assertSame(0, $bilan->supprimes);
        self::assertCount(2, $this->emails());
        self::assertEmailCount(0);
    }

    public function testUnEMailImpossibleEstCompteEtLAvertissementRetenteLeLendemain(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        self::getContainer()->set(MailerInterface::class, $mailer);
        $aAvertir = $this->compte('avertir@exemple.fr', '2025-12-01 10:00');
        $this->compte('supprimer@exemple.fr', '2025-11-01 10:00', '2026-11-01 03:00');

        $bilan = $this->purge()->purger();

        self::assertSame(0, $bilan->avertis);
        self::assertSame(1, $bilan->supprimes, 'La suppression a lieu, même si la confirmation ne part pas.');
        self::assertSame(2, $bilan->echecsEnvoi);
        $this->rafraichir($aAvertir);
        self::assertNull($aAvertir->getDateAvertissementInactivite(), 'Avertissement non enregistré : retenté à la purge suivante.');
        self::assertSame(['avertir@exemple.fr'], $this->emails());
    }

    public function testLaSimulationNeModifieNiNEnvoieRien(): void
    {
        $aAvertir = $this->compte('avertir@exemple.fr', '2025-12-01 10:00');
        $this->compte('supprimer@exemple.fr', '2025-11-01 10:00', '2026-11-01 03:00');
        InvitationFactory::createOne(['maintenant' => new \DateTimeImmutable('2026-06-01 10:00'), 'creePar' => $aAvertir]);

        $bilan = $this->purge()->simuler();

        self::assertSame(1, $bilan->avertis);
        self::assertSame(1, $bilan->supprimes);
        self::assertSame(1, $bilan->invitations);
        self::assertEmailCount(0);
        self::assertSame(1, InvitationFactory::count());
        $this->rafraichir($aAvertir);
        self::assertNull($aAvertir->getDateAvertissementInactivite());
        self::assertCount(2, $this->emails());
    }

    public function testLesInvitationsExpireesDepuis90JoursSontSupprimeesUtiliseesOuNon(): void
    {
        // Une invitation expire 7 jours après sa création (RG-17).
        InvitationFactory::createOne(['maintenant' => new \DateTimeImmutable('2026-09-07 02:59')]);
        $utilisee = InvitationFactory::createOne(['maintenant' => new \DateTimeImmutable('2026-09-01 10:00')]);
        $utilisee->marquerUtilisee(new \DateTimeImmutable('2026-09-02 10:00'));
        $this->entityManager()->flush();
        $gardee = InvitationFactory::createOne(['maintenant' => new \DateTimeImmutable('2026-09-07 03:00')]);
        $valable = InvitationFactory::createOne(['maintenant' => new \DateTimeImmutable('2026-12-12 10:00')]);
        $avant = UtilisateurFactory::count();

        self::assertSame(2, $this->purge()->purger()->invitations);

        $restantes = array_map(static fn ($invitation): ?int => $invitation->getId(), InvitationFactory::all());
        self::assertEqualsCanonicalizing([$gardee->getId(), $valable->getId()], $restantes);
        self::assertSame($avant, UtilisateurFactory::count(), 'Les administrateurs qui les ont créées restent.');
    }

    private function compte(string $email, ?string $derniereConnexion, ?string $avertiLe = null, string $prenom = 'Alex', bool $administrateur = false, bool $actif = true): Utilisateur
    {
        $attributs = ['email' => $email, 'prenom' => $prenom, 'actif' => $actif];
        if (null !== $derniereConnexion) {
            $attributs['derniereConnexion'] = new \DateTimeImmutable($derniereConnexion);
        }
        $fabrique = $administrateur ? UtilisateurFactory::new()->admin() : UtilisateurFactory::new()->client();
        $utilisateur = $fabrique->create($attributs);

        if (null !== $avertiLe) {
            $utilisateur->avertirDeLInactivite(new \DateTimeImmutable($avertiLe));
            $this->entityManager()->flush();
        }

        return $utilisateur;
    }

    /** @return list<string> adresses des comptes restants */
    private function emails(): array
    {
        $this->entityManager()->clear();

        return array_map(static fn (Utilisateur $utilisateur): string => $utilisateur->getEmail(), UtilisateurFactory::all());
    }

    private function destinataire(): string
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email->getTo()[0]->getAddress();
    }

    private function rafraichir(Utilisateur $utilisateur): void
    {
        $this->entityManager()->refresh($utilisateur);
    }

    private function purge(): PurgeComptesInactifs
    {
        return self::getContainer()->get(PurgeComptesInactifs::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
