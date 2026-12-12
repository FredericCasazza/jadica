<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Allergene;
use App\Entity\Plat;
use App\Entity\Utilisateur;
use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Field\FormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Fiches plats (F3.4) : liste filtrable, création, modification (allergènes, labels, valeurs nutritionnelles,
 * illustration, photo), aperçu, suspension et réactivation ; réservées aux administrateurs.
 * Critères : l'illustration générée s'affiche sans photo ; un plat désactivé reste affiché dans les repas existants
 * (voir aussi PlatRepositoryTest et GestionPlatsTest).
 * Décisions : intitulé unique dans sa catégorie ; « Aucun allergène majeur » à cocher faute d'allergène ; photo JPEG ou
 * PNG de 2 Mo et 24 mégapixels au plus.
 */
final class GestionPlatsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/plats';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;
    private string $sources;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
        $this->sources = sys_get_temp_dir().'/sources-photos-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->sources);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->sources, (string) self::getContainer()->getParameter('dossier_photos_plats')]);
        parent::tearDown();
    }

    public function testSeulsLesAdministrateursGerentLesPlats(): void
    {
        $plat = PlatFactory::createOne(['libelle' => 'Blanquette']);
        $chemins = [
            ['GET', self::PAGE],
            ['GET', self::PAGE.'/nouveau'],
            ['POST', self::PAGE.'/nouveau'],
            ['GET', $this->fiche($plat)],
            ['POST', $this->fiche($plat)],
            ['POST', $this->fiche($plat).'/suspendre'],
            ['POST', $this->fiche($plat).'/reactiver'],
            ['GET', self::PAGE.'/illustration?libelle=Soupe'],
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
                $this->navigateur->request($methode, $chemin, ['plat' => ['libelle' => 'Pirate']]);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }

        $enBase = $this->relire($plat);
        self::assertSame('Blanquette', $enBase->getLibelle());
        self::assertTrue($enBase->isActif());
        self::assertSame(1, PlatFactory::count(), 'Aucun plat créé.');
    }

    public function testLaBarreLateraleMeneAuxPlatsPourLesAdministrateursSeulement(): void
    {
        $page = $this->page();
        self::assertSame(self::PAGE, $page->filter('.g-side')->selectLink('Plats')->attr('href'));
        self::assertSelectorExists('.g-side a[aria-current="page"][href="'.self::PAGE.'"]');

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertSelectorNotExists('.g-side a[href="'.self::PAGE.'"]');
    }

    /** Critère : sans photo, l'illustration générée s'affiche (liste, fiche, aperçu). */
    public function testLaListeMontreLesPlatsAvecLeurIllustration(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $velouté = PlatFactory::new()->avecAllergenes('lait', 'celeri')->avecLabels(LabelPlat::Bio)->create([
            'libelle' => 'Velouté', 'categorie' => $entree, 'calories' => 1200, 'forme' => FormeAssiette::Soupe,
        ]);
        PlatFactory::new()->inactif()->create(['libelle' => 'Ancien plat', 'categorie' => CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter']), 'calories' => null]);
        RepasFactory::new()->avecPlats($velouté)->create();

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.g-head', '1 fiche plat active');
        $lignes = $page->filter('table.liste-plats tbody tr');
        self::assertSame(['Ancien plat', 'Velouté'], $this->colonne($lignes, 1));
        self::assertSame(['Goûter (suspendue)', 'Entrée'], $this->colonne($lignes, 2));
        self::assertSame(['Aucun', 'Lait, Céleri'], $this->colonne($lignes, 3), 'Dans l\'ordre réglementaire.');
        self::assertSame(['', 'Bio'], $this->colonne($lignes, 4));
        self::assertSame(['—', '1 200'], $this->colonne($lignes, 5));
        self::assertSame(['0', '1'], $this->colonne($lignes, 6), 'Nombre de repas où le plat est proposé.');
        self::assertSame(['Inactive', 'Active'], $this->colonne($lignes, 7));
        self::assertSelectorExists('a[href="'.$this->fiche($velouté).'"]');
        self::assertCount(2, $page->filter('.cell-dish .visuel-plat.tl-pic[aria-hidden="true"] svg.plate'), 'Illustration générée, décorative à côté du libellé.');
        self::assertSelectorNotExists('.cell-dish img');
        self::assertSame(self::PAGE.'/nouveau', $page->selectLink('Nouvelle fiche plat')->attr('href'));
    }

    public function testLesFiltresSontDansLAdresseEtGardesParLaPagination(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $dessert = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Dessert']);
        for ($numero = 1; $numero <= 22; ++$numero) {
            PlatFactory::new()->avecLabels(LabelPlat::Bio)->avecAllergenes('lait')->create(['libelle' => \sprintf('Salade %02d', $numero), 'categorie' => $entree]);
        }
        PlatFactory::new()->inactif()->create(['libelle' => 'Tarte', 'categorie' => $dessert]);
        $lait = (string) AllergeneFactory::parCodes('lait')[0]->getId();

        $page = $this->page('?q=salade&categorie='.$entree->getId().'&label=bio&allergene='.$lait.'&statut=actifs');

        self::assertCount(20, $page->filter('table.liste-plats tbody tr'), '20 fiches par page.');
        self::assertSelectorTextContains('.pager', '22 éléments');
        self::assertSame('salade', $page->filter('input[name="q"]')->attr('value'));
        self::assertSame((string) $entree->getId(), $page->filter('select[name="categorie"] option[selected]')->attr('value'));
        self::assertSame('bio', $page->filter('select[name="label"] option[selected]')->attr('value'));
        self::assertSame($lait, $page->filter('select[name="allergene"] option[selected]')->attr('value'));
        self::assertSelectorTextContains('select[name="allergene"] option[selected]', 'Contient : Lait');
        self::assertSelectorTextContains('select[name="categorie"]', 'Dessert (désactivée)');
        self::assertSelectorExists('.seg a.on[href*="statut=actifs"]');
        $suivante = (string) $page->filter('.pager a[rel="next"]')->attr('href');
        foreach (['q=salade', 'categorie='.$entree->getId(), 'label=bio', 'allergene='.$lait, 'statut=actifs', 'page=2'] as $parametre) {
            self::assertStringContainsString($parametre, $suivante);
        }

        $page = $this->navigateur->request('GET', $suivante);
        self::assertSame(['Salade 21', 'Salade 22'], $this->colonne($page->filter('table.liste-plats tbody tr'), 1));

        $page = $this->navigateur->request('GET', self::PAGE.'?categorie=999999&label=inconnu&allergene=abc&statut=perdus');
        self::assertResponseIsSuccessful('Filtres inconnus ignorés.');
        self::assertCount(20, $page->filter('table.liste-plats tbody tr'));

        $this->navigateur->request('GET', self::PAGE.'?q=introuvable');
        self::assertSelectorTextContains('.panel', 'Aucun plat trouvé');
        self::assertSelectorExists('a[href="'.self::PAGE.'"]', 'Lien « Effacer les filtres ».');
    }

    public function testUneListeVideLeDit(): void
    {
        $this->page();

        self::assertSelectorTextContains('.g-head', 'Aucune fiche plat active');
        self::assertSelectorTextContains('.panel', 'Aucune fiche plat');
        self::assertSelectorNotExists('table');
    }

    public function testCreerUnPlat(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 2]);
        $plat = CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 1]);
        CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter']);
        $page = $this->pageCreation();

        self::assertSame(['', (string) $plat->getId(), (string) $entree->getId()], $page->filter('select[name="plat[categorie]"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')), 'Catégories actives, dans l\'ordre de la composition (RG-19).');
        self::assertCount(14, $page->filter('input[name="plat[allergenes][]"]'), 'Les 14 allergènes.');
        self::assertCount(5, $page->filter('input[name="plat[labels][]"]'));
        self::assertSelectorExists('form[enctype="multipart/form-data"] input[type="file"][name="plat[photo]"][accept="image/jpeg,image/png"]');
        self::assertSelectorNotExists('input[name="plat[retirerPhoto]"]', 'Pas de photo à retirer.');

        $formulaire = $page->filter('form[name="plat"]')->form();
        // Ce que fait le contrôleur Stimulus allergenes quand on coche un allergène.
        $this->case($formulaire, 'plat[aucunAllergene]')->untick();
        $this->cocher($formulaire, 'plat[allergenes]', AllergeneFactory::parCodes('lait', 'celeri'));
        $this->cocher($formulaire, 'plat[labels]', ['bio', 'vegetarien']);
        $this->navigateur->submit($formulaire, [
            'plat[libelle]' => '  Velouté de potimarron ',
            'plat[categorie]' => (string) $entree->getId(),
            'plat[description]' => 'Potimarron rôti, crème fraîche.',
            'plat[calories]' => '180',
            'plat[proteines]' => '4',
            'plat[glucides]' => '',
            'plat[lipides]' => '0',
            'plat[sel]' => '0.8',
            'plat[forme]' => 'soupe',
            'plat[couleurPrincipale]' => '#e58b3a',
        ]);

        $cree = $this->platNomme('Velouté de potimarron');
        self::assertResponseRedirects($this->fiche($cree));
        self::assertSame('Entrée', $cree->getCategorie()?->getLibelle());
        self::assertSame('Potimarron rôti, crème fraîche.', $cree->getDescription());
        self::assertCount(2, $cree->getAllergenes());
        self::assertEquals([LabelPlat::Vegetarien, LabelPlat::Bio], $cree->getLabels());
        self::assertSame([180, 4, null, 0, '0.80'], [$cree->getCalories(), $cree->getProteines(), $cree->getGlucides(), $cree->getLipides(), $cree->getSel()]);
        self::assertSame(FormeAssiette::Soupe, $cree->getForme());
        self::assertSame(['#E58B3A', Plat::COULEURS_PAR_DEFAUT[1], Plat::COULEURS_PAR_DEFAUT[2]], $cree->getCouleurs());
        self::assertNull($cree->getPhoto());
        self::assertTrue($cree->isActif());

        $page = $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La fiche plat Velouté de potimarron est créée.');
        self::assertSelectorTextContains('h1', 'Velouté de potimarron');
        self::assertCount(1, $page->filter('.apercu-plat .ds-pic svg.plate'), 'Critère : illustration générée sans photo.');
        self::assertSelectorTextContains('.apercu-plat .ds-cat', 'Entrée');
        self::assertSelectorTextContains('.apercu-plat .ds-desc', 'Potimarron rôti, crème fraîche.');
        self::assertSelectorTextContains('.apercu-plat .labs', 'Bio');
        self::assertSame(['Céleri', 'Lait'], $page->filter('.apercu-plat .allerg li.on')->each(static fn (Crawler $li): string => trim((string) preg_replace('/ : .*$/', '', $li->text()))));
        self::assertCount(14, $page->filter('.apercu-plat .allerg li'));
        self::assertSame(['180 kcal', '4 g', 'Non renseigné', '0 g', '0,80 g'], $page->filter('.apercu-plat .nutri td')->each(static fn (Crawler $td): string => $td->text()));
    }

    /**
     * Décision : « Aucun allergène majeur » déclare un plat sans allergène ; il est coché d'office à la création
     * (responsable du projet, revue de F3.5) et s'exclut avec les allergènes (contrôleur Stimulus allergenes).
     */
    public function testUnPlatSansAllergeneSeDeclare(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $page = $this->pageCreation();
        self::assertCheckboxChecked('plat[aucunAllergene]', 'Coché d\'office à la création.');
        self::assertCount(1, $page->filter('fieldset[data-controller="allergenes"] input[name="plat[aucunAllergene]"][data-allergenes-target="aucun"][data-action="allergenes#choisirAucun"]'));
        self::assertCount(14, $page->filter('fieldset[data-controller="allergenes"] input[name="plat[allergenes][]"][data-allergenes-target="allergene"][data-action="allergenes#choisirAllergene"]'));
        $formulaire = $page->filter('form[name="plat"]')->form();
        $this->navigateur->submit($formulaire, ['plat[libelle]' => 'Salade verte', 'plat[categorie]' => (string) $entree->getId()]);

        $plat = $this->platNomme('Salade verte');
        self::assertResponseRedirects($this->fiche($plat));
        self::assertCount(0, $plat->getAllergenes());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.apercu-plat', 'Aucun allergène majeur.');
        self::assertSelectorNotExists('.apercu-plat .allerg');
        self::assertCheckboxChecked('plat[aucunAllergene]');
        self::assertNull($plat->getForme());
        self::assertNull($plat->getCouleurs(), 'Couleurs par défaut non enregistrées.');
    }

    /**
     * Demande du responsable du projet (revue de F3.5) : formes par ordre alphabétique, assiette neutre en tête, chacune
     * avec ses couleurs ; forme proposée d'après l'intitulé (contrôleur Stimulus illustration, SuggestionIllustration).
     */
    public function testLaFormeDIllustrationEstProposeeDApresLIntitule(): void
    {
        $page = $this->pageCreation();
        $options = $page->filter('select[name="plat[forme]"] option');
        $libelles = $options->each(static fn (Crawler $option): string => $option->text());
        self::assertSame('Assiette neutre (par défaut)', $libelles[0]);
        $formes = \array_slice($libelles, 1);
        $triees = $formes;
        new \Collator('fr_FR')->sort($triees);
        self::assertSame($triees, $formes, 'Formes par ordre alphabétique.');
        self::assertSame(['Agrume', 'Boulettes', 'Charcuterie'], \array_slice($formes, 0, 3));
        self::assertCount(\count(FormeAssiette::cases()), $formes);

        self::assertSame(json_encode(FormeAssiette::Soupe->couleurs()), $page->filter('select[name="plat[forme]"] option[value="soupe"]')->attr('data-couleurs'));
        self::assertSame(json_encode(Plat::COULEURS_PAR_DEFAUT), $page->filter('select[name="plat[forme]"]')->attr('data-couleurs'));
        self::assertSame('illustration', $page->filter('form[name="plat"]')->attr('data-controller'));
        self::assertSame('/gestion/plats/illustration', $page->filter('form[name="plat"]')->attr('data-illustration-url-value'));
        self::assertSame('change->illustration#proposer blur->illustration#proposer', $page->filter('input[name="plat[libelle]"]')->attr('data-action'));
        self::assertSame('true', $page->filter('form[name="plat"]')->attr('data-illustration-nouvelle-value'), 'Création : un intitulé pré-rempli est proposé en quittant le champ.');
        self::assertSelectorExists('input[name="plat[libelle]"][autofocus]', 'Création : le curseur est dans l\'intitulé (F3.8).');
        self::assertCount(3, $page->filter('input[type="color"][data-illustration-target="couleur"]'));

        $cas = ['Velouté de potiron' => 'soupe', 'Carottes râpées' => 'rapee', 'POULET basquaise' => 'volaille', 'Steak haché' => 'viande', 'Plat mystère' => null, '' => null];
        foreach ($cas as $libelle => $forme) {
            $this->navigateur->request('GET', self::PAGE.'/illustration', ['libelle' => $libelle]);
            self::assertResponseIsSuccessful();
            self::assertSame(['forme' => $forme], json_decode((string) $this->navigateur->getResponse()->getContent(), true), $libelle);
        }
    }

    /** Décisions : intitulé unique dans sa catégorie ; allergènes déclarés ; photo JPEG ou PNG de 2 Mo et 24 mégapixels au plus. */
    public function testUneSaisieInvalideEstRefusee(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert']);
        $goûter = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter']);
        PlatFactory::createOne(['libelle' => 'Velouté', 'categorie' => $entree]);
        $formulaire = $this->pageCreation()->filter('form[name="plat"]')->form();
        $this->case($formulaire, 'plat[aucunAllergene]')->tick();
        // Chaque cas part d'une saisie valide : le formulaire garde les valeurs du cas précédent.
        $valide = ['plat[libelle]' => 'Salade', 'plat[categorie]' => (string) $entree->getId(), 'plat[calories]' => '', 'plat[proteines]' => '', 'plat[sel]' => '', 'plat[couleurPrincipale]' => Plat::COULEURS_PAR_DEFAUT[0]];

        $cas = [
            'intitulé déjà utilisé dans la catégorie' => [['plat[libelle]' => 'VELOUTE'], 'Une fiche de cette catégorie porte déjà cet intitulé.'],
            'intitulé vide' => [['plat[libelle]' => '  '], 'Saisissez l\'intitulé du plat.'],
            'intitulé trop long' => [['plat[libelle]' => str_repeat('a', 256)], 'Cette chaîne est trop longue.'],
            'sans catégorie' => [['plat[categorie]' => ''], 'Choisissez la catégorie du plat.'],
            'calories négatives' => [['plat[calories]' => '-1'], 'Cette valeur doit être supérieure ou égale à zéro.'],
            'calories trop grandes' => [['plat[calories]' => '2147483648'], 'Cette valeur doit être inférieure ou égale à 2147483647.'],
            'protéines non numériques' => [['plat[proteines]' => 'beaucoup'], 'Saisissez un nombre.'],
            'sel trop grand' => [['plat[sel]' => '100'], 'Le sel doit être compris entre 0 et 99,99 g par portion.'],
            'sel négatif' => [['plat[sel]' => '-0.5'], 'Le sel doit être compris entre 0 et 99,99 g par portion.'],
            'couleur invalide' => [['plat[couleurPrincipale]' => 'rouge'], 'Cette valeur n\'est pas une couleur CSS valide.'],
        ];
        foreach ($cas as $nom => [$valeurs, $message]) {
            $this->navigateur->submit($formulaire, array_merge($valide, $valeurs));
            self::assertResponseStatusCodeSame(422, $nom);
            self::assertSelectorTextContains('form[name="plat"]', $message, $nom);
        }

        // Catégorie désactivée, forgée : refusée (RG-19).
        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['plat' => ['libelle' => 'Pain', 'categorie' => (string) $goûter->getId(), 'aucunAllergene' => '1', 'couleurPrincipale' => '#C9B79C', 'couleurSecondaire' => '#E8DCC8', 'couleurAccent' => '#7C9A4E', '_token' => $this->jeton($formulaire)]]);
        self::assertResponseStatusCodeSame(422, 'Catégorie désactivée.');

        $sansDeclaration = $this->pageCreation()->filter('form[name="plat"]')->form();
        $this->case($sansDeclaration, 'plat[aucunAllergene]')->untick();
        $this->navigateur->submit($sansDeclaration, $valide);
        self::assertResponseStatusCodeSame(422, 'Allergènes non déclarés.');
        self::assertSelectorTextContains('form[name="plat"]', 'Déclarez les allergènes, ou cochez « Aucun allergène majeur ».');
        self::assertSelectorExists('input[name="plat[aucunAllergene]"][aria-invalid="true"]');

        $this->cocher($formulaire, 'plat[allergenes]', AllergeneFactory::parCodes('gluten'));
        $this->navigateur->submit($formulaire, $valide);
        self::assertResponseStatusCodeSame(422, 'Allergène coché et « Aucun » coché.');
        self::assertSelectorTextContains('form[name="plat"]', 'Des allergènes sont cochés : décochez « Aucun allergène majeur ».');

        $formulaire = $this->pageCreation()->filter('form[name="plat"]')->form();
        $this->case($formulaire, 'plat[aucunAllergene]')->tick();
        $this->photo($formulaire)->upload($this->image('anime.gif', 'gif'));
        $this->navigateur->submit($formulaire, $valide);
        self::assertResponseStatusCodeSame(422, 'Photo GIF.');
        self::assertSelectorTextContains('form[name="plat"]', 'La photo doit être au format JPEG ou PNG.');

        $lourde = $this->sources.'/lourde.jpg';
        file_put_contents($lourde, random_bytes(2 * 1024 * 1024 + 1));
        $this->photo($formulaire)->upload($lourde);
        $this->navigateur->submit($formulaire, $valide);
        self::assertResponseStatusCodeSame(422, 'Photo de plus de 2 Mo.');
        self::assertSelectorTextContains('form[name="plat"]', 'La photo est trop lourde');

        // Revue de F3.4 : légère mais de plus de 24 mégapixels, elle épuisait la mémoire de PHP (erreur 500).
        $immense = imagecreate(6000, 4001);
        self::assertNotFalse($immense);
        imagecolorallocate($immense, 200, 120, 60);
        imagepng($immense, $this->sources.'/immense.png', 9);
        $this->photo($formulaire)->upload($this->sources.'/immense.png');
        $this->navigateur->submit($formulaire, $valide);
        self::assertResponseStatusCodeSame(422, 'Photo de plus de 24 mégapixels.');
        self::assertSelectorTextContains('form[name="plat"]', 'La photo est trop grande en pixels : 24 mégapixels au plus');

        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['plat' => ['libelle' => 'Pirate', 'categorie' => (string) $entree->getId(), 'aucunAllergene' => '1', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame(1, PlatFactory::count(), 'Rien de créé.');

        $formulaire = $this->pageCreation()->filter('form[name="plat"]')->form();
        $this->case($formulaire, 'plat[aucunAllergene]')->tick();
        $this->navigateur->submit($formulaire, ['plat[libelle]' => 'Velouté', 'plat[categorie]' => (string) $dessert->getId(), 'plat[sel]' => '99.99', 'plat[calories]' => '2147483647']);
        self::assertResponseRedirects(message: 'Même intitulé dans une autre catégorie ; bornes acceptées.');

        // Envoi sans les champs de couleur (formulaire forgé) : couleurs par défaut, pas d'erreur 500.
        $this->navigateur->request('POST', self::PAGE.'/nouveau', ['plat' => ['libelle' => 'Pain', 'categorie' => (string) $dessert->getId(), 'aucunAllergene' => '1', '_token' => $this->jeton($formulaire)]]);
        self::assertResponseRedirects();
        self::assertNull($this->platNomme('Pain')->getCouleurs());
    }

    public function testAjouterRemplacerEtRetirerLaPhoto(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $formulaire = $this->pageCreation()->filter('form[name="plat"]')->form();
        $this->case($formulaire, 'plat[aucunAllergene]')->tick();
        $this->photo($formulaire)->upload($this->image('grande.png', 'png', 1600, 900));
        $this->navigateur->submit($formulaire, ['plat[libelle]' => 'Tarte', 'plat[categorie]' => (string) $entree->getId()]);

        $plat = $this->platNomme('Tarte');
        $premiere = (string) $plat->getPhoto();
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.jpg$/', $premiere);
        $fichier = $this->dossierPhotos().'/'.$premiere;
        self::assertFileExists($fichier);
        self::assertSame([800, 450], \array_slice((array) getimagesize($fichier), 0, 2), 'Photo redimensionnée.');

        $page = $this->navigateur->followRedirect();
        self::assertSame('/medias/plats/'.$premiere, $page->filter('.apercu-plat .ds-pic img.photo-plat')->attr('src'));
        self::assertSame('Tarte', $page->filter('.apercu-plat .ds-pic img')->attr('alt'));
        self::assertSelectorNotExists('.apercu-plat .ds-pic svg', 'La photo remplace l\'illustration.');
        self::assertSelectorExists('.photo-actuelle img[alt=""]');
        $this->navigateur->request('GET', self::PAGE);
        self::assertSelectorExists('.cell-dish img[src="/medias/plats/'.$premiere.'"]');

        $formulaire = $this->navigateur->request('GET', $this->fiche($plat))->filter('form[name="plat"]')->form();
        $this->photo($formulaire)->upload($this->image('nouvelle.jpg', 'jpeg'));
        $this->navigateur->submit($formulaire);
        $seconde = (string) $this->relire($plat)->getPhoto();
        self::assertNotSame($premiere, $seconde);
        self::assertFileDoesNotExist($fichier, 'Ancienne photo supprimée.');
        self::assertFileExists($this->dossierPhotos().'/'.$seconde);

        $formulaire = $this->navigateur->request('GET', $this->fiche($plat))->filter('form[name="plat"]')->form();
        $this->case($formulaire, 'plat[retirerPhoto]')->tick();
        $this->navigateur->submit($formulaire);
        self::assertNull($this->relire($plat)->getPhoto());
        self::assertFileDoesNotExist($this->dossierPhotos().'/'.$seconde);
        $this->navigateur->followRedirect();
        self::assertSelectorExists('.apercu-plat .ds-pic svg.plate', 'Critère : l\'illustration revient sans photo.');
    }

    /** Une photo dont l'en-tête est valide mais le contenu abîmé passe les contrôles de format : refusée à la lecture. */
    public function testUnePhotoIllisibleEstRefuseeSansToucherAuPlat(): void
    {
        $plat = PlatFactory::createOne(['libelle' => 'Tarte']);
        $png = (string) file_get_contents($this->image('source.png', 'png'));
        $abimee = $this->sources.'/abimee.png';
        file_put_contents($abimee, substr($png, 0, 33).str_repeat("\0", 64));

        $formulaire = $this->pageFiche($plat)->filter('form[name="plat"]')->form();
        $this->case($formulaire, 'plat[aucunAllergene]')->tick();
        $this->photo($formulaire)->upload($abimee);
        $this->navigateur->submit($formulaire, ['plat[libelle]' => 'Tarte aux pommes']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="plat"]', 'La photo ne peut pas être lue ; essayez avec un autre fichier.');
        $plat = $this->relire($plat);
        self::assertSame('Tarte', $plat->getLibelle(), 'Le plat n\'est pas modifié.');
        self::assertNull($plat->getPhoto());
        self::assertDirectoryDoesNotExist($this->dossierPhotos(), 'Aucun fichier écrit.');
    }

    public function testModifierUnPlat(): void
    {
        $goûter = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 3]);
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $plat = PlatFactory::new()->avecAllergenes('gluten')->avecLabels(LabelPlat::Maison)->create([
            'libelle' => 'Crêpe', 'categorie' => $goûter, 'calories' => 250, 'sel' => '0.30', 'forme' => FormeAssiette::Tarte, 'couleurs' => ['#E9B95A', '#F2D99A', '#B9762E'],
        ]);
        PlatFactory::createOne(['libelle' => 'Velouté', 'categorie' => $entree]);
        $page = $this->pageFiche($plat);

        self::assertSame('false', $page->filter('form[name="plat"]')->attr('data-illustration-nouvelle-value'));
        self::assertSelectorNotExists('input[name="plat[libelle]"][autofocus]', 'Fiche existante : pas de focus imposé.');
        self::assertSelectorTextContains('.g-head', 'Goûter · catégorie suspendue');
        self::assertSame([(string) $entree->getId(), (string) $goûter->getId()], array_values(array_filter($page->filter('select[name="plat[categorie]"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')))), 'RG-19 : catégories actives, plus celle, désactivée, du plat.');
        self::assertInputValueSame('plat[libelle]', 'Crêpe');
        self::assertSame((string) $goûter->getId(), $page->filter('select[name="plat[categorie]"] option[selected]')->attr('value'));
        self::assertInputValueSame('plat[calories]', '250');
        self::assertInputValueSame('plat[sel]', '0.30');
        self::assertInputValueSame('plat[couleurPrincipale]', '#E9B95A');
        self::assertSame('tarte', $page->filter('select[name="plat[forme]"] option[selected]')->attr('value'));
        self::assertCheckboxNotChecked('plat[aucunAllergene]');
        $formulaire = $page->filter('form[name="plat"]')->form();

        $this->navigateur->submit($formulaire);
        self::assertResponseRedirects($this->fiche($plat), message: 'Son propre intitulé et sa catégorie désactivée sont acceptés.');
        self::assertSame('Goûter', $this->relire($plat)->getCategorie()?->getLibelle());

        $this->navigateur->submit($formulaire, ['plat[libelle]' => 'velouté', 'plat[categorie]' => (string) $entree->getId()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="plat"]', 'Une fiche de cette catégorie porte déjà cet intitulé.');
        self::assertSelectorTextContains('h1', 'Crêpe', 'Une saisie refusée ne touche pas le plat.');
        self::assertSame('Crêpe', $this->relire($plat)->getLibelle());

        $this->navigateur->request('POST', $this->fiche($plat), ['plat' => ['libelle' => 'Pirate', 'categorie' => (string) $entree->getId(), 'aucunAllergene' => '1', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');
        self::assertSame('Crêpe', $this->relire($plat)->getLibelle());

        $formulaire = $this->pageFiche($plat)->filter('form[name="plat"]')->form();
        $this->cocher($formulaire, 'plat[allergenes]', AllergeneFactory::parCodes('gluten'), false);
        $this->cocher($formulaire, 'plat[allergenes]', AllergeneFactory::parCodes('oeufs', 'lait'));
        $this->cocher($formulaire, 'plat[labels]', ['maison'], false);
        $this->navigateur->submit($formulaire, [
            'plat[libelle]' => 'Crêpe au sucre',
            'plat[categorie]' => (string) $entree->getId(),
            'plat[calories]' => '',
            'plat[sel]' => '',
            'plat[forme]' => '',
            'plat[couleurPrincipale]' => '#C9B79C',
            'plat[couleurSecondaire]' => '#E8DCC8',
            'plat[couleurAccent]' => '#7C9A4E',
        ]);
        self::assertResponseRedirects($this->fiche($plat));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La fiche plat Crêpe au sucre est enregistrée.');
        $plat = $this->relire($plat);
        self::assertSame('Entrée', $plat->getCategorie()?->getLibelle());
        self::assertSame(['lait', 'oeufs'], $this->codes($plat));
        self::assertSame([], $plat->getLabels());
        self::assertNull($plat->getCalories());
        self::assertNull($plat->getSel());
        self::assertNull($plat->getForme());
        self::assertNull($plat->getCouleurs());
    }

    /** Critère : un plat désactivé reste affiché dans les repas existants (et dans leur décompte). */
    public function testSuspendreEtReactiverUnPlat(): void
    {
        $plat = PlatFactory::createOne(['libelle' => 'Blanquette']);
        RepasFactory::new()->avecPlats($plat)->create();
        $page = $this->pageFiche($plat);
        self::assertSelectorTextContains('dialog#statut-plat', 'Blanquette ne pourra plus être proposé dans un nouveau repas. Les repas qui le proposent déjà le gardent.');

        $this->navigateur->request('POST', $this->fiche($plat).'/suspendre', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        self::assertTrue($this->relire($plat)->isActif());

        $this->navigateur->submit($page->filter('dialog#statut-plat form')->form());
        self::assertResponseRedirects($this->fiche($plat));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La fiche plat Blanquette est suspendue.');
        self::assertSelectorTextContains('.statut-fiche .chip', 'Inactive');
        self::assertFalse($this->relire($plat)->isActif());

        $page = $this->navigateur->request('GET', self::PAGE.'?statut=inactifs');
        self::assertSame(['1'], $this->colonne($page->filter('table.liste-plats tbody tr'), 6), 'Toujours proposé dans son repas.');

        $page = $this->navigateur->request('GET', $this->fiche($plat));
        $this->navigateur->submit($page->filter('dialog#statut-plat form')->form());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La fiche plat Blanquette est réactivée.');
        self::assertTrue($this->relire($plat)->isActif());
    }

    public function testUnPlatInexistantRepond404(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        foreach ([['GET', ''], ['POST', ''], ['POST', '/suspendre'], ['POST', '/reactiver']] as [$methode, $suite]) {
            $this->navigateur->request($methode, self::PAGE.'/999999'.$suite);
            self::assertResponseStatusCodeSame(404, $methode.' '.$suite);
        }
    }

    /**
     * Coche (ou décoche) les cases d'un groupe dont la valeur est donnée.
     *
     * @param list<Allergene|string> $valeurs allergènes (par leur identifiant) ou valeurs
     */
    private function cocher(Form $formulaire, string $nom, array $valeurs, bool $coche = true): void
    {
        $attendues = array_map(static fn (Allergene|string $valeur): string => \is_string($valeur) ? $valeur : (string) $valeur->getId(), $valeurs);
        $cases = $formulaire[$nom];
        self::assertIsArray($cases);
        foreach ($cases as $case) {
            self::assertInstanceOf(ChoiceFormField::class, $case);
            if (\in_array($case->availableOptionValues()[0], $attendues, true)) {
                $coche ? $case->tick() : $case->untick();
            }
        }
    }

    private function case(Form $formulaire, string $nom): ChoiceFormField
    {
        $champ = $formulaire[$nom];
        self::assertInstanceOf(ChoiceFormField::class, $champ);

        return $champ;
    }

    private function photo(Form $formulaire): FileFormField
    {
        $champ = $formulaire['plat[photo]'];
        self::assertInstanceOf(FileFormField::class, $champ);

        return $champ;
    }

    private function jeton(Form $formulaire): string
    {
        $champ = $formulaire['plat[_token]'];
        self::assertInstanceOf(FormField::class, $champ);

        $valeur = $champ->getValue();
        self::assertIsString($valeur);

        return $valeur;
    }

    /**
     * @param positive-int $largeur
     * @param positive-int $hauteur
     */
    private function image(string $nom, string $format, int $largeur = 120, int $hauteur = 90): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 60));
        $chemin = $this->sources.'/'.$nom;
        match ($format) {
            'png' => imagepng($image, $chemin),
            'gif' => imagegif($image, $chemin),
            default => imagejpeg($image, $chemin),
        };

        return $chemin;
    }

    /** @return list<string> */
    private function colonne(Crawler $lignes, int $numero): array
    {
        return $lignes->filter('td:nth-child('.$numero.')')->each(static fn (Crawler $cellule): string => trim($cellule->text()));
    }

    /** @return list<string> */
    private function codes(Plat $plat): array
    {
        $codes = $plat->getAllergenes()->map(static fn ($allergene): string => $allergene->getCode())->getValues();
        sort($codes);

        return $codes;
    }

    private function page(string $requete = ''): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE.$requete);
    }

    private function pageCreation(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE.'/nouveau');
    }

    private function pageFiche(Plat $plat): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($plat));
    }

    private function fiche(Plat $plat): string
    {
        return self::PAGE.'/'.$plat->getId();
    }

    private function dossierPhotos(): string
    {
        return (string) self::getContainer()->getParameter('dossier_photos_plats');
    }

    private function platNomme(string $libelle): Plat
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $plat = $entityManager->getRepository(Plat::class)->findOneBy(['libelle' => $libelle]);
        self::assertNotNull($plat, 'Plat « '.$libelle.' » en base.');

        return $plat;
    }

    private function relire(Plat $plat): Plat
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Plat::class, $plat->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
