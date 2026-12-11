<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Accueil du client (F4.1) : accès réservé aux clients validés (critère), salutation, prochain repas, prochaine clôture
 * et son compte à rebours (critère : données du contrôleur Stimulus), bandeau « Cette semaine », notifications.
 * Un mercredi, 16 décembre 2026.
 */
final class AccueilClientTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
    }

    public function testUnVisiteurAnonymeEstEnvoyeALaConnexion(): void
    {
        $this->navigateur->request('GET', '/');

        self::assertResponseRedirects('/connexion');
    }

    /** Critère de F4.1 : un utilisateur non client est redirigé vers « Mon compte ». */
    public function testUnUtilisateurNonClientEstEnvoyeSurMonCompte(): void
    {
        $comptes = [
            UtilisateurFactory::createOne(),
            UtilisateurFactory::new()->client(EtablissementFactory::new()->inactif()->create())->create(),
            UtilisateurFactory::createOne(['roles' => [], 'etablissement' => EtablissementFactory::new()]),
            UtilisateurFactory::new()->admin()->create(),
        ];
        foreach ($comptes as $compte) {
            $this->navigateur->loginUser($compte, 'principal');
            $this->navigateur->request('GET', '/');
            self::assertResponseRedirects('/mon-compte');
        }
    }

    public function testLAccueilDUnClient(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $client = UtilisateurFactory::new()->client($magnan)->create(['prenom' => 'Lucie']);
        $plats = CategoriePlatFactory::createOne(['libelle' => 'Plats', 'position' => 1]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 2]);
        $tarte = PlatFactory::createOne(['libelle' => 'Tarte aux pommes', 'categorie' => $desserts]);
        $daube = PlatFactory::createOne(['libelle' => 'Daube niçoise', 'categorie' => $plats]);
        $jeudi = RepasFactory::new()->publie()->avecPlats($tarte, $daube)->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Soupe au pistou']))->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $diner]);
        $commande = CommandeFactory::new()->avecPlats(...$jeudi->getPlatsProposes()->toArray())->create(['utilisateur' => $client, 'repas' => $jeudi]);
        NotificationFactory::createOne(['destinataire' => $client, 'message' => 'Votre commande du jeudi est enregistrée']);
        $this->navigateur->loginUser($client, 'principal');

        $page = $this->navigateur->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.hero-hello h1', 'Bonjour Lucie');
        self::assertSelectorTextContains('.hero-hello p', 'Caserne Magnan');
        self::assertSelectorTextContains('.next-meal h2', 'Demain, déjeuner');
        self::assertSelectorTextContains('.next-meal h2 span', 'jeudi 17 décembre · 12 h 00');
        self::assertSame([['Plats', 'PlatsDaube niçoise'], ['Desserts', 'DessertsTarte aux pommes']], $page->filter('.nm-list li')->each(static fn ($li): array => [$li->filter('span')->text(), $li->text()]), 'Dans l\'ordre des catégories.');
        self::assertSelectorTextContains('.nm-foot .chip', 'Brouillon');
        self::assertSame('/mes-commandes/'.$commande->getId(), $page->filter('.nm-foot a')->attr('href'), 'Détail de la commande (F4.5).');
        self::assertSelectorExists('.next-meal .nm-pic .visuel-plat');

        $compte = $page->filter('.deadline time[data-controller="compte-a-rebours"]');
        self::assertCount(1, $compte, 'Critère : le compte à rebours est confié au contrôleur Stimulus.');
        self::assertSame('dans 10 h 0 min', $compte->text(), 'Jeudi soir ferme mercredi à 19 h.');
        self::assertSame('2026-12-16T19:00:00+01:00', $compte->attr('data-compte-a-rebours-fin-value'));
        self::assertSame(['jours' => 'dans %j% j %h% h', 'heures' => 'dans %h% h %m% min', 'minutes' => 'dans %m% min %s% s', 'clos' => 'Clos'], json_decode((string) $compte->attr('data-compte-a-rebours-formats-value'), true));
        self::assertSelectorTextContains('.deadline', 'Jeudi 17 décembre, dîner.');
        self::assertSelectorTextContains('.deadline', 'Commandes acceptées jusqu\'au mercredi 16 décembre à 19 h 00.');
        self::assertSelectorTextContains('.dl-pdj', 'Soupe au pistou');
        self::assertSelectorTextContains('.deadline a.btn[href="/menus/2026-12-17/'.$diner->getId().'"]', 'Composer ce repas', 'F4.3 : vers la composition du repas.');

        $jours = $page->filter('.week-strip .day-tile');
        self::assertCount(7, $jours);
        self::assertSame('date', $jours->eq(2)->attr('aria-current'), 'Mercredi est aujourd\'hui.');
        self::assertSame(['Déjeuner Brouillon', 'Dîner À commander'], $jours->eq(3)->filter('.dt-s')->each(static fn ($s): string => (string) preg_replace('/\s+/', ' ', trim($s->text()))));
        self::assertSame(['Déjeuner Menu à venir', 'Dîner Menu à venir'], $jours->eq(4)->filter('.dt-s')->each(static fn ($s): string => (string) preg_replace('/\s+/', ' ', trim($s->text()))));
        self::assertSame('/menus/2026-12-17/'.$diner->getId(), $jours->eq(3)->filter('a.dt-d')->attr('href'), 'F4.3 : le jour ouvre la première période à commander.');
        self::assertCount(0, $jours->eq(4)->filter('a'), 'Pas de menu, pas de lien.');

        self::assertSelectorTextContains('.accueil-notifs', 'Votre commande du jeudi est enregistrée');
        self::assertSelectorExists('.sec-head a[href="/notifications"]');
    }

    public function testLAccueilSansCommandeNiRepasOuvert(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 18:30', new \DateTimeZone('Europe/Paris')));
        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(['prenom' => 'Lucie']), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.hero-hello h1', 'Bonsoir Lucie');
        self::assertSelectorTextContains('.next-meal.empty-next', 'Aucun repas commandé pour les prochains jours');
        self::assertSelectorTextContains('.deadline', 'Aucun autre repas n\'est ouvert à la commande pour le moment.');
        self::assertSelectorNotExists('[data-controller="compte-a-rebours"]');
        self::assertSelectorTextContains('.empty', 'Aucune information');
        self::assertSelectorNotExists('.sec-head a[href="/notifications"]');
    }
}
