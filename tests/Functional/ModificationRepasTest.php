<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Modification et suppression d'un repas (F3.7), réservées aux administrateurs : date, période et établissements (D-6)
 * avec recalcul de la date limite (RG-1), retrait d'un plat et suppression gardés par RG-13.
 * Critère : retirer un établissement qui a des commandes validées est refusé avec un message explicite.
 * Décisions : date et période figées par des commandes validées ; brouillons d'un établissement retiré supprimés ; plat
 * retiré enlevé des brouillons ; commandes non validées supprimées avec le repas ; repas passé non modifiable.
 */
final class ModificationRepasTest extends WebTestCase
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

    public function testSeulsLesAdministrateursModifientEtSuppriment(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();
        $requetes = [['GET', $this->fiche($repas).'/modifier'], ['POST', $this->fiche($repas).'/modifier'], ['POST', $this->fiche($repas).'/supprimer']];

        foreach ($requetes as [$methode, $chemin]) {
            $this->navigateur->request($methode, $chemin);
            self::assertResponseRedirects('http://localhost/connexion', message: 'Anonyme : '.$methode.' '.$chemin);
        }
        foreach (['utilisateur' => UtilisateurFactory::createOne(), 'client' => UtilisateurFactory::new()->client()->create(), 'chef' => UtilisateurFactory::new()->chef()->create()] as $role => $utilisateur) {
            $this->navigateur->loginUser($utilisateur, 'principal');
            foreach ($requetes as [$methode, $chemin]) {
                $this->navigateur->request($methode, $chemin);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }
        self::assertSame(1, RepasFactory::count(['id' => $repas->getId()]), 'Le repas est toujours là.');
    }

    /** D-6, RG-1 : date, période et établissements modifiés ; date limite recalculée ; le repas reste publié. */
    public function testModifierUnRepas(): void
    {
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 3]);
        $repas = RepasFactory::new()->publie()->pour($magnan)->avecPlats(PlatFactory::createOne())->create(['date' => new \DateTimeImmutable('2030-03-12'), 'periode' => $dejeuner]);

        $page = $this->pageFiche($repas);
        self::assertSelectorExists('.statut-fiche a[href="'.$this->fiche($repas).'/modifier"]');
        $page = $this->navigateur->click($page->selectLink('Modifier')->link());
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('repas[date]', '2030-03-12');
        self::assertSelectorExists('select[name="repas[periode]"] option[value="'.$dejeuner->getId().'"][selected]');
        self::assertSelectorExists('input[name="repas[etablissements][]"][value="'.$magnan->getId().'"][checked]');
        self::assertSelectorNotExists('input[name="repas[etablissements][]"][value="'.$nice->getId().'"][checked]');

        $formulaire = $page->selectButton('Enregistrer les modifications')->form();
        $formulaire['repas[date]'] = '2030-03-14';
        $formulaire['repas[periode]'] = (string) $diner->getId();
        $this->cocher($formulaire, $nice->getId());
        $this->navigateur->submit($formulaire);
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Le repas est modifié.');
        self::assertSelectorTextContains('h1', 'Jeudi 14 mars 2030 · Dîner');
        self::assertSelectorTextContains('.g-head', 'Servi dans : Nice');

        $relu = $this->relire($repas);
        self::assertSame('2030-03-14 16:00', $relu->getDateLimite()?->format('Y-m-d H:i'), 'RG-1 : 19 h moins 3 h.');
        self::assertTrue($relu->isPublie());
    }

    /** Unicité (repas modifié exclu), date passée, établissement manquant, jeton : saisie refusée, rien ne change. */
    public function testUneSaisieInvalideEstRefusee(): void
    {
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $repas = RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2030-03-12'), 'periode' => $dejeuner]);
        RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2030-03-13'), 'periode' => $dejeuner]);

        $page = $this->pageModification($repas);
        $this->navigateur->submit($page->selectButton('Enregistrer les modifications')->form());
        self::assertResponseRedirects($this->fiche($repas), message: 'Sans changement, son propre repas n\'est pas un doublon.');

        $cas = [
            'doublon' => [['repas[date]' => '2030-03-13', 'repas[etablissements]' => [(string) $magnan->getId(), (string) $nice->getId()]], 'Nice a déjà un repas à cette date et pour cette période.'],
            'date passée' => [['repas[date]' => '2020-01-01'], 'La date du repas ne peut pas être passée.'],
            'sans établissement' => [['repas[etablissements]' => []], 'Choisissez au moins un établissement.'],
        ];
        foreach ($cas as $nom => [$valeurs, $message]) {
            $formulaire = $this->pageModification($repas)->selectButton('Enregistrer les modifications')->form();
            foreach ($valeurs as $champ => $valeur) {
                if ('repas[etablissements]' === $champ) {
                    $this->cocher($formulaire, ...(array) $valeur);
                } else {
                    $formulaire[$champ] = $valeur;
                }
            }
            $this->navigateur->submit($formulaire);
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('form[name="repas"]', $message, $nom);
        }

        $this->navigateur->request('POST', $this->fiche($repas).'/modifier', ['repas' => ['date' => '2030-03-20', 'periode' => (string) $dejeuner->getId(), 'etablissements' => [(string) $magnan->getId()], '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame('2030-03-12', $this->relire($repas)->getDate()?->format('Y-m-d'));
    }

    /**
     * Critère : retirer un établissement qui a des commandes validées est refusé avec un message qui le nomme.
     * Décisions : la date et la période sont figées par des commandes validées ; un établissement qui n'a que des
     * brouillons peut être retiré, ses brouillons sont supprimés.
     */
    public function testRetirerUnEtablissementQuiADesCommandesValideesEstRefuse(): void
    {
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $repas = RepasFactory::new()->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2030-03-12')]);
        CommandeFactory::new()->validee()->many(2)->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($magnan)]);
        $brouillon = CommandeFactory::createOne(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($nice)]);

        $page = $this->pageModification($repas);
        self::assertSelectorTextContains('#commandes-validees', 'Ce repas a 2 commandes validées');
        $formulaire = $page->selectButton('Enregistrer les modifications')->form();
        $this->cocher($formulaire, $nice->getId());
        $this->navigateur->submit($formulaire);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-err', 'Cet établissement a des commandes validées sur ce repas et ne peut pas être retiré : Magnan (2).');

        $formulaire = $this->pageModification($repas)->selectButton('Enregistrer les modifications')->form();
        $formulaire['repas[date]'] = '2030-03-13';
        $this->navigateur->submit($formulaire);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-err', 'Ce repas a 2 commandes validées : sa date et sa période ne peuvent plus changer.');
        self::assertCount(2, $this->relire($repas)->getEtablissements());

        $formulaire = $this->pageModification($repas)->selectButton('Enregistrer les modifications')->form();
        $this->cocher($formulaire, $magnan->getId());
        $this->navigateur->submit($formulaire);
        self::assertResponseRedirects($this->fiche($repas));
        self::assertCount(1, $this->relire($repas)->getEtablissements());
        self::assertSame(0, CommandeFactory::count(['id' => $brouillon->getId()]), 'Brouillon de Nice supprimé.');
        self::assertSame(2, CommandeFactory::count(['repas' => $repas->getId()]));

        // Revue de F3.7 : ajouter un établissement reste permis, même avec des commandes validées.
        $formulaire = $this->pageModification($repas)->selectButton('Enregistrer les modifications')->form();
        $this->cocher($formulaire, $magnan->getId(), $nice->getId());
        $this->navigateur->submit($formulaire);
        self::assertResponseRedirects($this->fiche($repas));
        self::assertCount(2, $this->relire($repas)->getEtablissements());
        self::assertSame(2, CommandeFactory::count(['repas' => $repas->getId()]));
    }

    /** RG-19 : un établissement ou une période désactivés qui servent déjà le repas restent proposés, et cochés. */
    public function testLesChoixDesactivesDuRepasRestentProposes(): void
    {
        $ferme = EtablissementFactory::new()->inactif()->create(['libelle' => 'Fermé']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'Autre fermé']);
        $periode = PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter']);
        $repas = RepasFactory::new()->pour($ferme)->create(['periode' => $periode]);

        $page = $this->pageModification($repas);
        self::assertCount(1, $page->filter('input[name="repas[etablissements][]"]'));
        self::assertSelectorExists('input[name="repas[etablissements][]"][value="'.$ferme->getId().'"][checked]');
        self::assertSelectorExists('select[name="repas[periode]"] option[value="'.$periode->getId().'"][selected]');
        $this->navigateur->submit($page->selectButton('Enregistrer les modifications')->form());
        self::assertResponseRedirects($this->fiche($repas));
    }

    /** Décision : un repas passé n'est plus modifiable (historique) ; sa fiche n'a plus de lien « Modifier ». */
    public function testUnRepasPasseNEstPlusModifiable(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create(['date' => new \DateTimeImmutable('-2 days')]);
        $this->pageFiche($repas);
        self::assertSelectorNotExists('a[href="'.$this->fiche($repas).'/modifier"]');

        $this->navigateur->request('GET', $this->fiche($repas).'/modifier');
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Ce repas est passé');

        // Revue de F3.7 (décision 5) : sans commande validée, un repas passé se supprime encore.
        $this->navigateur->request('POST', $this->fiche($repas).'/modifier');
        self::assertResponseRedirects($this->fiche($repas));
        $page = $this->pageFiche($repas);
        $this->navigateur->submit($page->filter('#supprimer-repas form')->form());
        self::assertResponseRedirects($this->planning($repas), message: 'F3.8 : retour au planning de la semaine du repas.');
        self::assertSame(0, RepasFactory::count(['id' => $repas->getId()]));
    }

    /** RG-13 : le bouton « Retirer » d'un plat choisi dans une commande validée est désactivé ; une requête forgée est refusée. */
    public function testUnPlatChoisiDansUneCommandeValideeNeSeRetirePas(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette']), PlatFactory::createOne(['libelle' => 'Colin']))->create();
        [$blanquette, $colin] = $repas->getPlatsProposes()->toArray();
        CommandeFactory::new()->validee()->avecPlats($blanquette)->create(['repas' => $repas]);
        CommandeFactory::new()->avecPlats($colin)->create(['repas' => $repas]);

        $page = $this->pageFiche($repas);
        self::assertSelectorExists('#retirer-'.$blanquette->getId().'[disabled][title="Choisi dans une commande validée : Blanquette ne peut pas être retiré."]');
        self::assertSelectorNotExists('#retirer-'.$colin->getId().'[disabled]');
        $jeton = (string) $page->filter('form.ed-action input[name="_token"]')->attr('value');

        $this->navigateur->request('POST', $this->fiche($repas).'/plats/'.$blanquette->getId().'/retirer', ['_token' => $jeton]);
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Blanquette est choisi dans une commande validée : il ne peut pas être retiré du repas.');
        self::assertCount(2, $this->relire($repas)->getPlatsProposes());

        $this->navigateur->submit($this->navigateur->getCrawler()->filter('#retirer-'.$colin->getId())->form());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Colin est retiré du repas.');
        self::assertCount(1, $this->relire($repas)->getPlatsProposes());
    }

    /** Décision : la suppression emporte les brouillons et commandes annulées, annoncés dans le dialogue. */
    public function testSupprimerUnRepasSansCommandeValidee(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();
        CommandeFactory::createOne(['repas' => $repas]);
        CommandeFactory::new()->annulee()->many(2)->create(['repas' => $repas]);
        $identifiant = $repas->getId();

        $page = $this->pageFiche($repas);
        self::assertSelectorTextContains('#supprimer-repas', 'brouillons : 1, annulées : 2');
        $this->navigateur->submit($page->filter('#supprimer-repas form')->form());
        self::assertResponseRedirects($this->planning($repas), message: 'F3.8 : retour au planning de la semaine du repas.');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Le repas est supprimé.');
        self::assertSame(0, RepasFactory::count(['id' => $identifiant]));
        self::assertSame(0, CommandeFactory::count(['repas' => $identifiant]));

        $vide = RepasFactory::createOne();
        $this->pageFiche($vide);
        self::assertSelectorTextContains('#supprimer-repas', 'Le repas et sa composition sont supprimés définitivement.');
    }

    /** RG-13 : un repas qui a des commandes validées ne se supprime pas ; la fiche invite à le dépublier. */
    public function testUnRepasAvecDesCommandesValideesNeSeSupprimePas(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();
        CommandeFactory::new()->validee()->create(['repas' => $repas]);

        $page = $this->pageFiche($repas);
        self::assertSelectorNotExists('#supprimer-repas');
        self::assertSelectorTextContains('#suppression-impossible', 'Ce repas a une commande validée : il ne peut pas être supprimé. Dépubliez-le');
        $jeton = (string) $page->filter('form.ed-action input[name="_token"]')->attr('value');

        $this->navigateur->request('POST', $this->fiche($repas).'/supprimer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);
        $this->navigateur->request('POST', $this->fiche($repas).'/supprimer', ['_token' => $jeton]);
        self::assertResponseRedirects($this->fiche($repas));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Ce repas a une commande validée : il ne peut pas être supprimé.');
        self::assertSame(1, RepasFactory::count(['id' => $repas->getId()]), 'Le repas est toujours là.');

        $this->navigateur->request('POST', self::PAGE.'/'.((int) $repas->getId() + 100).'/supprimer', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404);
        $this->navigateur->request('GET', self::PAGE.'/'.((int) $repas->getId() + 100).'/modifier');
        self::assertResponseStatusCodeSame(404);
    }

    /** Coche exactement ces établissements dans le formulaire. */
    private function cocher(Form $formulaire, int|string|null ...$identifiants): void
    {
        $voulus = array_map(strval(...), $identifiants);
        /** @var list<ChoiceFormField> $cases */
        $cases = $formulaire->get('repas[etablissements]');
        foreach ($cases as $case) {
            $valeur = $case->availableOptionValues()[0];
            \in_array($valeur, $voulus, true) ? $case->tick() : $case->untick();
        }
    }

    private function planning(Repas $repas): string
    {
        $date = $repas->getDate() ?? throw new \LogicException('Repas sans date.');

        return '/gestion/planning/'.$date->format('o').'-S'.(int) $date->format('W');
    }

    private function fiche(Repas $repas): string
    {
        return self::PAGE.'/'.$repas->getId();
    }

    private function relire(Repas $repas): Repas
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Repas::class, $repas->getId()) ?? throw new \LogicException('Repas introuvable.');
    }

    private function pageFiche(Repas $repas): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($repas));
    }

    private function pageModification(Repas $repas): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($repas).'/modifier');
    }
}
