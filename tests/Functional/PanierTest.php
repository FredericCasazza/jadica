<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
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
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Panier et validation (F4.4), un mercredi 16 décembre 2026 à 9 h (heure de Paris), déjeuners à 12 h avec 24 h de
 * délai : accès, bouton « Ma commande » de l'en-tête, étapes Vos repas → Vérification → Confirmation, retrait d'un
 * repas, commande incomplète (RG-8), brouillon non validé à temps (critère), validation et e-mail unique (critères).
 */
final class PanierTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;
    private Utilisateur $client;
    private Periode $dejeuner;
    /** @var array<string, PlatRepas> */
    private array $proposes = [];

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));

        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->client = UtilisateurFactory::new()->client($magnan)->create(['email' => 'camille@exemple.fr']);
        $plats = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plats', 'position' => 2]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 3]);
        foreach (['2026-12-17' => ['Daube', 'Flan'], '2026-12-18' => ['Gratin', 'Tarte']] as $date => [$plat, $dessert]) {
            $repas = RepasFactory::new()->publie()->avecPlats(
                PlatFactory::createOne(['libelle' => $plat, 'categorie' => $plats]),
                PlatFactory::createOne(['libelle' => $dessert, 'categorie' => $desserts]),
            )->pour($magnan)->create(['date' => new \DateTimeImmutable($date), 'periode' => $this->dejeuner]);
            foreach ($repas->getPlatsProposes() as $propose) {
                $this->proposes[$propose->getPlat()->getLibelle()] = $propose;
            }
        }
    }

    public function testUnVisiteurAnonymeEstEnvoyeALaConnexion(): void
    {
        foreach (['/panier', '/panier/confirmation'] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/connexion');
        }
        $this->navigateur->request('POST', '/panier/valider');
        self::assertResponseRedirects('/connexion');
    }

    public function testUnUtilisateurNonClientEstEnvoyeSurMonCompte(): void
    {
        foreach ([UtilisateurFactory::createOne(), UtilisateurFactory::new()->admin()->create()] as $compte) {
            $this->navigateur->loginUser($compte, 'principal');
            $this->navigateur->request('GET', '/panier');
            self::assertResponseRedirects('/mon-compte');
            $this->navigateur->request('GET', '/mon-compte');
            self::assertSelectorNotExists('.basket-btn', 'Pas de panier pour un non-client.');
        }
    }

    public function testUnPanierVide(): void
    {
        $this->navigateur->loginUser($this->client, 'principal');

        $this->navigateur->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ma commande');
        self::assertSelectorTextContains('.empty', 'Votre commande est vide');
        self::assertSelectorExists('.empty a[href="/menus"]');
        self::assertSelectorNotExists('.steps');
        self::assertSame('Ma commande, aucun repas', $this->navigateur->getCrawler()->filter('.basket-btn')->attr('aria-label'));
        self::assertSelectorNotExists('.basket-btn b');
    }

    public function testLePanierListeLesRepasACompleterEtNonValidesATemps(): void
    {
        $jeudi = $this->brouillon('Daube', 'Flan', ['remarque' => 'Sans sel']);
        $vendredi = $this->brouillon('Tarte');
        $mardi = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(['libelle' => 'Lasagnes']))->pour($this->client->getEtablissement() ?? self::fail())
            ->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => PeriodeFactory::new()->diner()->create(['delaiReservation' => 12])]);
        CommandeFactory::new()->avecPlats($mardi->getPlatsProposes()->first() ?: self::fail())->create(['utilisateur' => $this->client, 'repas' => $mardi]);
        $this->navigateur->loginUser($this->client, 'principal');

        $page = $this->navigateur->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSame('Ma commande, 2 repas', $page->filter('.basket-btn')->attr('aria-label'));
        self::assertSelectorTextSame('.basket-btn b', '2');
        self::assertSelectorTextContains('.steps li[aria-current="step"]', 'Vos repas');
        $cartes = $page->filter('.bk-list')->first()->filter('.bk');
        self::assertCount(2, $cartes);
        self::assertSame('Déjeuner · Jeudi 17 décembre', $cartes->eq(0)->filter('h2')->text());
        self::assertStringContainsString('Daube · Flan', $cartes->eq(0)->text());
        self::assertStringContainsString('« Sans sel »', $cartes->eq(0)->text());
        self::assertSame('bk-dl hot', $cartes->eq(0)->filter('.bk-dl')->attr('class'), 'Clôture dans moins de 24 h.');
        self::assertStringContainsString('À valider avant le mercredi 16 décembre à 12 h 00', $cartes->eq(0)->text());
        self::assertSame('/menus/2026-12-17/'.$this->dejeuner->getId(), $cartes->eq(0)->filter('.bk-acts a')->attr('href'));
        self::assertStringContainsString('Choisissez au moins un plat dans la catégorie « Plats ».', $cartes->eq(1)->filter('.form-err')->text(), 'RG-8.');
        self::assertStringStartsWith('Compléter', $cartes->eq(1)->filter('.bk-acts a')->text());
        self::assertNotNull($page->filter('.sum button[disabled]')->getNode(0), 'Panier incomplet : pas de vérification.');
        self::assertSelectorTextContains('.sum .form-err', 'Complétez les repas signalés');

        self::assertSelectorTextContains('.bk-exp h2', 'Non validés à temps');
        self::assertSelectorTextContains('.bk-exp .bk', 'Lasagnes');
        self::assertSelectorNotExists('.bk-exp form', 'Critère : un brouillon clos ne se retire ni ne se valide.');

        $this->navigateur->request('GET', '/panier?etape=verification');
        self::assertResponseRedirects('/panier', message: 'Vérification d\'un panier incomplet.');
        self::assertSame(StatutCommande::Brouillon, $this->relire($jeudi)->getStatut());
        self::assertSame(StatutCommande::Brouillon, $this->relire($vendredi)->getStatut());
    }

    public function testRetirerUnRepasDuPanier(): void
    {
        $jeudi = $this->brouillon('Daube');
        $vendredi = $this->brouillon('Gratin');
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', '/panier');

        $this->navigateur->submit($page->filter('form[action="/panier/'.$jeudi->getId().'/retirer"] button')->form());

        self::assertResponseRedirects('/panier');
        self::assertNull($this->relire($jeudi, false), 'Le brouillon est supprimé.');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Repas retiré de votre commande.');
        self::assertCount(1, $this->navigateur->getCrawler()->filter('.bk'));
        self::assertSame(StatutCommande::Brouillon, $this->relire($vendredi)->getStatut());
    }

    /** RG-9, RG-10 : on ne retire ni la commande d'un autre, ni après la date limite, ni une commande validée. */
    public function testRetirerEstRefuseSiLaCommandeNEstPasRetirable(): void
    {
        $jeudi = $this->brouillon('Daube');
        $validee = CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->validee()->create(['utilisateur' => $this->client, 'repas' => $this->proposes['Gratin']->getRepas()]);
        $autrui = CommandeFactory::new()->avecPlats($this->proposes['Gratin'])->create(['repas' => $this->proposes['Gratin']->getRepas(), 'utilisateur' => UtilisateurFactory::new()->client($this->client->getEtablissement())]);
        $this->navigateur->loginUser($this->client, 'principal');
        // Moins de 30 minutes avant la date limite : la session n'expire pas en l'attendant (F6.1).
        self::mockTime(new \DateTimeImmutable('2026-12-16 11:45', new \DateTimeZone('Europe/Paris')));
        $jeton = $this->jeton($this->navigateur->request('GET', '/panier'));

        $refus = [
            [$jeudi->getId(), 'faux', 403, 'Jeton CSRF invalide.'],
            [$autrui->getId(), $jeton, 403, 'RG-10 : commande d\'un autre client.'],
            [$validee->getId(), $jeton, 404, 'Une commande validée n\'est pas dans le panier.'],
            [999999, $jeton, 404, 'Commande inconnue.'],
        ];
        foreach ($refus as [$commande, $jetonEnvoye, $statut, $message]) {
            $this->navigateur->request('POST', '/panier/'.$commande.'/retirer', ['_token' => $jetonEnvoye]);
            self::assertResponseStatusCodeSame($statut, $message);
        }

        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));
        $this->navigateur->request('POST', '/panier/'.$jeudi->getId().'/retirer', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(403, 'RG-9 : après la date limite.');

        self::assertSame(StatutCommande::Brouillon, $this->relire($jeudi)->getStatut());
        self::assertSame(StatutCommande::Validee, $this->relire($validee)->getStatut());
        self::assertSame(StatutCommande::Brouillon, $this->relire($autrui)->getStatut());
    }

    /** Critères : validation de tous les brouillons ensemble, un seul e-mail récapitulatif. */
    public function testLeParcoursDeValidation(): void
    {
        $jeudi = $this->brouillon('Daube', 'Flan', ['remarque' => 'Sans sel']);
        $vendredi = $this->brouillon('Gratin');
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', '/panier');

        $this->navigateur->click($page->filter('.sum a.btn')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Vérification');
        self::assertSelectorTextContains('.steps li[aria-current="step"]', 'Vérification');
        $lignes = $this->navigateur->getCrawler()->filter('.recap tbody tr');
        self::assertCount(2, $lignes);
        self::assertSame('Jeudi 17 décembre', $lignes->eq(0)->filter('td b')->text());
        self::assertSame('Déjeuner', $lignes->eq(0)->filter('td .muted')->first()->text());
        self::assertStringStartsWith('Daube, Flan', $lignes->eq(0)->filter('td')->eq(1)->text());
        self::assertSame('« Sans sel »', $lignes->eq(0)->filter('td')->eq(1)->filter('.muted')->text());

        $this->navigateur->submit($this->navigateur->getCrawler()->filter('.sum form button')->form());
        self::assertResponseRedirects('/panier/confirmation');
        self::assertEmailCount(1);
        self::assertSame(StatutCommande::Validee, $this->relire($jeudi)->getStatut());
        self::assertSame(StatutCommande::Validee, $this->relire($vendredi)->getStatut());

        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.confirm h2', 'Commande validée');
        self::assertSelectorTextContains('.confirm', 'Un récapitulatif a été envoyé à camille@exemple.fr.');
        self::assertSelectorTextContains('.steps li[aria-current="step"]', 'Confirmation');
        $tickets = $page->filter('.tk-row');
        self::assertCount(2, $tickets);
        self::assertStringContainsString('Jeudi 17 décembre · Déjeuner', $tickets->eq(0)->text());
        self::assertStringContainsString('Daube, Flan', $tickets->eq(0)->text());
        self::assertStringContainsString('N° '.$jeudi->getId(), $tickets->eq(0)->text());
        self::assertSelectorTextContains('.tk-tot', '2 repas');
        self::assertSame('/mes-commandes', $page->filter('.cf-acts a')->last()->attr('href'), '« Mes commandes » relié (F4.5).');
        self::assertSame('Ma commande, aucun repas', $page->filter('.basket-btn')->attr('aria-label'));

        $this->navigateur->request('GET', '/panier/confirmation');
        self::assertResponseIsSuccessful('La confirmation se recharge.');
        $this->navigateur->request('GET', '/panier');
        self::assertSelectorTextContains('.empty', 'Votre commande est vide');
    }

    /** Critère : tout ou rien, et chaque refus est expliqué. */
    public function testUneValidationRefuseeNeValideRien(): void
    {
        $jeudi = $this->brouillon('Daube');
        $vendredi = $this->brouillon('Gratin');
        $this->navigateur->loginUser($this->client, 'principal');
        // Moins de 30 minutes avant la date limite : la session n'expire pas en l'attendant (F6.1).
        self::mockTime(new \DateTimeImmutable('2026-12-16 11:45', new \DateTimeZone('Europe/Paris')));
        $page = $this->navigateur->request('GET', '/panier?etape=verification');
        $formulaire = $page->filter('.sum form button')->form();
        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));

        $this->navigateur->submit($formulaire);

        self::assertResponseRedirects('/panier');
        self::assertEmailCount(0);
        self::assertSame(StatutCommande::Brouillon, $this->relire($jeudi)->getStatut());
        self::assertSame(StatutCommande::Brouillon, $this->relire($vendredi)->getStatut());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', '« jeudi 17 décembre · Déjeuner » ne peut plus être commandé (date limite atteinte ou menu retiré). Rien n\'a été validé.');
    }

    /** Décision 5 de F4.4 : l'e-mail ne part pas, les commandes restent validées et la confirmation ne le prétend pas. */
    public function testUnRecapitulatifQuiNePartPasEstSignale(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        // Le même noyau sert toutes les requêtes du test, pour garder le faux service d'envoi.
        $this->navigateur->disableReboot();
        self::getContainer()->set(MailerInterface::class, $mailer);
        $jeudi = $this->brouillon('Daube');
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', '/panier?etape=verification');

        $this->navigateur->submit($page->filter('.sum form button')->form());

        self::assertResponseRedirects('/panier/confirmation');
        self::assertSame(StatutCommande::Validee, $this->relire($jeudi)->getStatut());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Votre commande est validée, mais le récapitulatif n\'a pas pu vous être envoyé par e-mail.');
        self::assertSelectorTextContains('.confirm', 'Le récapitulatif n\'a pas pu être envoyé à camille@exemple.fr.');
        self::assertSelectorTextNotContains('.confirm', 'Un récapitulatif a été envoyé');
        self::assertCount(1, $this->navigateur->getCrawler()->filter('.tk-row'));
    }

    public function testUnJetonInvalideOuUneConfirmationSansValidationSontRefuses(): void
    {
        $jeudi = $this->brouillon('Daube');
        $this->navigateur->loginUser($this->client, 'principal');

        $this->navigateur->request('POST', '/panier/valider', ['_token' => 'faux', 'commandes' => [$jeudi->getId()]]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(StatutCommande::Brouillon, $this->relire($jeudi)->getStatut());

        $this->navigateur->request('GET', '/panier/confirmation');
        self::assertResponseRedirects('/panier');
    }

    /** « Ajouter au panier » dans la composition mène au panier (décision de F4.4). */
    public function testAjouterAuPanierMeneAuPanier(): void
    {
        $this->brouillon('Daube');
        $this->navigateur->loginUser($this->client, 'principal');
        $page = $this->navigateur->request('GET', '/menus/2026-12-17/'.$this->dejeuner->getId());

        $this->navigateur->submit($page->filter('.tray-opts button[type="submit"]')->form());

        self::assertResponseRedirects('/panier');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast', 'Repas ajouté à votre commande.');
        self::assertSelectorTextContains('.bk h2', 'Déjeuner · Jeudi 17 décembre');
    }

    /** @param array<string, mixed> $attributs */
    private function brouillon(string $plat, ?string $autre = null, array $attributs = []): Commande
    {
        $proposes = array_filter([$this->proposes[$plat], null === $autre ? null : $this->proposes[$autre]]);

        return CommandeFactory::new()->avecPlats(...$proposes)->create(['utilisateur' => $this->client, 'repas' => $this->proposes[$plat]->getRepas()] + $attributs);
    }

    private function jeton(Crawler $page): string
    {
        return (string) $page->filter('.bk-acts input[name="_token"]')->first()->attr('value');
    }

    /** @return ($existe is true ? Commande : Commande|null) */
    private function relire(Commande $commande, bool $existe = true): ?Commande
    {
        $entites = self::getContainer()->get(EntityManagerInterface::class);
        $entites->clear();
        $relue = $entites->find(Commande::class, $commande->getId());

        return $existe ? ($relue ?? self::fail('Commande introuvable.')) : $relue;
    }
}
