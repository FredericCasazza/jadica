<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Periode;
use App\Entity\Utilisateur;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Périodes (F3.2) : liste, création, modification (libellé, heure de début, délai, position), suspension et
 * réactivation ; réservées aux administrateurs.
 * Critère : changer le délai n'affecte pas les repas déjà créés. Décisions : libellé unique, délai de 0 à 336 h.
 */
final class GestionPeriodesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/periodes';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testSeulsLesAdministrateursGerentLesPeriodes(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create();
        $chemins = [
            ['GET', self::PAGE],
            ['POST', self::PAGE.'/nouvelle'],
            ['GET', $this->fiche($periode)],
            ['POST', $this->fiche($periode)],
            ['POST', $this->fiche($periode).'/suspendre'],
            ['POST', $this->fiche($periode).'/reactiver'],
        ];

        foreach ($chemins as [$methode, $chemin]) {
            $this->navigateur->request($methode, $chemin);
            self::assertResponseRedirects('http://localhost/connexion', message: 'Anonyme : '.$chemin);
        }

        $cas = [
            'utilisateur' => UtilisateurFactory::createOne(),
            'client' => UtilisateurFactory::new()->client()->create(),
            'chef' => UtilisateurFactory::new()->chef()->create(),
        ];
        foreach ($cas as $role => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            foreach ($chemins as [$methode, $chemin]) {
                $this->navigateur->request($methode, $chemin, ['periode' => ['libelle' => 'Pirate']]);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }

        $enBase = $this->relire($periode);
        self::assertSame('Déjeuner', $enBase->getLibelle());
        self::assertTrue($enBase->isActif());
        self::assertSame(1, PeriodeFactory::count(), 'Aucune période créée.');
    }

    public function testLaBarreLateraleMeneAuxPeriodesPourLesAdministrateursSeulement(): void
    {
        $page = $this->page();
        self::assertSame(self::PAGE, $page->filter('.g-side')->selectLink('Périodes')->attr('href'));
        self::assertSelectorExists('.g-side a[aria-current="page"][href="'.self::PAGE.'"]');

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertSelectorNotExists('.g-side a[href="'.self::PAGE.'"]');
    }

    public function testLaListeMontreLesPeriodesDansLOrdreDAffichage(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24, 'position' => 1]);
        PeriodeFactory::new()->diner()->create(['heureDebut' => new \DateTimeImmutable('19:30'), 'delaiReservation' => 0, 'position' => 2]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Brunch', 'heureDebut' => new \DateTimeImmutable('10:00'), 'position' => 3]);

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-head', '2 périodes actives');
        $lignes = $page->filter('table.stack tbody tr');
        self::assertSame(['Déjeuner', 'Dîner', 'Brunch'], $this->colonne($lignes, 1));
        self::assertSame(['12 h 00', '19 h 30', '10 h 00'], $this->colonne($lignes, 2));
        self::assertSame(['24 h avant', 'À l\'heure du service', '48 h avant'], $this->colonne($lignes, 3));
        self::assertSame(['1', '2', '3'], $this->colonne($lignes, 4));
        self::assertSame(['Active', 'Active', 'Inactive'], $this->colonne($lignes, 5));
        self::assertSelectorExists('a[href="'.$this->fiche($dejeuner).'"]');
        self::assertInputValueSame('periode[position]', '4', 'Nouvelle période proposée après la dernière.');
    }

    public function testUneListeVideLeDit(): void
    {
        $this->page();

        self::assertSelectorTextContains('.g-head', 'Aucune période active');
        self::assertSelectorTextContains('.panel', 'Aucune période');
        self::assertSelectorNotExists('table');
        self::assertInputValueSame('periode[position]', '1');
    }

    public function testCreerUnePeriode(): void
    {
        $page = $this->page();
        self::assertSelectorExists('dialog#nouvelle-periode.drawer input[name="periode[libelle]"][autofocus][maxlength="25"]');

        $this->navigateur->submit($page->filter('dialog#nouvelle-periode form')->form([
            'periode[libelle]' => '  Dîner  ',
            'periode[heureDebut]' => '19:30',
            'periode[delaiReservation]' => '24',
            'periode[position]' => '2',
        ]));

        $periode = $this->periodeNommee('Dîner');
        self::assertResponseRedirects($this->fiche($periode));
        self::assertSame('19:30', $periode->getHeureDebut()?->format('H:i'));
        self::assertSame(24, $periode->getDelaiReservation());
        self::assertSame(2, $periode->getPosition());
        self::assertTrue($periode->isActif());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La période Dîner est créée.');
        self::assertSelectorTextContains('h1', 'Dîner');
        self::assertSelectorTextContains('.g-head', 'Service à 19 h 30, commandes closes 24 h avant.');
    }

    /** Décisions : libellé unique (sans tenir compte des majuscules ni des accents) ; délai de 0 à 336 h. */
    public function testUneSaisieInvalideEstRefusee(): void
    {
        PeriodeFactory::new()->dejeuner()->create();
        $formulaire = $this->page()->filter('dialog#nouvelle-periode form')->form();
        $valide = ['periode[libelle]' => 'Dîner', 'periode[heureDebut]' => '19:30', 'periode[delaiReservation]' => '24', 'periode[position]' => '2'];

        $cas = [
            'libellé déjà utilisé' => [['periode[libelle]' => 'dejeuner'], 'Une période porte déjà ce libellé.'],
            'libellé vide' => [['periode[libelle]' => '  '], 'Saisissez le libellé de la période.'],
            'libellé trop long' => [['periode[libelle]' => str_repeat('a', 26)], 'Cette chaîne est trop longue.'],
            'heure vide' => [['periode[heureDebut]' => ''], 'Saisissez l\'heure de début du service.'],
            'heure invalide' => [['periode[heureDebut]' => '25:00'], 'Saisissez une heure, par exemple 12:00.'],
            'délai vide' => [['periode[delaiReservation]' => ''], 'Saisissez le délai de réservation, en heures.'],
            'délai négatif' => [['periode[delaiReservation]' => '-1'], 'Le délai doit être compris entre 0 et 336 heures.'],
            'délai trop long' => [['periode[delaiReservation]' => '337'], 'Le délai doit être compris entre 0 et 336 heures.'],
            'délai non numérique' => [['periode[delaiReservation]' => 'deux'], 'Saisissez un nombre entier.'],
            'position vide' => [['periode[position]' => ''], 'Saisissez l\'ordre d\'affichage.'],
            'position négative' => [['periode[position]' => '-1'], 'Cette valeur doit être supérieure ou égale à zéro.'],
            // Revue de F3.2 : au-delà de l'entier de la colonne, l'enregistrement finissait en erreur 500.
            'position trop grande' => [['periode[position]' => '2147483648'], 'Cette valeur doit être inférieure ou égale à 2147483647.'],
        ];
        foreach ($cas as $nom => [$valeurs, $message]) {
            $page = $this->navigateur->submit($formulaire, array_merge($valide, $valeurs));
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('dialog#nouvelle-periode', $message, $nom);
            self::assertSame('true', $page->filter('[data-dialogue-ouvert-value]')->attr('data-dialogue-ouvert-value'), 'Panneau rouvert : '.$nom);
            self::assertCount(1, $page->filter('table.stack tbody tr'), 'La liste reste affichée : '.$nom);
        }

        $this->navigateur->request('POST', self::PAGE.'/nouvelle', ['periode' => ['libelle' => 'Dîner', 'heureDebut' => '19:30', 'delaiReservation' => '24', 'position' => '2', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame(1, PeriodeFactory::count());

        $this->navigateur->submit($formulaire, array_merge($valide, ['periode[delaiReservation]' => '336']));
        self::assertResponseRedirects(message: 'Délai maximal accepté.');
        $this->navigateur->submit($formulaire, array_merge($valide, ['periode[libelle]' => 'Goûter', 'periode[delaiReservation]' => '0', 'periode[position]' => '0']));
        self::assertResponseRedirects(message: 'Délai et position à zéro acceptés.');
        $this->navigateur->submit($formulaire, array_merge($valide, ['periode[libelle]' => 'Souper', 'periode[position]' => '2147483647']));
        self::assertResponseRedirects(message: 'Position maximale acceptée.');
    }

    public function testModifierUnePeriode(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 48]);
        PeriodeFactory::new()->diner()->create();
        $formulaire = $this->pageFiche($periode)->filter('form[name="periode"]')->form();
        self::assertInputValueSame('periode[libelle]', 'Déjeuner');
        self::assertInputValueSame('periode[heureDebut]', '12:00');
        self::assertInputValueSame('periode[delaiReservation]', '48');
        self::assertInputValueSame('periode[position]', '1');
        self::assertSelectorTextContains('.fiche-reduite', 'ne valent que pour les repas créés ensuite');

        $this->navigateur->submit($formulaire, ['periode[libelle]' => 'Déjeuner']);
        self::assertResponseRedirects($this->fiche($periode), message: 'Son propre libellé est accepté.');

        $this->navigateur->submit($formulaire, ['periode[libelle]' => 'DINER']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="periode"]', 'Une période porte déjà ce libellé.');
        self::assertSelectorTextContains('h1', 'Déjeuner', 'Une saisie refusée ne touche pas la période.');

        $this->navigateur->submit($formulaire, ['periode[delaiReservation]' => '400']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(48, $this->relire($periode)->getDelaiReservation());

        $this->navigateur->request('POST', $this->fiche($periode), ['periode' => ['libelle' => 'Pirate', 'heureDebut' => '12:00', 'delaiReservation' => '1', 'position' => '1', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame('Déjeuner', $this->relire($periode)->getLibelle());

        $this->navigateur->submit($formulaire, ['periode[libelle]' => 'Midi', 'periode[heureDebut]' => '11:45', 'periode[delaiReservation]' => '24', 'periode[position]' => '3']);
        self::assertResponseRedirects($this->fiche($periode));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La période Midi est enregistrée.');
        $periode = $this->relire($periode);
        self::assertSame('Midi', $periode->getLibelle());
        self::assertSame('11:45', $periode->getHeureDebut()?->format('H:i'));
        self::assertSame(24, $periode->getDelaiReservation());
        self::assertSame(3, $periode->getPosition());
    }

    /** Critère : changer le délai n'affecte pas les repas déjà créés. */
    public function testChangerLeDelaiNAffectePasLesRepasDejaCrees(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $repas = RepasFactory::createOne(['date' => new \DateTimeImmutable('2027-03-10'), 'periode' => $periode]);
        $formulaire = $this->pageFiche($periode)->filter('form[name="periode"]')->form();

        $this->navigateur->submit($formulaire, ['periode[delaiReservation]' => '72', 'periode[heureDebut]' => '11:00']);

        self::assertResponseRedirects($this->fiche($periode));
        self::assertSame(72, $this->relire($periode)->getDelaiReservation());
        self::assertSame('2027-03-09 12:00', RepasFactory::repository()->find($repas->getId())?->getDateLimite()?->format('Y-m-d H:i'));
    }

    public function testSuspendreEtReactiverUnePeriode(): void
    {
        $periode = PeriodeFactory::new()->dejeuner()->create();
        $page = $this->pageFiche($periode);
        self::assertSelectorTextContains('dialog#statut-periode', 'Déjeuner ne sera plus proposée à la création des repas.');

        $this->navigateur->request('POST', $this->fiche($periode).'/suspendre', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        self::assertTrue($this->relire($periode)->isActif());

        $this->navigateur->submit($page->filter('dialog#statut-periode form')->form());
        self::assertResponseRedirects($this->fiche($periode));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La période Déjeuner est suspendue.');
        self::assertSelectorTextContains('.statut-fiche .chip', 'Inactive');
        self::assertSelectorTextContains('.fiche-reduite', 'Période suspendue');
        self::assertSelectorTextContains('dialog#statut-periode', 'sera de nouveau proposée');
        self::assertFalse($this->relire($periode)->isActif());

        $this->navigateur->loginUser($this->administrateur, 'principal');
        $page = $this->navigateur->request('GET', $this->fiche($periode));
        $this->navigateur->submit($page->filter('dialog#statut-periode form')->form());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La période Déjeuner est réactivée.');
        self::assertTrue($this->relire($periode)->isActif());
    }

    public function testUnePeriodeInexistanteRepond404(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        foreach ([['GET', ''], ['POST', ''], ['POST', '/suspendre'], ['POST', '/reactiver']] as [$methode, $suite]) {
            $this->navigateur->request($methode, self::PAGE.'/999999'.$suite);
            self::assertResponseStatusCodeSame(404, $methode.' '.$suite);
        }
    }

    /** @return list<string> */
    private function colonne(Crawler $lignes, int $numero): array
    {
        return $lignes->filter('td:nth-child('.$numero.')')->each(static fn (Crawler $cellule): string => $cellule->text());
    }

    private function page(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE);
    }

    private function pageFiche(Periode $periode): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($periode));
    }

    private function fiche(Periode $periode): string
    {
        return self::PAGE.'/'.$periode->getId();
    }

    private function periodeNommee(string $libelle): Periode
    {
        $periode = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Periode::class)->findOneBy(['libelle' => $libelle]);
        self::assertNotNull($periode, 'Période « '.$libelle.' » en base.');

        return $periode;
    }

    private function relire(Periode $periode): Periode
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Periode::class, $periode->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
