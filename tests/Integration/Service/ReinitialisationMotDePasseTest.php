<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use App\Security\EmpreinteJeton;
use App\Service\Courrier;
use App\Service\ReinitialisationMotDePasse;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Mot de passe oublié (F2.4) : e-mail, jeton haché, validité de 2 jours et usage unique (RG-16), comptes désactivés. */
final class ReinitialisationMotDePasseTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string EMAIL = 'camille.martin@exemple.fr';

    public function testLaDemandeEnvoieUnLienDontSeuleLEmpreinteEstEnregistree(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 14:05:00'));
        UtilisateurFactory::createOne(['email' => self::EMAIL, 'prenom' => 'Camille', 'nom' => 'Martin']);

        $this->service()->demander(' Camille.Martin@Exemple.fr ');

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('[2CA] Réinitialisation de votre mot de passe', $email->getSubject());
        self::assertEquals([new Address(self::EMAIL, 'Camille Martin')], $email->getTo());
        self::assertSame('ne-pas-repondre@2ca-sdis.com', $email->getFrom()[0]->getAddress(), 'Expéditeur de MAILER_EXPEDITEUR.');
        self::assertEmailHtmlBodyContains($email, 'Bonjour Camille,');
        self::assertEmailHtmlBodyContains($email, 'au 11 décembre à 14 h 05');
        self::assertEmailTextBodyContains($email, 'valable jusqu\'au 11 décembre à 14 h 05');

        $jeton = $this->jetonDe($email);
        self::assertStringContainsString('/mot-de-passe-oublie/'.$jeton, (string) $email->getTextBody());
        $utilisateur = $this->utilisateur();
        self::assertSame(EmpreinteJeton::calculer($jeton), $this->empreinteEnBase(), 'Le jeton est stocké haché.');
        self::assertNotSame($jeton, $this->empreinteEnBase());
        self::assertEquals(new \DateTimeImmutable('2026-12-11 14:05:00'), $utilisateur->getDateExpirationJeton());
        self::assertSame($utilisateur->getId(), $this->service()->trouverUtilisateur($jeton)?->getId());
    }

    public function testUneAdresseInconnueNeRecoitRien(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);

        $this->service()->demander('inconnu@exemple.fr');

        self::assertEmailCount(0);
        self::assertNull($this->empreinteEnBase());
    }

    public function testUnCompteDesactiveNeRecoitRien(): void
    {
        UtilisateurFactory::new()->inactif()->create(['email' => self::EMAIL]);

        $this->service()->demander(self::EMAIL);

        self::assertEmailCount(0);
        self::assertNull($this->empreinteEnBase());
    }

    public function testUneNouvelleDemandeRendLePrecedentLienInutilisable(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $this->service()->demander(self::EMAIL);
        $premier = $this->jetonDe(self::getMailerMessage(0));

        $this->service()->demander(self::EMAIL);
        $second = $this->jetonDe(self::getMailerMessage(1));

        self::assertNotSame($premier, $second);
        self::assertNull($this->service()->trouverUtilisateur($premier));
        self::assertNotNull($this->service()->trouverUtilisateur($second));
    }

    public function testLeLienEstValableDeuxJoursExactement(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 14:05:00'));
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $this->service()->demander(self::EMAIL);
        $jeton = $this->jetonDe(self::getMailerMessage());

        self::mockTime(new \DateTimeImmutable('2026-12-11 14:04:59'));
        self::assertNotNull($this->service()->trouverUtilisateur($jeton), 'Encore valable une seconde avant les 2 jours.');

        self::mockTime(new \DateTimeImmutable('2026-12-11 14:05:00'));
        self::assertNull($this->service()->trouverUtilisateur($jeton), 'Expiré au bout de 2 jours (RG-16).');
    }

    public function testUnJetonInconnuOuDUnCompteDesactiveNeTrouveAucunCompte(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $this->service()->demander(self::EMAIL);
        $jeton = $this->jetonDe(self::getMailerMessage());

        self::assertNull($this->service()->trouverUtilisateur(str_repeat('0', 64)));
        self::assertNull($this->service()->trouverUtilisateur(''));

        $this->utilisateur()->setActif(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertNull($this->service()->trouverUtilisateur($jeton), 'Compte désactivé après l\'envoi du lien (RG-23).');
    }

    public function testLeChangementEnregistreLeMotDePasseEtNeSertQuUneFois(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $this->service()->demander(self::EMAIL);
        $jeton = $this->jetonDe(self::getMailerMessage());
        $utilisateur = $this->service()->trouverUtilisateur($jeton);
        self::assertNotNull($utilisateur);

        $this->service()->changerMotDePasse($utilisateur, 'nouveau-mot-de-passe');

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $relu = $this->utilisateur();
        $hacheur = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hacheur->isPasswordValid($relu, 'nouveau-mot-de-passe'));
        self::assertFalse($hacheur->isPasswordValid($relu, UtilisateurFactory::MOT_DE_PASSE));
        self::assertNull($this->empreinteEnBase());
        self::assertNull($relu->getDateExpirationJeton());
        self::assertNull($this->service()->trouverUtilisateur($jeton), 'Le lien ne sert qu\'une fois (RG-16).');
    }

    public function testUnEnvoiImpossibleEstJournaliseSansRienReveler(): void
    {
        UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $journal = new class extends AbstractLogger {
            /** @var list<string> */
            public array $erreurs = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->erreurs[] = $level.' '.$message;
            }
        };
        $conteneur = self::getContainer();
        $service = new ReinitialisationMotDePasse(
            $conteneur->get(UtilisateurRepository::class),
            $conteneur->get(EntityManagerInterface::class),
            $conteneur->get(UserPasswordHasherInterface::class),
            new Courrier($mailer, $conteneur->get(TranslatorInterface::class)),
            $conteneur->get(UrlGeneratorInterface::class),
            $conteneur->get(ClockInterface::class),
            $journal,
        );

        $service->demander(self::EMAIL);

        self::assertSame(['error E-mail de réinitialisation du mot de passe non envoyé : {message}'], $journal->erreurs);
    }

    private function service(): ReinitialisationMotDePasse
    {
        return self::getContainer()->get(ReinitialisationMotDePasse::class);
    }

    private function utilisateur(): Utilisateur
    {
        $utilisateur = self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail(self::EMAIL);
        self::assertNotNull($utilisateur);

        return $utilisateur;
    }

    private function empreinteEnBase(): ?string
    {
        $empreinte = self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT jeton_reinitialisation FROM utilisateur WHERE email = ?', [self::EMAIL]);

        return false === $empreinte ? null : $empreinte;
    }

    private function jetonDe(?\Symfony\Component\Mime\RawMessage $email): string
    {
        self::assertInstanceOf(Email::class, $email);
        if (1 !== preg_match('#/mot-de-passe-oublie/([0-9a-f]{64})#', (string) $email->getTextBody(), $correspondance)) {
            self::fail('Aucun lien de réinitialisation dans l\'e-mail.');
        }

        return $correspondance[1];
    }
}
