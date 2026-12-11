<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Repository\DemandeClientRepository;
use App\Repository\NotificationRepository;
use App\Repository\UtilisateurRepository;
use App\Service\DemandesClient;
use App\Service\Inscripteur;
use App\Service\Notificateur;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Inscripteur (F2.3) : compte sans rôle client (RG-22), demande en attente (RG-14), notifications (§9), transaction. */
final class InscripteurTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLInscriptionCreeLeCompteEtLaDemandeEnAttente(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 14:05:00'));
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);

        $demande = $this->inscripteur()->inscrire($this->nouvelUtilisateur(), $etablissement, 'un-mot-de-passe');

        $utilisateur = self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail('camille.martin@exemple.fr');
        self::assertNotNull($utilisateur);
        self::assertSame([Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
        self::assertNull($utilisateur->getEtablissement(), 'L\'établissement n\'est attribué qu\'à l\'acceptation (RG-15).');
        self::assertTrue($utilisateur->isActif());
        self::assertNotSame('un-mot-de-passe', $utilisateur->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, 'un-mot-de-passe'));

        $enAttente = self::getContainer()->get(DemandeClientRepository::class)->trouverEnAttente($utilisateur);
        self::assertNotNull($enAttente);
        self::assertSame($demande->getId(), $enAttente->getId());
        self::assertSame($etablissement->getId(), $enAttente->getEtablissement()->getId());
        self::assertEquals(new \DateTimeImmutable('2026-12-09 14:05:00'), $enAttente->getDateCreation());
    }

    public function testUnRoleOuUnEtablissementDejaPresentsSontRetires(): void
    {
        $utilisateur = $this->nouvelUtilisateur()
            ->setRoles([Utilisateur::ROLE_ADMIN])
            ->setEtablissement(EtablissementFactory::createOne());

        $this->inscripteur()->inscrire($utilisateur, EtablissementFactory::createOne(), 'un-mot-de-passe');

        self::assertSame([Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
        self::assertNull($utilisateur->getEtablissement());
    }

    public function testLesAdministrateursSontPrevenusDeLInscriptionEtDeLaDemande(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        UtilisateurFactory::new()->chef()->create();
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);

        $this->inscripteur()->inscrire($this->nouvelUtilisateur(), $etablissement, 'un-mot-de-passe');

        $utilisateur = self::getContainer()->get(UtilisateurRepository::class)->trouverParEmail('camille.martin@exemple.fr');
        self::assertNotNull($utilisateur);
        /** @var list<Notification> $notifications */
        $notifications = self::getContainer()->get(NotificationRepository::class)->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $notifications);
        [$inscription, $demande] = $notifications;

        self::assertSame($administrateur->getId(), $inscription->getDestinataire()->getId());
        self::assertSame(TypeNotification::NouvelleInscription, $inscription->getType());
        self::assertSame('Camille Martin s\'est inscrit', $inscription->getMessage());
        self::assertSame('/gestion/utilisateurs/'.$utilisateur->getId(), $inscription->getLien());

        self::assertSame($administrateur->getId(), $demande->getDestinataire()->getId());
        self::assertSame(TypeNotification::NouvelleDemande, $demande->getType());
        self::assertSame('Camille Martin demande à rejoindre CSP Bellerive', $demande->getMessage());
        self::assertSame('/gestion/demandes', $demande->getLien());
    }

    public function testRienNEstEnregistreSiUneEtapeEchoue(): void
    {
        UtilisateurFactory::new()->admin()->create();
        // Le message de la notification ne peut pas être traduit : l'échec survient après l'enregistrement du compte.
        $traducteur = $this->createStub(TranslatorInterface::class);
        $traducteur->method('trans')->willThrowException(new \RuntimeException('Panne'));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $horloge = self::getContainer()->get(ClockInterface::class);
        $inscripteur = new Inscripteur(
            $entityManager,
            self::getContainer()->get(UserPasswordHasherInterface::class),
            new Notificateur(self::getContainer()->get(UtilisateurRepository::class), $entityManager, $traducteur, $horloge, self::getContainer()->get(UrlGeneratorInterface::class)),
            self::getContainer()->get(DemandesClient::class),
            self::getContainer()->get(UrlGeneratorInterface::class),
        );

        try {
            $inscripteur->inscrire($this->nouvelUtilisateur(), EtablissementFactory::createOne(), 'un-mot-de-passe');
            self::fail('L\'exception aurait dû remonter.');
        } catch (\RuntimeException) {
        }

        $connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(1, (int) $connexion->fetchOne('SELECT COUNT(*) FROM utilisateur'), 'Seul l\'administrateur existe.');
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM demande_client'));
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM notification'));
    }

    private function inscripteur(): Inscripteur
    {
        return self::getContainer()->get(Inscripteur::class);
    }

    private function nouvelUtilisateur(): Utilisateur
    {
        return (new Utilisateur())->setPrenom('Camille')->setNom('Martin')->setEmail('Camille.Martin@exemple.fr');
    }
}
