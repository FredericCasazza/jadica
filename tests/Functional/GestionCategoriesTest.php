<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CategoriePlat;
use App\Entity\Utilisateur;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\PlatFactory;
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
 * Catégories de plats (F3.3) : liste ordonnée, réordonnancement, création, modification (libellé, position, limite
 * de choix, obligatoire), suspension et réactivation ; réservées aux administrateurs.
 * Critère : l'ordre est celui de la composition côté client (voir aussi CategoriePlatRepositoryTest).
 * Décisions : libellé unique, limite de choix de 0 à 10.
 */
final class GestionCategoriesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/categories';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testSeulsLesAdministrateursGerentLesCategories(): void
    {
        $categorie = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $plat = PlatFactory::new()->parDefaut()->create(['categorie' => $categorie]);
        $autre = PlatFactory::createOne(['categorie' => $categorie]);
        $chemins = [
            ['GET', self::PAGE],
            ['POST', self::PAGE.'/nouvelle'],
            ['POST', self::PAGE.'/ordre'],
            ['GET', $this->fiche($categorie)],
            ['POST', $this->fiche($categorie)],
            ['POST', $this->fiche($categorie).'/suspendre'],
            ['POST', $this->fiche($categorie).'/reactiver'],
            ['GET', $this->fiche($categorie).'/plats-par-defaut/possibles'],
            ['POST', $this->fiche($categorie).'/plats-par-defaut'],
            ['POST', $this->fiche($categorie).'/plats-par-defaut/'.$plat->getId().'/retirer'],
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
                $this->navigateur->request($methode, $chemin, ['categorie_plat' => ['libelle' => 'Pirate'], 'ordre' => [(string) $categorie->getId()], 'plat' => (string) $autre->getId()]);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }

        $enBase = $this->relire($categorie);
        self::assertSame('Entrée', $enBase->getLibelle());
        self::assertSame(1, $enBase->getPosition());
        self::assertTrue($enBase->isActif());
        self::assertSame(1, CategoriePlatFactory::count(), 'Aucune catégorie créée.');
        self::assertTrue(PlatFactory::find($plat->getId())->isParDefaut(), 'Plat par défaut non retiré.');
        self::assertFalse(PlatFactory::find($autre->getId())->isParDefaut(), 'Plat non ajouté.');
    }

    public function testLaBarreLateraleMeneAuxCategoriesPourLesAdministrateursSeulement(): void
    {
        $page = $this->page();
        self::assertSame(self::PAGE, $page->filter('.g-side')->selectLink('Catégories')->attr('href'));
        self::assertSelectorExists('.g-side a[aria-current="page"][href="'.self::PAGE.'"]');

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertSelectorNotExists('.g-side a[href="'.self::PAGE.'"]');
    }

    public function testLaListeMontreLesCategoriesDansLOrdreDeLaComposition(): void
    {
        $plat = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plat', 'position' => 2]);
        $entree = CategoriePlatFactory::new()->limiteeA(2)->create(['libelle' => 'Entrée', 'position' => 1]);
        $fromage = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 3]);

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-head', '2 catégories actives');
        $lignes = $page->filter('table.stack tbody tr');
        self::assertSame(['Entrée', 'Plat', 'Fromage'], $this->colonne($lignes, 2));
        self::assertSame(['2 plats', '1 plat', 'Illimité'], $this->colonne($lignes, 3));
        self::assertSame(['Facultative', 'Obligatoire', 'Facultative'], $this->colonne($lignes, 4));
        self::assertSame(['Active', 'Active', 'Inactive'], $this->colonne($lignes, 5));
        self::assertSelectorExists('a[href="'.$this->fiche($plat).'"]');
        self::assertSame(
            [(string) $entree->getId(), (string) $plat->getId(), (string) $fromage->getId()],
            $page->filter('form[action="'.self::PAGE.'/ordre"] input[name="ordre[]"]')->each(static fn (Crawler $champ): string => (string) $champ->attr('value')),
        );
        self::assertSelectorExists('form[data-controller="reordonner"] tbody tr[data-reordonner-target="ligne"] .poignee');
        self::assertSelectorExists('#deplacer-'.$entree->getId().'-monter[disabled]', 'Première ligne : « Monter » inactif.');
        self::assertSelectorExists('#deplacer-'.$fromage->getId().'-descendre[disabled]', 'Dernière ligne : « Descendre » inactif.');
        self::assertSelectorNotExists('#deplacer-'.$plat->getId().'-monter[disabled]');
        self::assertSelectorTextContains('#deplacer-'.$plat->getId().'-monter', 'Monter Plat');
        self::assertInputValueSame('categorie_plat[position]', '4', 'Nouvelle catégorie proposée après la dernière.');
        self::assertInputValueSame('categorie_plat[limiteChoix]', '0');
    }

    public function testUneListeVideLeDit(): void
    {
        $this->page();

        self::assertSelectorTextContains('.g-head', 'Aucune catégorie active');
        self::assertSelectorTextContains('.panel', 'Aucune catégorie');
        self::assertSelectorNotExists('table');
        self::assertInputValueSame('categorie_plat[position]', '1');
    }

    /** Critère : l'ordre choisi par glisser-déposer est enregistré (positions renumérotées de 1 à n). */
    public function testReordonnerParGlisserDeposer(): void
    {
        [$entree, $plat, $dessert] = $this->troisCategories();
        $formulaire = $this->page()->filter('form[action="'.self::PAGE.'/ordre"]')->form();
        $valeurs = $formulaire->getPhpValues();
        $valeurs['ordre'] = [(string) $dessert->getId(), (string) $entree->getId(), (string) $plat->getId()];

        $this->navigateur->request('POST', self::PAGE.'/ordre', $valeurs);

        self::assertResponseRedirects(self::PAGE);
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'L\'ordre des catégories est enregistré.');
        self::assertSame(['Dessert', 'Entrée', 'Plat'], $this->colonne($page->filter('table.stack tbody tr'), 2));
        self::assertSame([1, 2, 3], [$this->relire($dessert)->getPosition(), $this->relire($entree)->getPosition(), $this->relire($plat)->getPosition()]);
    }

    public function testMonterEtDescendreAuClavier(): void
    {
        [$entree, $plat, $dessert] = $this->troisCategories();
        $page = $this->page();

        $this->navigateur->submit($page->filter('#deplacer-'.$dessert->getId().'-monter')->form());
        self::assertResponseRedirects(self::PAGE, message: 'Sans ancre, que Turbo ne réafficherait pas.');
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Entrée', 'Dessert', 'Plat'], $this->colonne($page->filter('table.stack tbody tr'), 2));

        $this->navigateur->submit($page->filter('#deplacer-'.$entree->getId().'-descendre')->form());
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Dessert', 'Entrée', 'Plat'], $this->colonne($page->filter('table.stack tbody tr'), 2));

        // En tête de liste (bouton inactif dans la page, mais envoyé quand même) : l'ordre ne change pas.
        $valeurs = $page->filter('form[action="'.self::PAGE.'/ordre"]')->form()->getPhpValues();
        $this->navigateur->request('POST', self::PAGE.'/ordre', $valeurs + ['deplacer' => $dessert->getId().':monter']);
        $page = $this->navigateur->followRedirect();
        self::assertSame(['Dessert', 'Entrée', 'Plat'], $this->colonne($page->filter('table.stack tbody tr'), 2));
        self::assertSame(1, $this->relire($dessert)->getPosition());
        self::assertSame(3, $this->relire($plat)->getPosition());
    }

    public function testUnOrdrePerimeOuForgeEstRefuse(): void
    {
        [$entree, $plat, $dessert] = $this->troisCategories();
        $valeurs = $this->page()->filter('form[action="'.self::PAGE.'/ordre"]')->form()->getPhpValues();
        $e = (string) $entree->getId();
        $p = (string) $plat->getId();
        $d = (string) $dessert->getId();

        $cas = [
            'catégorie manquante' => [$p, $e],
            'catégorie en double' => [$p, $p, $e, $d],
            'catégorie inconnue' => [$p, $e, $d, '999999'],
            'identifiant non numérique' => [$p, $e, 'abc'],
            'aucune catégorie' => [],
        ];
        foreach ($cas as $nom => $ordre) {
            $this->navigateur->request('POST', self::PAGE.'/ordre', ['_token' => $valeurs['_token'], 'ordre' => $ordre]);
            self::assertResponseRedirects(self::PAGE, message: $nom);
            $this->navigateur->followRedirect();
            self::assertSelectorTextContains('.toast.err', 'La liste des catégories a changé entre-temps', $nom);
        }

        // Une catégorie créée après l'affichage de la liste : l'ordre affiché est périmé.
        CategoriePlatFactory::createOne(['libelle' => 'Fromage', 'position' => 4]);
        $this->navigateur->request('POST', self::PAGE.'/ordre', $valeurs + ['deplacer' => $p.':monter']);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'La liste des catégories a changé entre-temps');

        $this->navigateur->request('POST', self::PAGE.'/ordre', ['_token' => 'faux', 'ordre' => [$d, $p, $e]]);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');

        self::assertSame([1, 2, 3], [$this->relire($entree)->getPosition(), $this->relire($plat)->getPosition(), $this->relire($dessert)->getPosition()], 'Rien n\'a bougé.');
    }

    public function testCreerUneCategorie(): void
    {
        $page = $this->page();
        self::assertSelectorExists('dialog#nouvelle-categorie.drawer input[name="categorie_plat[libelle]"][autofocus][maxlength="35"]');
        self::assertSelectorExists('dialog#nouvelle-categorie input[name="categorie_plat[obligatoire]"][role="switch"][aria-describedby="categorie_plat_obligatoire_help"]');
        self::assertSelectorExists('dialog#nouvelle-categorie #categorie_plat_obligatoire_help');

        $formulaire = $page->filter('dialog#nouvelle-categorie form')->form([
            'categorie_plat[libelle]' => '  Plat  ',
            'categorie_plat[limiteChoix]' => '1',
            'categorie_plat[position]' => '2',
        ]);
        $this->interrupteur($formulaire)->tick();
        $this->navigateur->submit($formulaire);

        $categorie = $this->categorieNommee('Plat');
        self::assertResponseRedirects($this->fiche($categorie));
        self::assertSame(1, $categorie->getLimiteChoix());
        self::assertTrue($categorie->isObligatoire());
        self::assertSame(2, $categorie->getPosition());
        self::assertTrue($categorie->isActif());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La catégorie Plat est créée.');
        self::assertSelectorTextContains('h1', 'Plat');
        self::assertSelectorTextContains('.g-head', 'Obligatoire · 1 plat par commande');
    }

    /** Décisions : libellé unique (sans tenir compte des majuscules ni des accents) ; limite de choix de 0 à 10. */
    public function testUneSaisieInvalideEstRefusee(): void
    {
        CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $formulaire = $this->page()->filter('dialog#nouvelle-categorie form')->form();
        $valide = ['categorie_plat[libelle]' => 'Plat', 'categorie_plat[limiteChoix]' => '1', 'categorie_plat[position]' => '2'];

        $cas = [
            'libellé déjà utilisé' => [['categorie_plat[libelle]' => 'ENTREE'], 'Une catégorie porte déjà ce libellé.'],
            'libellé vide' => [['categorie_plat[libelle]' => '  '], 'Saisissez le libellé de la catégorie.'],
            'libellé trop long' => [['categorie_plat[libelle]' => str_repeat('a', 36)], 'Cette chaîne est trop longue.'],
            'limite vide' => [['categorie_plat[limiteChoix]' => ''], 'Saisissez la limite de choix (0 pour illimité).'],
            'limite négative' => [['categorie_plat[limiteChoix]' => '-1'], 'La limite de choix doit être comprise entre 0 et 10.'],
            'limite trop grande' => [['categorie_plat[limiteChoix]' => '11'], 'La limite de choix doit être comprise entre 0 et 10.'],
            'limite non numérique' => [['categorie_plat[limiteChoix]' => 'deux'], 'Saisissez un nombre entier.'],
            'position vide' => [['categorie_plat[position]' => ''], 'Saisissez l\'ordre d\'affichage.'],
            'position négative' => [['categorie_plat[position]' => '-1'], 'Cette valeur doit être supérieure ou égale à zéro.'],
            'position trop grande' => [['categorie_plat[position]' => '2147483648'], 'Cette valeur doit être inférieure ou égale à 2147483647.'],
        ];
        foreach ($cas as $nom => [$valeurs, $message]) {
            $page = $this->navigateur->submit($formulaire, array_merge($valide, $valeurs));
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('dialog#nouvelle-categorie', $message, $nom);
            self::assertSame('true', $page->filter('[data-dialogue-ouvert-value]')->attr('data-dialogue-ouvert-value'), 'Panneau rouvert : '.$nom);
            self::assertCount(1, $page->filter('table.stack tbody tr'), 'La liste reste affichée : '.$nom);
        }

        $this->navigateur->request('POST', self::PAGE.'/nouvelle', ['categorie_plat' => ['libelle' => 'Plat', 'limiteChoix' => '1', 'position' => '2', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame(1, CategoriePlatFactory::count());

        $this->navigateur->submit($formulaire, array_merge($valide, ['categorie_plat[limiteChoix]' => '10']));
        self::assertResponseRedirects(message: 'Limite maximale acceptée.');
        $this->navigateur->submit($formulaire, array_merge($valide, ['categorie_plat[libelle]' => 'Dessert', 'categorie_plat[limiteChoix]' => '0', 'categorie_plat[position]' => '0']));
        self::assertResponseRedirects(message: 'Limite et position à zéro acceptées.');
        $this->navigateur->submit($formulaire, array_merge($valide, ['categorie_plat[libelle]' => 'Fromage', 'categorie_plat[position]' => '2147483647']));
        self::assertResponseRedirects(message: 'Position maximale acceptée.');
        self::assertFalse($this->categorieNommee('Dessert')->isObligatoire(), 'Interrupteur non coché : facultative.');
    }

    public function testModifierUneCategorie(): void
    {
        $categorie = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plat', 'position' => 2]);
        CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]);
        $formulaire = $this->pageFiche($categorie)->filter('form[name="categorie_plat"]')->form();
        self::assertInputValueSame('categorie_plat[libelle]', 'Plat');
        self::assertInputValueSame('categorie_plat[limiteChoix]', '1');
        self::assertCheckboxChecked('categorie_plat[obligatoire]');
        self::assertInputValueSame('categorie_plat[position]', '2');
        self::assertSelectorTextContains('.fiche-reduite', 'les commandes déjà validées ne sont pas reprises');

        $this->navigateur->submit($formulaire, ['categorie_plat[libelle]' => 'Plat']);
        self::assertResponseRedirects($this->fiche($categorie), message: 'Son propre libellé est accepté.');

        $this->navigateur->submit($formulaire, ['categorie_plat[libelle]' => 'dessert']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="categorie_plat"]', 'Une catégorie porte déjà ce libellé.');
        self::assertSelectorTextContains('h1', 'Plat', 'Une saisie refusée ne touche pas la catégorie.');

        $this->navigateur->submit($formulaire, ['categorie_plat[limiteChoix]' => '11']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->relire($categorie)->getLimiteChoix());

        $this->navigateur->request('POST', $this->fiche($categorie), ['categorie_plat' => ['libelle' => 'Pirate', 'limiteChoix' => '1', 'position' => '1', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame('Plat', $this->relire($categorie)->getLibelle());

        $this->interrupteur($formulaire)->untick();
        $this->navigateur->submit($formulaire, ['categorie_plat[libelle]' => 'Plat principal', 'categorie_plat[limiteChoix]' => '0', 'categorie_plat[position]' => '5']);
        self::assertResponseRedirects($this->fiche($categorie));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La catégorie Plat principal est enregistrée.');
        self::assertSelectorTextContains('.g-head', 'Facultative · illimité par commande');
        $categorie = $this->relire($categorie);
        self::assertSame('Plat principal', $categorie->getLibelle());
        self::assertSame(CategoriePlat::SANS_LIMITE, $categorie->getLimiteChoix());
        self::assertFalse($categorie->isObligatoire());
        self::assertSame(5, $categorie->getPosition());
    }

    public function testSuspendreEtReactiverUneCategorie(): void
    {
        $categorie = CategoriePlatFactory::createOne(['libelle' => 'Fromage']);
        $page = $this->pageFiche($categorie);
        self::assertSelectorTextContains('dialog#statut-categorie', 'Fromage ne sera plus proposée dans les fiches plats');

        $this->navigateur->request('POST', $this->fiche($categorie).'/suspendre', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        self::assertTrue($this->relire($categorie)->isActif());

        $this->navigateur->submit($page->filter('dialog#statut-categorie form')->form());
        self::assertResponseRedirects($this->fiche($categorie));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La catégorie Fromage est suspendue.');
        self::assertSelectorTextContains('.statut-fiche .chip', 'Inactive');
        self::assertSelectorTextContains('.fiche-reduite', 'Catégorie suspendue');
        self::assertSelectorTextContains('dialog#statut-categorie', 'sera de nouveau proposée');
        self::assertFalse($this->relire($categorie)->isActif());

        $this->navigateur->loginUser($this->administrateur, 'principal');
        $page = $this->navigateur->request('GET', $this->fiche($categorie));
        $this->navigateur->submit($page->filter('dialog#statut-categorie form')->form());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La catégorie Fromage est réactivée.');
        self::assertTrue($this->relire($categorie)->isActif());
    }

    public function testUneCategorieInexistanteRepond404(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        $suites = [['GET', ''], ['POST', ''], ['POST', '/suspendre'], ['POST', '/reactiver'], ['GET', '/plats-par-defaut/possibles'], ['POST', '/plats-par-defaut'], ['POST', '/plats-par-defaut/1/retirer']];
        foreach ($suites as [$methode, $suite]) {
            $this->navigateur->request($methode, self::PAGE.'/999999'.$suite);
            self::assertResponseStatusCodeSame(404, $methode.' '.$suite);
        }
    }

    /** F3.9 : panneau « Plats par défaut » : recherche, ajout, retrait ; un plat suspendu est signalé. */
    public function testAjouterEtRetirerDesPlatsParDefaut(): void
    {
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert']);
        PlatFactory::new()->parDefaut()->inactif()->create(['libelle' => 'Compote', 'categorie' => $dessert]);
        $flan = PlatFactory::createOne(['libelle' => 'Flan', 'categorie' => $dessert]);
        PlatFactory::createOne(['libelle' => 'Fruit', 'categorie' => $dessert]);
        PlatFactory::new()->inactif()->create(['libelle' => 'Flan coco', 'categorie' => $dessert]);
        PlatFactory::createOne(['libelle' => 'Flan d\'ailleurs']);

        $page = $this->pageFiche($dessert);
        self::assertSelectorTextContains('.par-defaut', 'ajoutés d\'office à chaque nouveau repas');
        self::assertSame(['Compote'], $page->filter('.par-defaut .ed-list li b')->each(static fn (Crawler $b): string => $b->text()));
        self::assertSelectorTextContains('.par-defaut .ed-list', 'Plat suspendu, non ajouté aux nouveaux repas');

        $resultats = $this->navigateur->submit($page->filter('.par-defaut form[role="search"]')->form(), ['q' => 'flan']);
        self::assertResponseIsSuccessful();
        self::assertSame(['Flan'], $resultats->filter('turbo-frame#par-defaut-possibles li b')->each(static fn (Crawler $b): string => $b->text()), 'Fiches actives de la catégorie, pas encore par défaut.');

        $this->navigateur->submit($resultats->filter('turbo-frame#par-defaut-possibles form')->form());
        self::assertResponseRedirects($this->fiche($dessert));
        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Flan sera ajouté d\'office aux nouveaux repas.');
        self::assertSame(['Compote', 'Flan'], $page->filter('.par-defaut .ed-list li b')->each(static fn (Crawler $b): string => $b->text()));

        $this->navigateur->request('GET', $this->fiche($dessert).'/plats-par-defaut/possibles?q=zzz');
        self::assertSelectorTextContains('turbo-frame#par-defaut-possibles', 'Aucune fiche active de cette catégorie ne contient « zzz ».');

        $this->navigateur->request('POST', $this->fiche($dessert).'/plats-par-defaut/'.$flan->getId().'/retirer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        $page = $this->navigateur->request('GET', $this->fiche($dessert));
        $this->navigateur->submit($page->filter('#retirer-par-defaut-'.$flan->getId())->form());
        self::assertResponseRedirects($this->fiche($dessert));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Flan n\'est plus un plat par défaut.');
        self::assertFalse(PlatFactory::find($flan->getId())->isParDefaut());
    }

    /** F3.9 : un plat d'une autre catégorie, suspendu ou inconnu est refusé, avec un message ou une 404. */
    public function testUnPlatParDefautInterditEstRefuse(): void
    {
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert']);
        $ailleurs = PlatFactory::new()->parDefaut()->create(['libelle' => 'Salade']);
        $suspendu = PlatFactory::new()->inactif()->create(['libelle' => 'Flan coco', 'categorie' => $dessert]);
        $page = $this->pageFiche($dessert);
        // Jeton « categories », commun aux formulaires de la fiche.
        $jeton = (string) $page->filter('dialog#statut-categorie input[name="_token"]')->attr('value');
        $ajouter = $this->fiche($dessert).'/plats-par-defaut';

        $this->navigateur->request('POST', $ajouter, ['_token' => $jeton, 'plat' => (string) $ailleurs->getId()]);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Salade n\'est pas un plat de cette catégorie.');

        $this->navigateur->request('POST', $ajouter, ['_token' => $jeton, 'plat' => (string) $suspendu->getId()]);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Flan coco est suspendu : réactivez sa fiche pour en faire un plat par défaut.');

        $this->navigateur->request('POST', $this->fiche($dessert).'/plats-par-defaut/'.$ailleurs->getId().'/retirer', ['_token' => $jeton]);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Salade n\'est pas un plat de cette catégorie.');

        foreach (['999999', 'abc', ''] as $identifiant) {
            $this->navigateur->request('POST', $ajouter, ['_token' => $jeton, 'plat' => $identifiant]);
            self::assertResponseStatusCodeSame(404, 'Plat « '.$identifiant.' ».');
        }
        $this->navigateur->request('POST', $this->fiche($dessert).'/plats-par-defaut/999999/retirer', ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(404);

        self::assertTrue(PlatFactory::find($ailleurs->getId())->isParDefaut());
        self::assertFalse(PlatFactory::find($suspendu->getId())->isParDefaut());
    }

    /** @return array{CategoriePlat, CategoriePlat, CategoriePlat} Entrée, Plat, Dessert, aux positions 1, 2, 3 */
    private function troisCategories(): array
    {
        return [
            CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]),
            CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 2]),
            CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]),
        ];
    }

    private function interrupteur(Form $formulaire): ChoiceFormField
    {
        $champ = $formulaire['categorie_plat[obligatoire]'];
        self::assertInstanceOf(ChoiceFormField::class, $champ);

        return $champ;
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

    private function pageFiche(CategoriePlat $categorie): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($categorie));
    }

    private function fiche(CategoriePlat $categorie): string
    {
        return self::PAGE.'/'.$categorie->getId();
    }

    private function categorieNommee(string $libelle): CategoriePlat
    {
        $categorie = self::getContainer()->get(EntityManagerInterface::class)->getRepository(CategoriePlat::class)->findOneBy(['libelle' => $libelle]);
        self::assertNotNull($categorie, 'Catégorie « '.$libelle.' » en base.');

        return $categorie;
    }

    private function relire(CategoriePlat $categorie): CategoriePlat
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(CategoriePlat::class, $categorie->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
