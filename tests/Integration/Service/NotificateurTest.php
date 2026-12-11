<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Repository\NotificationRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Notificateur;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Notificateur (F2.2, §9) : destinataires selon le type, les rôles, l'état du compte et les préférences. */
final class NotificateurTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testUneInscriptionNeVaQuAuxAdministrateursActifs(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 14:05:00'));
        $administrateur = UtilisateurFactory::new()->admin()->create();
        UtilisateurFactory::new()->admin()->inactif()->create();
        UtilisateurFactory::new()->chef()->create();
        UtilisateurFactory::new()->client()->create();
        UtilisateurFactory::createOne();

        $nombre = $this->notifier(TypeNotification::NouvelleInscription, ['%utilisateur%' => 'Camille Martin'], '/gestion/utilisateurs/7');

        self::assertSame(1, $nombre);
        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        $notification = $notifications[0];
        self::assertSame($administrateur->getId(), $notification->getDestinataire()->getId());
        self::assertSame(TypeNotification::NouvelleInscription, $notification->getType());
        self::assertSame('Camille Martin s\'est inscrit', $notification->getMessage());
        self::assertSame('/gestion/utilisateurs/7', $notification->getLien());
        self::assertEquals(new \DateTimeImmutable('2026-12-09 14:05:00'), $notification->getDateCreation());
        self::assertFalse($notification->isLue());
    }

    public function testUneCommandeVaAuxChefsEtAuxAdministrateurs(): void
    {
        $chef = UtilisateurFactory::new()->chef()->create();
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $chefAdministrateur = UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_CHEF, Utilisateur::ROLE_ADMIN]]);
        UtilisateurFactory::new()->chef()->inactif()->create();
        UtilisateurFactory::new()->client()->create();

        $nombre = $this->notifier(TypeNotification::CommandeAnnulee, [
            '%utilisateur%' => 'Camille Martin',
            '%date%' => 'jeudi 10 décembre',
            '%periode%' => 'déjeuner',
        ]);

        self::assertSame(3, $nombre);
        self::assertSame(
            [$chef->getId(), $administrateur->getId(), $chefAdministrateur->getId()],
            array_map(static fn (Notification $notification): ?int => $notification->getDestinataire()->getId(), $this->notifications()),
        );
        self::assertSame('Camille Martin a annulé sa commande du jeudi 10 décembre déjeuner', $this->notifications()[0]->getMessage());
        self::assertNull($this->notifications()[0]->getLien());
    }

    public function testUnTypeDesactiveDansLesPreferencesNEstPasCree(): void
    {
        UtilisateurFactory::new()->admin()->create()->setNotificationsActivees([TypeNotification::NouvelleInscription]);
        $recoitTout = UtilisateurFactory::new()->admin()->create();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier(TypeNotification::NouvelleDemande, ['%utilisateur%' => 'Camille Martin', '%etablissement%' => 'Caserne de Nice']);

        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame($recoitTout->getId(), $notifications[0]->getDestinataire()->getId());
        self::assertSame('Camille Martin demande à rejoindre Caserne de Nice', $notifications[0]->getMessage());
    }

    public function testPersonneNeRecoitUnTypeQueToutLeMondeADesactive(): void
    {
        UtilisateurFactory::new()->chef()->create()->setNotificationsActivees([]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame(0, $this->notifier(TypeNotification::CommandeValidee, ['%utilisateur%' => 'A', '%date%' => 'B', '%periode%' => 'C']));
        self::assertSame([], $this->notifications());
    }

    public function testLesNotificationsSontEnregistreesParLAppelant(): void
    {
        UtilisateurFactory::new()->admin()->create();
        $notificateur = $this->notificateur();

        $notificateur->notifier(TypeNotification::NouvelleInscription, ['%utilisateur%' => 'Camille Martin']);

        self::assertSame(0, self::getContainer()->get(NotificationRepository::class)->count([]), 'rien en base avant le flush de l\'appelant');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertSame(1, self::getContainer()->get(NotificationRepository::class)->count([]));
    }

    public function testUnMessageTropLongEstTronqueA255Caracteres(): void
    {
        UtilisateurFactory::new()->admin()->create();

        $this->notifier(TypeNotification::NouvelleInscription, ['%utilisateur%' => str_repeat('é', 300)]);

        $message = $this->notifications()[0]->getMessage();
        self::assertSame(255, mb_strlen($message));
        self::assertStringEndsWith('…', $message);
    }

    /** @return iterable<string, array{TypeNotification}> */
    public static function types(): iterable
    {
        foreach (TypeNotification::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    #[DataProvider('types')]
    public function testChaqueTypeAUnMessageCompletEnFrancais(TypeNotification $type): void
    {
        UtilisateurFactory::createOne(['roles' => [Utilisateur::ROLE_ADMIN]]);

        $this->notifier($type, ['%utilisateur%' => 'Camille Martin', '%etablissement%' => 'Nice', '%date%' => 'jeudi 10 décembre', '%periode%' => 'déjeuner']);

        $message = $this->notifications()[0]->getMessage();
        self::assertStringStartsWith('Camille Martin ', $message);
        self::assertStringNotContainsString('%', $message);
        self::assertStringNotContainsString('notification.', $message);
    }

    /** @param array<string, string> $parametres */
    private function notifier(TypeNotification $type, array $parametres, ?string $lien = null): int
    {
        $nombre = $this->notificateur()->notifier($type, $parametres, $lien);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $nombre;
    }

    /** Construit avec les services de l'application (inutilisé avant F2.3, le service est retiré du conteneur). */
    private function notificateur(): Notificateur
    {
        $conteneur = self::getContainer();

        return new Notificateur(
            $conteneur->get(UtilisateurRepository::class),
            $conteneur->get(EntityManagerInterface::class),
            $conteneur->get(TranslatorInterface::class),
            Clock::get(),
            $conteneur->get(UrlGeneratorInterface::class),
        );
    }

    /** @return list<Notification> */
    private function notifications(): array
    {
        return self::getContainer()->get(NotificationRepository::class)->findBy([], ['destinataire' => 'ASC']);
    }
}
