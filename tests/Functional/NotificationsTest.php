<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Notifications internes (F2.2) : cloche, liste, ouverture, tout marquer comme lu, suppression. Chacun ne voit et ne
 * touche que ses notifications.
 */
final class NotificationsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    public function testLaClocheCompteEtMontreSeulementSesNotifications(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        NotificationFactory::createOne(['destinataire' => $administrateur, 'message' => 'Camille Martin s\'est inscrit']);
        NotificationFactory::createOne(['destinataire' => $administrateur, 'message' => 'Léa Durand s\'est inscrit']);
        NotificationFactory::new()->lue()->create(['destinataire' => $administrateur, 'message' => 'Déjà lue']);
        NotificationFactory::createOne(['message' => 'Pour un autre administrateur']);
        $this->navigateur->loginUser($administrateur, 'principal');

        $this->navigateur->request('GET', '/gestion');

        self::assertSelectorExists('.g-top .cloche .dot');
        self::assertSelectorExists('.cloche button[aria-label="Notifications, 2 non lues"]');
        self::assertSelectorCount(3, '#menu-notifications .notif');
        self::assertSelectorCount(2, '#menu-notifications .notif.unread');
        self::assertSelectorTextContains('#menu-notifications', 'Camille Martin s\'est inscrit');
        self::assertSelectorTextNotContains('#menu-notifications', 'Pour un autre administrateur');
        self::assertSelectorExists('#menu-notifications form[action="/notifications/tout-lu"]');
    }

    public function testLaClocheEstMontreeATousLesUtilisateursMemeSansNotification(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');

        $this->navigateur->request('GET', '/mon-compte');

        self::assertSelectorExists('.c-top .cloche button[aria-label="Notifications"]');
        self::assertSelectorNotExists('.cloche .dot');
        self::assertSelectorTextContains('#menu-notifications', 'Aucune notification pour le moment.');
        self::assertSelectorNotExists('#menu-notifications form[action="/notifications/tout-lu"]');
    }

    public function testLaClocheNeMontreQueLesCinqDernieres(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        foreach (range(1, 7) as $numero) {
            NotificationFactory::createOne([
                'destinataire' => $administrateur,
                'message' => 'Notification '.$numero,
                'dateCreation' => new \DateTimeImmutable('2026-12-0'.$numero.' 10:00'),
            ]);
        }
        $this->navigateur->loginUser($administrateur, 'principal');

        $this->navigateur->request('GET', '/gestion');

        self::assertSelectorCount(5, '#menu-notifications .notif');
        self::assertSelectorTextContains('#menu-notifications .notif', 'Notification 7');
        self::assertSelectorExists('.cloche button[aria-label="Notifications, 7 non lues"]');
    }

    public function testLaListeMontreSeulementSesNotificationsDeLaPlusRecenteALaPlusAncienne(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        NotificationFactory::new()->lue()->create(['destinataire' => $administrateur, 'message' => 'Ancienne', 'dateCreation' => new \DateTimeImmutable('2026-12-01 09:00')]);
        NotificationFactory::createOne(['destinataire' => $administrateur, 'message' => 'Récente', 'dateCreation' => new \DateTimeImmutable('2026-12-09 14:05')]);
        NotificationFactory::createOne(['message' => 'Pour un autre administrateur']);
        $this->navigateur->loginUser($administrateur, 'principal');

        $page = $this->navigateur->request('GET', '/notifications');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.g-side', 'mise en page de la gestion pour un administrateur');
        self::assertSelectorTextContains('h1', 'Notifications');
        self::assertSelectorTextContains('.g-head', '1 notification non lue');
        self::assertSame(['Récente', 'Ancienne'], $page->filter('.notif-list .notif b')->each(static fn ($noeud): string => $noeud->text()));
        self::assertSelectorTextContains('.notif-list .notif.unread small', '9 déc. à 14 h 05');
        self::assertSelectorTextNotContains('.notif-list', 'Pour un autre administrateur');
    }

    public function testUnUtilisateurQuiNEstPasEncoreClientConsulteSesNotificationsDansLEspaceClient(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');

        $this->navigateur->request('GET', '/notifications');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.c-top');
        self::assertSelectorNotExists('.g-side');
        self::assertSelectorTextContains('.empty h2', 'Aucune notification');
        self::assertSelectorTextContains('.page-head', 'Toutes vos notifications sont lues.');
    }

    public function testLaListeEstPaginee(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        NotificationFactory::createMany(25, ['destinataire' => $administrateur]);
        $this->navigateur->loginUser($administrateur, 'principal');

        $this->navigateur->request('GET', '/notifications');
        self::assertSelectorCount(20, '.notif-list li');
        self::assertSelectorTextContains('.pager', 'Page 1 sur 2');

        $this->navigateur->request('GET', '/notifications?page=2');
        self::assertSelectorCount(5, '.notif-list li');

        $this->navigateur->request('GET', '/notifications?page=99');
        self::assertSelectorTextContains('.pager', 'Page 2 sur 2', 'une page trop grande montre la dernière');

        $this->navigateur->request('GET', '/notifications?page=-3');
        self::assertSelectorTextContains('.pager', 'Page 1 sur 2');
    }

    public function testOuvrirUneNotificationLaMarqueLueEtMeneASonLien(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $notification = NotificationFactory::createOne(['destinataire' => $administrateur, 'lien' => '/mon-compte']);
        $this->navigateur->loginUser($administrateur, 'principal');
        $page = $this->navigateur->request('GET', '/notifications');

        $this->navigateur->submit($page->filter('.notif-list form[action="/notifications/'.$notification->getId().'/ouvrir"]')->form());

        self::assertResponseRedirects('/mon-compte');
        self::assertTrue($this->relire($notification)->isLue());
    }

    public function testUneNotificationSansLienOuAvecUnLienExterneMeneALaListe(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $sansLien = NotificationFactory::createOne(['destinataire' => $administrateur, 'lien' => null]);
        $externe = NotificationFactory::createOne(['destinataire' => $administrateur, 'lien' => '//exemple.com/piege']);
        $this->navigateur->loginUser($administrateur, 'principal');
        $jeton = $this->jeton();

        $this->navigateur->request('POST', '/notifications/'.$sansLien->getId().'/ouvrir', ['_token' => $jeton]);
        self::assertResponseRedirects('/notifications');

        $this->navigateur->request('POST', '/notifications/'.$externe->getId().'/ouvrir', ['_token' => $jeton]);
        self::assertResponseRedirects('/notifications');
        self::assertTrue($this->relire($externe)->isLue());
    }

    public function testOnNePeutNiOuvrirNiSupprimerLaNotificationDUnAutre(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        NotificationFactory::createOne(['destinataire' => $administrateur]);
        $dUnAutre = NotificationFactory::createOne();
        $this->navigateur->loginUser($administrateur, 'principal');
        $jeton = $this->jeton();

        $this->navigateur->request('POST', '/notifications/'.$dUnAutre->getId().'/ouvrir', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(403);

        $this->navigateur->request('POST', '/notifications/'.$dUnAutre->getId().'/supprimer', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(403);

        $relue = $this->relire($dUnAutre);
        self::assertFalse($relue->isLue());
    }

    public function testUneNotificationInexistanteDonneUne404(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        NotificationFactory::createOne(['destinataire' => $administrateur]);
        $this->navigateur->loginUser($administrateur, 'principal');

        $this->navigateur->request('POST', '/notifications/999999/ouvrir', ['_token' => $this->jeton()]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testLesActionsExigentUnJetonValideEtLaMethodePost(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $notification = NotificationFactory::createOne(['destinataire' => $administrateur]);
        $this->navigateur->loginUser($administrateur, 'principal');
        $id = $notification->getId();

        foreach (['/notifications/'.$id.'/ouvrir', '/notifications/tout-lu', '/notifications/'.$id.'/supprimer'] as $action) {
            $this->navigateur->request('POST', $action, ['_token' => 'faux']);
            self::assertResponseStatusCodeSame(403, $action);

            $this->navigateur->request('GET', $action);
            self::assertResponseStatusCodeSame(405, $action);
        }

        self::assertFalse($this->relire($notification)->isLue());
    }

    public function testToutMarquerCommeLuNeTouchePasAuxNotificationsDesAutres(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $siennes = NotificationFactory::createMany(3, ['destinataire' => $administrateur]);
        $dUnAutre = NotificationFactory::createOne();
        $this->navigateur->loginUser($administrateur, 'principal');
        $jeton = $this->jeton();

        $this->navigateur->request('POST', '/notifications/tout-lu', ['_token' => $jeton], [], ['HTTP_REFERER' => 'http://localhost/gestion?onglet=1']);

        self::assertResponseRedirects('/gestion?onglet=1', message: 'retour à la page d\'origine');
        foreach ($siennes as $notification) {
            self::assertTrue($this->relire($notification)->isLue());
        }
        self::assertFalse($this->relire($dUnAutre)->isLue());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Notifications marquées comme lues.');
        self::assertSelectorNotExists('.cloche .dot');
    }

    public function testLeRetourNeMenePasHorsDuSite(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        NotificationFactory::createOne(['destinataire' => $administrateur]);
        $this->navigateur->loginUser($administrateur, 'principal');
        $jeton = $this->jeton();

        foreach (['https://exemple.com/gestion', 'http://localhost//exemple.com', ''] as $origine) {
            $this->navigateur->request('POST', '/notifications/tout-lu', ['_token' => $jeton], [], ['HTTP_REFERER' => $origine]);
            self::assertResponseRedirects('/notifications', message: $origine);
        }
    }

    public function testSupprimerUneNotification(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $notification = NotificationFactory::createOne(['destinataire' => $administrateur, 'message' => 'À supprimer']);
        $gardee = NotificationFactory::createOne(['destinataire' => $administrateur, 'message' => 'À garder']);
        $id = $notification->getId();
        $this->navigateur->loginUser($administrateur, 'principal');
        $page = $this->navigateur->request('GET', '/notifications');

        $this->navigateur->submit($page->filter('form[action="/notifications/'.$id.'/supprimer"]')->form());

        self::assertResponseRedirects('/notifications');
        self::assertNull($this->depot()->find($id));
        self::assertNotNull($this->depot()->find($gardee->getId()));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Notification supprimée.');
        self::assertSelectorTextNotContains('.notif-list', 'À supprimer');
    }

    public function testLesNotificationsExigentDEtreConnecte(): void
    {
        $notification = NotificationFactory::createOne();

        $this->navigateur->request('GET', '/notifications');
        self::assertResponseRedirects('/connexion');

        $this->navigateur->request('POST', '/notifications/'.$notification->getId().'/supprimer', ['_token' => 'faux']);
        self::assertResponseRedirects('/connexion');
        self::assertNotNull($this->depot()->find($notification->getId()));
    }

    /** Jeton CSRF des actions, lu dans la cloche de « Mon compte » : l'utilisateur doit avoir au moins une notification. */
    private function jeton(): string
    {
        $page = $this->navigateur->request('GET', '/mon-compte');

        return (string) $page->filter('#menu-notifications input[name="_token"], .notif-list input[name="_token"]')->first()->attr('value');
    }

    private function relire(Notification $notification): Notification
    {
        $relue = $this->depot()->find($notification->getId());
        self::assertNotNull($relue);
        self::getContainer()->get('doctrine')->getManager()->refresh($relue);

        return $relue;
    }

    private function depot(): NotificationRepository
    {
        return self::getContainer()->get(NotificationRepository::class);
    }
}
