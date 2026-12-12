<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Notification;
use App\Entity\Periode;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Enum\TypeNotification;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mes commandes (F4.5), un mercredi 16 décembre 2026 à 9 h (heure de Paris), déjeuners à 12 h avec 24 h de délai :
 * accès, navigation, onglets et compteurs, regroupement par semaine, états, pagination (critère), détail d'une commande
 * dans un dialogue ou seul, commandes d'autrui introuvables (RG-10, critère) ; actions et annulation (F4.6).
 */
final class MesCommandesTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;
    private Utilisateur $client;
    private Etablissement $magnan;
    private Periode $dejeuner;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->client = UtilisateurFactory::new()->client($this->magnan)->create();
    }

    public function testUnVisiteurAnonymeEstEnvoyeALaConnexion(): void
    {
        $commande = $this->commande('2026-12-17', 'validee');
        foreach (['/mes-commandes', '/mes-commandes/'.$commande->getId()] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/connexion');
        }
    }

    public function testUnUtilisateurNonClientEstEnvoyeSurMonCompte(): void
    {
        foreach ([UtilisateurFactory::createOne(), UtilisateurFactory::new()->admin()->create()] as $compte) {
            $this->navigateur->loginUser($compte, 'principal');
            $this->navigateur->request('GET', '/mes-commandes');
            self::assertResponseRedirects('/mon-compte');
        }
    }

    public function testLesCommandesAVenir(): void
    {
        $jeudi = $this->commande('2026-12-17', 'validee');
        $this->commande('2026-12-16', 'brouillon');
        $this->commande('2026-12-18', 'brouillon');
        $this->commande('2026-12-21', 'validee', publie: false);
        $this->commande('2026-12-15', 'validee');
        $this->commande('2026-12-10', 'annulee');
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/mes-commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Mes commandes');
        self::assertSelectorTextContains('.page-head .muted', '1 repas servi ces trois dernières semaines');
        self::assertSelectorTextContains('.c-nav a[aria-current="page"]', 'Mes commandes');
        self::assertSame(['À venir 4', 'Passées 1', 'Annulées 1'], $page->filter('.tabs a')->each(static fn ($a): string => $a->text()));
        self::assertSelectorTextContains('.tabs a[aria-current="page"]', 'À venir');

        self::assertSame(['Semaine du 14 au 20 décembre', 'Semaine du 21 au 27 décembre'], $page->filter('.og > h2')->each(static fn ($h): string => $h->text()));
        $lignes = $page->filter('.ol');
        self::assertCount(4, $lignes);
        self::assertStringContainsString('Mercredi 16 décembre · Déjeuner 12 h 00', $lignes->eq(0)->filter('.ol-t')->text());
        self::assertSame('Non validée à temps', $lignes->eq(0)->filter('.ol-side .chip')->text(), 'RG-11.');
        self::assertSame('Daube 17 · Flan 17', $lignes->eq(1)->filter('.ol-d')->text(), 'Plats dans l\'ordre des catégories.');
        self::assertSame('Validée', $lignes->eq(1)->filter('.ol-side .chip')->text());
        self::assertSame('/mes-commandes/'.$jeudi->getId(), $lignes->eq(1)->filter('.ol-body')->attr('href'));
        self::assertSame('detail-commande', $lignes->eq(1)->filter('.ol-body')->attr('data-turbo-frame'));
        self::assertSame(['Brouillon', 'Voir le panier'], [$lignes->eq(2)->filter('.chip')->text(), $lignes->eq(2)->filter('.ol-side a')->text()]);
        self::assertSame('/panier', $lignes->eq(2)->filter('.ol-side a')->attr('href'));
        self::assertSame(['Menu retiré', 'Validée'], $lignes->eq(3)->filter('.chip')->each(static fn ($c): string => $c->text()), 'Repas dépublié (décision de F4.5).');
        self::assertSelectorExists('dialog.drawer turbo-frame#detail-commande');
        self::assertSelectorNotExists('.pager');
    }

    public function testLesCommandesPasseesEtAnnulees(): void
    {
        $this->commande('2026-12-15', 'validee');
        $this->commande('2026-12-14', 'brouillon');
        $annulee = $this->commande('2026-12-18', 'annulee');
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=passees');
        self::assertSelectorTextContains('.tabs a[aria-current="page"]', 'Passées');
        self::assertSame(['Validée', 'Non validée à temps'], $page->filter('.ol-side .chip')->each(static fn ($c): string => $c->text()), 'Du plus récent au plus ancien.');
        self::assertSelectorNotExists('.ol-side a', 'Un brouillon passé ne mène plus au panier.');

        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=annulees');
        self::assertSelectorTextContains('.tabs a[aria-current="page"]', 'Annulées');
        self::assertCount(1, $page->filter('.ol.cancel'));
        self::assertSame('/mes-commandes/'.$annulee->getId(), $page->filter('.ol-body')->attr('href'));

        $this->navigateur->request('GET', '/mes-commandes?onglet=inconnu');
        self::assertSelectorTextContains('.tabs a[aria-current="page"]', 'À venir', 'Onglet inconnu : « À venir ».');
    }

    public function testLesEtatsVides(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');
        foreach (['' => 'Aucun repas à venir', '?onglet=passees' => 'Aucun repas passé', '?onglet=annulees' => 'Aucune annulation'] as $parametre => $titre) {
            $this->navigateur->request('GET', '/mes-commandes'.$parametre);
            self::assertSelectorTextContains('.empty', $titre);
        }
        self::assertSelectorTextContains('.page-head .muted', 'Aucun repas servi ces trois dernières semaines');
        $this->navigateur->request('GET', '/mes-commandes');
        self::assertSelectorExists('.empty a[href="/menus"]');
    }

    /** Critère : pagination des commandes passées, l'onglet conservé dans l'adresse. */
    public function testLesCommandesPasseesSontPaginees(): void
    {
        $date = new \DateTimeImmutable('2026-12-15');
        for ($i = 0; $i < 22; ++$i) {
            $this->commande($date->modify("-$i days")->format('Y-m-d'), 'validee');
        }
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=passees');
        self::assertCount(20, $page->filter('.ol'));
        self::assertSelectorTextContains('.pager', 'Page 1 sur 2');
        self::assertSame('/mes-commandes?onglet=passees&page=2', $page->filter('.pager a[rel="next"]')->attr('href'));

        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=passees&page=2');
        self::assertCount(2, $page->filter('.ol'));
        self::assertStringContainsString('Mardi 24 novembre', $page->filter('.ol')->last()->text());

        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=passees&page=7');
        self::assertCount(2, $page->filter('.ol'), 'Au-delà de la dernière page : la dernière.');
    }

    public function testLeDetailDUneCommande(): void
    {
        $commande = $this->commande('2026-12-17', 'validee', ['remarque' => 'Sans sel']);
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.c-nav a[aria-current="page"]', 'Mes commandes');
        self::assertSelectorExists('turbo-frame#detail-commande .order-detail', 'Trame reprise par le dialogue de la liste.');
        self::assertSelectorTextContains('.order-detail .eyebrow', 'Commande n° '.$commande->getId());
        self::assertSelectorTextContains('.order-detail h1', 'Jeudi 17 décembre · Déjeuner');
        self::assertSelectorTextContains('.od-head', 'Validée');
        self::assertSelectorTextContains('.od-head', 'Caserne Magnan · 12 h 00');
        self::assertSame(['PlatsDaube 17', 'DessertsFlan 17'], $page->filter('.od-list li')->each(static fn ($li): string => $li->text()), 'Plats par catégorie, dans l\'ordre.');
        self::assertSelectorTextContains('.od-meta', '« Sans sel »');
        self::assertSame(['Commande créée', 'Commande validée'], $page->filter('.timeline li b')->each(static fn ($b): string => $b->text()));
        self::assertSelectorTextContains('.timeline', 'Mercredi 16 décembre à 9 h 00');
        self::assertSelectorTextContains('.m-body > p.small', 'Modifiable jusqu\'au mercredi 16 décembre à 12 h 00.');
        self::assertSame('/mes-commandes', $page->filter('.fiche-retour a')->attr('href'));
    }

    public function testLeDetailDUneCommandeNonValideeATemps(): void
    {
        $commande = $this->commande('2026-12-16', 'brouillon');
        $this->navigateur->loginUser($this->client, 'principal');

        $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());

        self::assertSelectorTextContains('.od-head', 'Non validée à temps');
        self::assertSelectorTextContains('.m-body > p.small', 'ce repas ne sera pas servi');
        self::assertSelectorTextNotContains('.m-body', 'Modifiable');
    }

    /**
     * Revue de F4.5 : « Modifiable jusqu'au … » seulement si la commande peut l'être (CommandeVoter::MODIFIER) : ni
     * après la date limite (RG-9), ni annulée, ni quand le menu a été retiré (repas plus réservable, RG-3).
     */
    public function testLeDetailNAnnonceUneModificationQueSiElleEstPossible(): void
    {
        $close = $this->commande('2026-12-16', 'validee');
        $annulee = $this->commande('2026-12-18', 'annulee');
        $retiree = $this->commande('2026-12-19', 'validee', publie: false);
        $this->navigateur->loginUser($this->client, 'principal');

        foreach (['Date limite atteinte' => $close, 'Annulée' => $annulee, 'Menu retiré' => $retiree] as $cas => $commande) {
            $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());
            self::assertResponseIsSuccessful();
            self::assertSelectorTextNotContains('.m-body', 'Modifiable', $cas.'.');
        }
        self::assertSelectorTextContains('.od-head', 'Menu retiré');
    }

    /**
     * F4.6 : « Modifier » (CommandeVoter::MODIFIER), « Annuler » (commande validée, CommandeVoter::ANNULER, décision 1),
     * « Recommander » (commande annulée d'un repas réservable, décision 3) ; aucune action après la date limite.
     */
    public function testLesActionsDesCommandes(): void
    {
        $validee = $this->commande('2026-12-17', 'validee');
        $brouillon = $this->commande('2026-12-18', 'brouillon');
        $retiree = $this->commande('2026-12-19', 'validee', publie: false);
        $close = $this->commande('2026-12-16', 'validee');
        $annulee = $this->commande('2026-12-20', 'annulee');
        $this->commande('2026-12-21', 'annulee', publie: false);
        $periode = $this->dejeuner->getId();
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/mes-commandes');
        $actions = $page->filter('.ol')->each(static fn ($ligne): array => $ligne->filter('.ol-side a, .ol-side .dialogue > span button')->each(static fn ($a): string => $a->text()));
        self::assertSame([[], ['Modifier', 'Annuler'], ['Voir le panier', 'Modifier'], ['Annuler']], $actions, 'Close ; validée ; brouillon ; menu retiré.');
        $ligne = $page->filter('.ol')->eq(1);
        self::assertSame('/menus/2026-12-17/'.$periode, $ligne->filter('.ol-acts a')->attr('href'));
        self::assertSame('/mes-commandes/'.$validee->getId().'/annuler', $ligne->filter('dialog form')->attr('action'));
        self::assertSelectorTextContains('#annuler-'.$validee->getId().' .m-body', 'Votre déjeuner du jeudi 17 décembre sera annulé');
        self::assertSelectorNotExists('#annuler-'.$brouillon->getId());

        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=annulees');
        $actions = $page->filter('.ol')->each(static fn ($ligne): array => $ligne->filter('.ol-side a')->each(static fn ($a): string => $a->text()));
        self::assertSame([[], ['Recommander']], $actions, 'Du plus récent au plus ancien : menu retiré ; repas réservable.');
        self::assertSame('/menus/2026-12-20/'.$periode, $page->filter('.ol-side a')->attr('href'));

        $pieds = [];
        foreach (['validée' => $validee, 'menu retiré' => $retiree, 'annulée' => $annulee, 'close' => $close, 'brouillon' => $brouillon] as $cas => $commande) {
            $page = $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());
            $pieds[$cas] = $page->filter('.m-foot > a, .m-foot > .dialogue > span button')->each(static fn ($a): string => $a->text());
        }
        self::assertSame([
            'validée' => ['Annuler ce repas', 'Modifier'],
            'menu retiré' => ['Annuler ce repas'],
            'annulée' => ['Recommander'],
            'close' => [],
            'brouillon' => ['Modifier'],
        ], $pieds);
        self::assertSelectorTextContains('.m-body > p.small', 'Modifiable jusqu\'au jeudi 17 décembre à 12 h 00.');
        $this->navigateur->request('GET', '/mes-commandes/'.$retiree->getId());
        self::assertSelectorTextContains('.m-body > p.small', 'Annulable jusqu\'au vendredi 18 décembre à 12 h 00.');
        self::assertSame('_top', $page->filter('turbo-frame#detail-commande')->attr('target'), 'Depuis le dialogue, toute la page suit.');
    }

    /**
     * F4.6 : une période suspendue retire le menu (RG-19) ; la composition ne le montre plus, donc ni « Modifier » ni
     * « Recommander » (RepasVoter ne regarde pas la période), mais l'annulation reste possible avant la date limite.
     */
    public function testUnMenuDUnePeriodeSuspendueSAnnuleSansSeModifier(): void
    {
        $validee = $this->commande('2026-12-17', 'validee');
        $annulee = $this->commande('2026-12-18', 'annulee');
        $this->dejeuner->setActif(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/mes-commandes');
        self::assertSame(['Annuler'], $page->filter('.ol-side a, .ol-side .dialogue > span button')->each(static fn ($a): string => $a->text()));
        $page = $this->navigateur->request('GET', '/mes-commandes?onglet=annulees');
        self::assertSelectorNotExists('.ol-side a');

        $page = $this->navigateur->request('GET', '/mes-commandes/'.$validee->getId());
        self::assertSame(['Annuler ce repas'], $page->filter('.m-foot > a, .m-foot > .dialogue > span button')->each(static fn ($a): string => $a->text()));
        self::assertSelectorTextContains('.m-body > p.small', 'Annulable jusqu\'au');
        $this->navigateur->request('GET', '/mes-commandes/'.$annulee->getId());
        self::assertSelectorNotExists('.m-foot');
    }

    /** F4.6 : annulation confirmée, commande dans « Annulées », chefs et administrateurs notifiés (§9). */
    public function testAnnulerUneCommande(): void
    {
        $commande = $this->commande('2026-12-17', 'validee');
        UtilisateurFactory::new()->chef()->create();
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());

        $this->navigateur->submit($page->filter('.m-foot dialog form')->form());

        self::assertResponseRedirects('/mes-commandes');
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Repas du jeudi 17 décembre · Déjeuner annulé.');
        self::assertSame(['À venir 0', 'Passées 0', 'Annulées 1'], $page->filter('.tabs a')->each(static fn ($a): string => $a->text()));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame(StatutCommande::Annulee, $entityManager->find(Commande::class, $commande->getId())?->getStatut());
        self::assertSame(1, $entityManager->getRepository(Notification::class)->count(['type' => TypeNotification::CommandeAnnulee]));

        $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());
        self::assertSame(['Commande créée', 'Commande validée', 'Commande annulée'], $this->navigateur->getCrawler()->filter('.timeline li b')->each(static fn ($b): string => $b->text()));
    }

    /**
     * Critère : une requête directe d'annulation après la date limite est refusée (403, RG-9, D-3) ; de même une commande
     * déjà annulée ; un brouillon (décision 1), la commande d'un autre ou inexistante sont introuvables (404, RG-10) ;
     * jeton invalide : 403. Rien n'est annulé.
     */
    public function testUneAnnulationInterditeEstRefusee(): void
    {
        $validee = $this->commande('2026-12-17', 'validee');
        $brouillon = $this->commande('2026-12-18', 'brouillon');
        $annulee = $this->commande('2026-12-19', 'annulee');
        $autre = UtilisateurFactory::new()->client($this->magnan)->create();
        $sienne = CommandeFactory::new()->validee()->create(['utilisateur' => $autre, 'repas' => $validee->getRepas()]);
        $adresse = static fn (Commande|int $commande): string => '/mes-commandes/'.($commande instanceof Commande ? $commande->getId() : $commande).'/annuler';
        // Moins de 30 minutes avant la date limite : la session n'expire pas en l'attendant (F6.1).
        self::mockTime(new \DateTimeImmutable('2026-12-16 11:45', new \DateTimeZone('Europe/Paris')));

        $this->navigateur->request('POST', $adresse($validee));
        self::assertResponseRedirects('/connexion', message: 'Anonyme.');
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');
        $this->navigateur->request('POST', $adresse($validee));
        self::assertResponseRedirects('/mon-compte', message: 'Pas client (RepasVoter::CONSULTER).');

        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', '/mes-commandes');
        $jeton = (string) $page->filter('dialog form input[name="_token"]')->attr('value');

        $this->navigateur->request('POST', $adresse($validee), ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton invalide.');
        foreach (['Brouillon' => $brouillon, 'D\'un autre client' => $sienne, 'Inexistante' => 999999] as $cas => $commande) {
            $this->navigateur->request('POST', $adresse($commande), ['_token' => $jeton]);
            self::assertResponseStatusCodeSame(404, $cas.'.');
        }
        $this->navigateur->request('POST', $adresse($annulee), ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(403, 'Déjà annulée.');

        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));
        $this->navigateur->request('POST', $adresse($validee), ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(403, 'Date limite atteinte (critère).');

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $statuts = array_map(static fn (Commande $c): ?StatutCommande => $entityManager->find(Commande::class, $c->getId())?->getStatut(), [$validee, $brouillon, $annulee, $sienne]);
        self::assertSame([StatutCommande::Validee, StatutCommande::Brouillon, StatutCommande::Annulee, StatutCommande::Validee], $statuts);
        self::assertSame(0, $entityManager->getRepository(Notification::class)->count([]));
    }

    /** RG-10, critère : un client ne voit que ses commandes ; même un administrateur client ne voit pas celles des autres ici. */
    public function testLaCommandeDUnAutreEstIntrouvable(): void
    {
        $commande = $this->commande('2026-12-17', 'validee');
        $autre = UtilisateurFactory::new()->client($this->magnan)->create();
        $admin = UtilisateurFactory::new()->admin()->create(['etablissement' => $this->magnan]);

        foreach ([$autre, $admin] as $compte) {
            $this->navigateur->loginUser($compte, 'principal');
            $page = $this->navigateur->request('GET', '/mes-commandes');
            self::assertSame(['À venir 0', 'Passées 0', 'Annulées 0'], $page->filter('.tabs a')->each(static fn ($a): string => $a->text()));
            $this->navigateur->request('GET', '/mes-commandes/'.$commande->getId());
            self::assertResponseStatusCodeSame(404);
        }

        $this->navigateur->loginUser($this->client, 'principal');
        $this->navigateur->request('GET', '/mes-commandes/999999');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Commande du client pour un nouveau repas de ce jour (déjeuner, publié pour Magnan sauf indication), avec un plat et
     * un dessert.
     *
     * @param 'brouillon'|'validee'|'annulee' $statut
     * @param array<string, mixed>            $attributs
     */
    private function commande(string $date, string $statut, array $attributs = [], bool $publie = true): Commande
    {
        $jour = (new \DateTimeImmutable($date))->format('j');
        $repas = RepasFactory::new()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Flan '.$jour, 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 2])]),
            PlatFactory::createOne(['libelle' => 'Daube '.$jour, 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 1])]),
        )->pour($this->magnan)->create(['date' => new \DateTimeImmutable($date), 'periode' => $this->dejeuner, 'publie' => $publie]);

        $fabrique = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray());
        $fabrique = match ($statut) {
            'validee' => $fabrique->validee(),
            'annulee' => $fabrique->annulee(),
            'brouillon' => $fabrique,
        };

        return $fabrique->create(['utilisateur' => $this->client, 'repas' => $repas] + $attributs);
    }
}
