<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Publication (F3.6) : publier ou dépublier un repas depuis sa fiche, publier une semaine depuis la liste des repas ;
 * réservée aux administrateurs.
 * Critères : un repas dépublié disparaît aussitôt côté client (il n'est plus réservable : RepasVoterTest,
 * CommandeVoterTest, et ici RG-3 sur le repas relu) ; dépublier un repas qui a des commandes demande une confirmation.
 * Décisions : « Publier la semaine » dans la liste en attendant le planning (F3.8) ; une date limite passée n'empêche pas
 * de publier ; les commandes d'un repas dépublié sont conservées, sans avis aux convives.
 */
final class PublicationRepasTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/repas';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testSeulsLesAdministrateursPublient(): void
    {
        $brouillon = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create(['date' => new \DateTimeImmutable('2030-03-12')]);
        $publie = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->create();
        $chemins = [
            $this->fiche($brouillon).'/publier',
            $this->fiche($publie).'/depublier',
            self::PAGE.'/semaine/2030-S11/publier',
        ];

        foreach ($chemins as $chemin) {
            $this->navigateur->request('POST', $chemin);
            self::assertResponseRedirects('http://localhost/connexion', message: 'Anonyme : '.$chemin);
        }
        $cas = [
            'utilisateur' => UtilisateurFactory::createOne(),
            'client' => UtilisateurFactory::new()->client()->create(),
            'chef' => UtilisateurFactory::new()->chef()->create(),
        ];
        foreach ($cas as $role => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            foreach ($chemins as $chemin) {
                $this->navigateur->request('POST', $chemin);
                self::assertResponseStatusCodeSame(403, $role.' : '.$chemin);
            }
        }

        self::assertFalse($this->relire($brouillon)->isPublie());
        self::assertTrue($this->relire($publie)->isPublie());
    }

    public function testPublierPuisDepublierUnRepasSansCommande(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();

        $page = $this->pageFiche($repas);
        self::assertSelectorTextContains('.statut-fiche', 'Brouillon');
        $this->navigateur->submit($page->selectButton('Publier')->form());
        self::assertResponseRedirects($this->fiche($repas));
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Le repas est publié');
        self::assertSelectorTextContains('.statut-fiche', 'Publié');
        self::assertTrue($this->relire($repas)->isPublie());
        self::assertSelectorNotExists('#depublier-repas', 'Sans commande : pas de dialogue.');

        $this->navigateur->submit($page->selectButton('Dépublier')->form());
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Le repas est dépublié');
        self::assertFalse($this->relire($repas)->isPublie(), 'Critère : invisible des convives aussitôt.');
    }

    /** Critère de F3.5 : un repas sans plat ne peut pas être publié, même par une requête forgée. */
    public function testUnRepasSansPlatNeSePubliePas(): void
    {
        $repas = RepasFactory::createOne();
        $page = $this->pageFiche($repas);
        self::assertSelectorTextContains('#publication-impossible', 'Ajoutez au moins un plat avant de publier.');
        self::assertSelectorExists('button[disabled][aria-describedby="publication-impossible"]');

        $this->navigateur->request('POST', $this->fiche($repas).'/publier', ['_token' => (string) $this->page()->filter('.semaine-repas form input[name="_token"]')->attr('value')]);
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Ajoutez au moins un plat avant de publier.');
        self::assertFalse($this->relire($repas)->isPublie());
    }

    /** Décision : une date limite passée n'empêche pas de publier ; la fiche le signale. */
    public function testUnRepasCloSePublieEtLeSignale(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create(['dateLimite' => new \DateTimeImmutable('-1 hour')]);
        $page = $this->pageFiche($repas);
        self::assertSelectorTextContains('.fiche-cote', 'n\'est plus réservable');

        $this->navigateur->submit($page->selectButton('Publier')->form());
        self::assertTrue($this->relire($repas)->isPublie());
    }

    /** Critère : dépublier un repas qui a des commandes demande une confirmation ; les commandes sont conservées. */
    public function testDepublierUnRepasAvecDesCommandesDemandeUneConfirmation(): void
    {
        $repas = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->create();
        CommandeFactory::new()->validee()->create(['repas' => $repas]);
        CommandeFactory::new()->validee()->create(['repas' => $repas]);
        CommandeFactory::createOne(['repas' => $repas]);
        CommandeFactory::new()->annulee()->create(['repas' => $repas]);

        $page = $this->pageFiche($repas);
        self::assertSelectorTextContains('#depublier-repas', 'Ce repas a 3 commandes en cours (validées : 2, brouillons : 1)');
        self::assertSelectorTextContains('#depublier-repas', 'ne sont pas prévenus');
        $jeton = $this->jeton($page);

        // Sans confirmation (page affichée avant les commandes, ou requête forgée) : refusé.
        $this->navigateur->request('POST', $this->fiche($repas).'/depublier', ['_token' => $jeton]);
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Ce repas a 3 commandes en cours : confirmez la dépublication.');
        self::assertTrue($this->relire($repas)->isPublie());

        $this->navigateur->submit($this->navigateur->getCrawler()->filter('#depublier-repas form')->form());
        self::assertResponseRedirects($this->fiche($repas));
        self::assertFalse($this->relire($repas)->isPublie());
        self::assertSame(4, CommandeFactory::count(['repas' => $repas->getId()]), 'Commandes conservées.');
    }

    public function testUnJetonInvalideOuUnRepasInexistantEstRefuse(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();
        $this->pageFiche($repas);

        $this->navigateur->request('POST', $this->fiche($repas).'/publier', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);
        $this->navigateur->request('POST', self::PAGE.'/semaine/2030-S11/publier', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->relire($repas)->isPublie());

        $jeton = $this->jeton($this->pageFiche($repas));
        $this->navigateur->request('POST', self::PAGE.'/'.((int) $repas->getId() + 100).'/publier', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404);
        $this->navigateur->request('POST', self::PAGE.'/semaine/2025-S53/publier', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404, '2025 n\'a que 52 semaines.');
        $this->navigateur->request('POST', self::PAGE.'/semaine/2026-S00/publier', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404);
    }

    /** Décision : « Publier la semaine » depuis la liste des repas, groupée par semaine. */
    public function testPublierUneSemaineDepuisLaListe(): void
    {
        $plat = PlatFactory::createOne();
        $mardi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2030-03-12')]);
        $jeudi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2030-03-14')]);
        $vide = RepasFactory::createOne(['date' => new \DateTimeImmutable('2030-03-15')]);
        $semaineSuivante = RepasFactory::new()->publie()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2030-03-19')]);

        $page = $this->page();
        self::assertSame(['Semaine du 11 mars 2030', 'Semaine du 18 mars 2030'], $page->filter('.semaine-repas h2')->each(static fn (Crawler $h2): string => $h2->text()));
        self::assertCount(3, $page->filter('.semaine-repas')->first()->filter('tbody tr'));
        self::assertCount(1, $page->filter('.semaine-repas')->first()->filter('form[action="/gestion/repas/semaine/2030-S11/publier"]'));
        self::assertSame('Publier la semaine du 11 mars 2030', $page->filter('.semaine-repas')->first()->filter('button')->attr('aria-label'));
        self::assertCount(0, $page->filter('.semaine-repas')->last()->filter('form'), 'Semaine déjà toute publiée : pas de bouton.');

        $this->navigateur->submit($page->filter('.semaine-repas')->first()->selectButton('Publier la semaine')->form());
        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', '2 repas publiés dans la semaine du 11/03/2030.');
        self::assertSelectorTextContains('.toasts', 'Resté en brouillon, faute de plat : 15/03');
        self::assertTrue($this->relire($mardi)->isPublie());
        self::assertTrue($this->relire($jeudi)->isPublie());
        self::assertFalse($this->relire($vide)->isPublie());
        self::assertTrue($this->relire($semaineSuivante)->isPublie());

        $jeton = (string) $this->navigateur->getCrawler()->filter('.semaine-repas form input[name="_token"]')->attr('value');
        $this->navigateur->request('POST', self::PAGE.'/semaine/2030-S12/publier', ['_token' => $jeton]);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Aucun repas à publier dans la semaine du 18/03/2030.');
    }

    private function fiche(Repas $repas): string
    {
        return self::PAGE.'/'.$repas->getId();
    }

    private function jeton(Crawler $page): string
    {
        return (string) $page->filter('.fiche-cote input[name="_token"]')->last()->attr('value');
    }

    private function relire(Repas $repas): Repas
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Repas::class, $repas->getId()) ?? throw new \LogicException('Repas introuvable.');
    }

    private function page(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE);
    }

    private function pageFiche(Repas $repas): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($repas));
    }
}
