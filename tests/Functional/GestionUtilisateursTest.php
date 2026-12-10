<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\DemandeClient;
use App\Entity\Utilisateur;
use App\Enum\StatutDemande;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Gestion des utilisateurs (F2.8) : liste paginée et filtrable, fiche, suppression ; réservée aux administrateurs.
 * Critère : un administrateur ne peut pas se retirer son rôle administrateur ni se désactiver.
 */
final class GestionUtilisateursTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/gestion/utilisateurs';

    private KernelBrowser $navigateur;
    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->administrateur = UtilisateurFactory::new()->admin()->create(['prenom' => 'Dominique', 'nom' => 'Leroy', 'email' => 'admin@exemple.fr']);
    }

    public function testSeulsLesAdministrateursGerentLesUtilisateurs(): void
    {
        $compte = UtilisateurFactory::new()->client()->create(['nom' => 'Martin']);
        $chemins = [
            ['GET', self::PAGE],
            ['GET', $this->fiche($compte)],
            ['POST', $this->fiche($compte)],
            ['POST', $this->fiche($compte).'/supprimer'],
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
                $this->navigateur->request($methode, $chemin, ['utilisateur' => ['nom' => 'Pirate']]);
                self::assertResponseStatusCodeSame(403, $role.' : '.$methode.' '.$chemin);
            }
        }

        self::assertSame('Martin', $this->relire($compte)->getNom());
    }

    public function testLaListeMontreLesComptesLesRolesEtLaMatrice(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        UtilisateurFactory::new()->client($bellerive)->create(['prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'camille@exemple.fr', 'derniereConnexion' => new \DateTimeImmutable('2026-12-08 09:00')]);
        UtilisateurFactory::new()->chef()->inactif()->create(['prenom' => 'Lou', 'nom' => 'Bernard']);
        UtilisateurFactory::createOne(['prenom' => 'Alex', 'nom' => 'Petit']);

        $page = $this->page();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Utilisateurs');
        self::assertSelectorTextContains('.g-head .muted', '4 comptes · clients : 1, chefs : 1, administrateurs : 1, sans accès : 1');
        self::assertSelectorExists('.g-side a[aria-current="page"][href="'.self::PAGE.'"]');
        self::assertSelectorExists('.g-head a[href="/gestion/utilisateurs/inviter"]');
        $lignes = $page->filter('table.stack tbody tr');
        self::assertCount(4, $lignes);
        self::assertSame(['Lou Bernard', 'Dominique Leroy', 'Camille Martin', 'Alex Petit'], $lignes->filter('td:first-child b')->each(static fn (Crawler $nom): string => $nom->text()), 'Par nom.');
        $camille = $lignes->eq(2)->text();
        foreach (['camille@exemple.fr', 'CSP Bellerive', 'Client', '8 déc. 2026', 'Actif'] as $attendu) {
            self::assertStringContainsString($attendu, $camille);
        }
        self::assertStringContainsString('Désactivé', $lignes->eq(0)->text());
        self::assertStringContainsString('Chef', $lignes->eq(0)->text());
        self::assertStringContainsString('Sans accès', $lignes->eq(3)->text());
        self::assertStringContainsString('Jamais connecté', $lignes->eq(3)->text());
        self::assertSelectorExists('a[href="'.$this->fiche($this->administrateur).'"]');
        self::assertSelectorTextContains('.perms', 'Rôles et permissions');
        self::assertSelectorTextContains('.perms', 'Gérer utilisateurs et demandes');
    }

    public function testLesFiltresSontDansLURLEtGardesParLaPagination(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        UtilisateurFactory::new()->client($bellerive)->many(22)->create(['nom' => 'Martin']);
        UtilisateurFactory::new()->client($bellerive)->inactif()->create(['nom' => 'Martin']);
        UtilisateurFactory::new()->client()->create(['nom' => 'Martin']);
        UtilisateurFactory::new()->chef()->create(['nom' => 'Martin']);

        $page = $this->page();
        $formulaire = $page->filter('form.filters')->form();
        self::assertSame('GET', $formulaire->getMethod());
        $this->navigateur->submit($formulaire, [
            'q' => 'martin',
            'role' => Utilisateur::ROLE_CLIENT,
            'etablissement' => (string) $bellerive->getId(),
            'statut' => 'actifs',
        ]);

        self::assertResponseIsSuccessful();
        $requete = $this->navigateur->getRequest();
        self::assertSame('martin', $requete->query->get('q'));
        self::assertCount(20, $this->navigateur->getCrawler()->filter('table.stack tbody tr'));
        self::assertSelectorTextContains('.pager', '22 éléments');
        self::assertInputValueSame('q', 'martin');
        $suivante = $this->navigateur->getCrawler()->filter('.pager a[rel="next"]')->attr('href');
        self::assertNotNull($suivante);
        foreach (['q=martin', 'role=ROLE_CLIENT', 'etablissement='.$bellerive->getId(), 'statut=actifs', 'page=2'] as $parametre) {
            self::assertStringContainsString($parametre, $suivante);
        }

        $this->navigateur->request('GET', $suivante);
        self::assertCount(2, $this->navigateur->getCrawler()->filter('table.stack tbody tr'));
        self::assertSelectorExists('.filters a[href="'.self::PAGE.'"]', 'Lien pour effacer les filtres.');
    }

    /** Décision de F3.1 : le filtre propose aussi les établissements désactivés, signalés, pour retrouver leurs comptes. */
    public function testLeFiltreProposeLesEtablissementsDesactives(): void
    {
        $ferme = EtablissementFactory::new()->inactif()->create(['libelle' => 'CSP Ancien']);
        EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        UtilisateurFactory::new()->client($ferme)->create(['prenom' => 'Camille', 'nom' => 'Martin']);

        $page = $this->page();
        self::assertSame(
            ['Tous les établissements', 'Sans établissement', 'CSP Bellerive', 'CSP Ancien (désactivé)'],
            $page->filter('select[name="etablissement"] option')->each(static fn (Crawler $option): string => $option->text()),
        );

        $page = $this->navigateur->request('GET', self::PAGE.'?etablissement='.$ferme->getId());
        self::assertSame(['Camille Martin'], $page->filter('table.stack tbody td:first-child a')->each(static fn (Crawler $cellule): string => $cellule->text()));
    }

    public function testDesFiltresInconnusSontIgnoresEtUneListeVideLeDit(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        $this->navigateur->request('GET', self::PAGE.'?role=ROLE_PIRATE&etablissement=999999&statut=peut-etre&page=99');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->navigateur->getCrawler()->filter('table.stack tbody tr'), 'Aucun filtre appliqué.');

        $this->navigateur->request('GET', self::PAGE.'?q=personne');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.users-grid', 'Aucun utilisateur trouvé');
    }

    public function testLaFicheEstModifiee(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $compte = UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin']);

        $this->navigateur->submit($this->formulaireFiche($compte, [
            'utilisateur[prenom]' => 'Camille',
            'utilisateur[nom]' => 'Durand',
            'utilisateur[email]' => 'Camille.Durand@Exemple.fr',
            'utilisateur[role]' => Utilisateur::ROLE_CLIENT,
            'utilisateur[etablissement]' => (string) $bellerive->getId(),
        ]));

        self::assertResponseRedirects($this->fiche($compte));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'La fiche de Camille Durand est enregistrée.');
        $enBase = $this->relire($compte);
        self::assertSame('camille.durand@exemple.fr', $enBase->getEmail());
        self::assertSame([Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $enBase->getRoles());
        self::assertSame('CSP Bellerive', $enBase->getEtablissement()?->getLibelle());
        self::assertTrue($enBase->isActif());
    }

    public function testUneSaisieInvalideEstRefusee(): void
    {
        UtilisateurFactory::createOne(['email' => 'deja.pris@exemple.fr']);
        $inactif = EtablissementFactory::createOne(['actif' => false]);
        $compte = UtilisateurFactory::createOne(['nom' => 'Martin']);

        $this->navigateur->submit($this->formulaireFiche($compte, [
            'utilisateur[prenom]' => ' ',
            'utilisateur[email]' => 'Deja.Pris@exemple.fr',
            'utilisateur[role]' => Utilisateur::ROLE_CLIENT,
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#utilisateur_prenom_erreurs', 'Saisissez le prénom.');
        self::assertSelectorTextContains('#utilisateur_email_erreurs', 'Un compte existe déjà avec cette adresse e-mail.');
        self::assertSelectorTextContains('#utilisateur_etablissement_erreurs', 'Choisissez l\'établissement du client.');
        self::assertSelectorNotExists('#utilisateur_etablissement option[value="'.$inactif->getId().'"]', 'RG-19');

        $formulaire = $this->formulaireFiche($compte, ['utilisateur[nom]' => 'Durand']);
        $this->navigateur->request('POST', $this->fiche($compte), ['utilisateur' => [
            ...$this->valeurs($formulaire),
            'etablissement' => (string) $inactif->getId(),
            'role' => 'ROLE_PIRATE',
        ]]);
        self::assertResponseStatusCodeSame(422, 'Établissement désactivé ou rôle inconnu envoyés directement.');
        self::assertSelectorTextContains('#utilisateur_etablissement_erreurs', 'Cet établissement n\'est pas proposé.');
        self::assertSelectorTextContains('#utilisateur_role_erreurs', 'Ce rôle n\'existe pas.');

        $this->navigateur->request('POST', $this->fiche($compte), ['utilisateur' => [...$this->valeurs($formulaire), '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422, 'Jeton CSRF faux.');

        self::assertSame('Martin', $this->relire($compte)->getNom());
    }

    /** Un compte rattaché à un établissement désactivé le garde quand sa fiche est enregistrée sans le changer. */
    public function testLEtablissementDesactiveDuCompteEstGarde(): void
    {
        $ferme = EtablissementFactory::createOne(['libelle' => 'CSP Fermé', 'actif' => false]);
        $compte = UtilisateurFactory::new()->client($ferme)->create();

        $formulaire = $this->formulaireFiche($compte, ['utilisateur[nom]' => 'Durand']);
        self::assertSelectorTextSame('#utilisateur_etablissement option[selected]', 'CSP Fermé (désactivé)', 'Signalé comme désactivé.');
        $this->navigateur->submit($formulaire);

        self::assertResponseRedirects($this->fiche($compte));
        self::assertSame('CSP Fermé', $this->relire($compte)->getEtablissement()?->getLibelle());
    }

    /** Critère : un administrateur ne peut pas se retirer son propre rôle administrateur ni se désactiver. */
    public function testUnAdministrateurNeSeRetirePasSonRoleEtNeSeDesactivePas(): void
    {
        $page = $this->pageFiche($this->administrateur);
        self::assertSelectorExists('#utilisateur_role[disabled]');
        self::assertSelectorExists('#utilisateur_actif[disabled][aria-describedby="utilisateur_actif_help"]');
        self::assertSelectorTextContains('#utilisateur_actif_help', 'Vous ne pouvez pas changer votre propre rôle');
        self::assertSelectorTextContains('.fiche-utilisateur', 'Vous ne pouvez pas changer votre propre rôle ni désactiver votre compte.');
        self::assertSelectorNotExists('dialog#supprimer-utilisateur', 'Suppression par « Mon compte ».');
        self::assertSelectorExists('.fiche-utilisateur a[href="/mon-compte"]');

        // Envoi forgé : les champs figés ne sont pas pris en compte, le reste l'est.
        $jeton = (string) $page->filter('input[name="utilisateur[_token]"]')->attr('value');
        $this->navigateur->request('POST', $this->fiche($this->administrateur), ['utilisateur' => [
            'prenom' => 'Dominique',
            'nom' => 'Leroy-Martin',
            'email' => 'admin@exemple.fr',
            'role' => Utilisateur::ROLE_CHEF,
            '_token' => $jeton,
        ]]);
        self::assertResponseRedirects($this->fiche($this->administrateur));
        $enBase = $this->relire($this->administrateur);
        self::assertSame('Leroy-Martin', $enBase->getNom());
        self::assertContains(Utilisateur::ROLE_ADMIN, $enBase->getRoles());
        self::assertTrue($enBase->isActif(), 'Case « actif » absente de l\'envoi, mais figée.');

        $this->navigateur->request('GET', '/gestion/utilisateurs');
        self::assertResponseIsSuccessful('Toujours administrateur et connecté.');

        $this->navigateur->request('POST', $this->fiche($this->administrateur).'/supprimer', ['_token' => $this->jetonSuppression($this->pageFiche(UtilisateurFactory::createOne()))]);
        self::assertResponseStatusCodeSame(403, 'Pas de suppression de son propre compte ici.');
        $this->relire($this->administrateur);
    }

    /** Changer sa propre adresse depuis sa fiche garde sa session ouverte. */
    public function testChangerSaPropreAdresseGardeLaSession(): void
    {
        $this->seConnecter('admin@exemple.fr');

        $this->navigateur->submit($this->navigateur->request('GET', $this->fiche($this->administrateur))->filter('form[name="utilisateur"]')->form(['utilisateur[email]' => 'nouvelle@exemple.fr']));

        self::assertResponseRedirects($this->fiche($this->administrateur));
        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful('Toujours connecté.');
        self::assertSame('nouvelle@exemple.fr', $this->relire($this->administrateur)->getEmail());
    }

    /** Un rôle retiré ou un compte désactivé ferment la session de la personne (F2.6). */
    public function testRetirerUnRoleFermeLaSessionDeLaPersonne(): void
    {
        $chef = UtilisateurFactory::new()->chef()->create(['email' => 'chef@exemple.fr']);
        $this->seConnecter('chef@exemple.fr');
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseIsSuccessful();
        $sessionDuChef = $this->navigateur->getCookieJar()->get('MOCKSESSID');
        self::assertNotNull($sessionDuChef);
        $this->navigateur->getCookieJar()->clear();

        $this->navigateur->submit($this->formulaireFiche($chef, ['utilisateur[role]' => 'ROLE_UTILISATEUR']));
        self::assertResponseRedirects($this->fiche($chef));

        $this->navigateur->getCookieJar()->clear();
        $this->navigateur->getCookieJar()->set($sessionDuChef);
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseRedirects('http://localhost/connexion');
    }

    /** Décision de l'analyse : donner l'accès aux menus accepte d'office la demande en attente, sans e-mail. */
    public function testDonnerLAccesAuxMenusAccepteLaDemandeEnAttente(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $compte = UtilisateurFactory::createOne();
        $demande = DemandeClientFactory::createOne(['utilisateur' => $compte, 'etablissement' => $bellerive]);

        $this->pageFiche($compte);
        self::assertSelectorTextContains('.fiche-cote', 'En attente');
        self::assertSelectorExists('.fiche-cote a[href="/gestion/demandes"]');

        $this->navigateur->submit($this->navigateur->getCrawler()->filter('form[name="utilisateur"]')->form([
            'utilisateur[role]' => Utilisateur::ROLE_CLIENT,
            'utilisateur[etablissement]' => (string) $bellerive->getId(),
        ]));

        self::assertResponseRedirects($this->fiche($compte));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toasts', 'Sa demande pour rejoindre CSP Bellerive est acceptée d\'office.');
        self::assertSelectorTextContains('.fiche-cote', 'Acceptée');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame(StatutDemande::Acceptee, self::getContainer()->get(EntityManagerInterface::class)->find(DemandeClient::class, $demande->getId())?->getStatut());
        self::assertEmailCount(0);
    }

    public function testSupprimerUnCompteApresConfirmation(): void
    {
        $compte = UtilisateurFactory::new()->client()->create(['prenom' => 'Camille', 'nom' => 'Martin']);
        CommandeFactory::new()->validee()->many(2)->create(['utilisateur' => $compte]);
        CommandeFactory::createOne();
        $id = $compte->getId();
        $page = $this->pageFiche($compte);
        self::assertSelectorTextContains('dialog#supprimer-utilisateur', 'Le compte de Camille Martin et toutes ses commandes');

        $this->navigateur->request('POST', $this->fiche($compte).'/supprimer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403, 'Jeton CSRF faux.');
        self::assertSame(3, CommandeFactory::count());

        $this->navigateur->submit($page->filter('dialog#supprimer-utilisateur form')->form());

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Le compte de Camille Martin et ses commandes ont été supprimés.');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertNull(self::getContainer()->get(EntityManagerInterface::class)->find(Utilisateur::class, $id));
        self::assertSame(1, CommandeFactory::count(), 'Les commandes des autres restent.');
    }

    public function testUnCompteInexistantRepond404(): void
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        $this->navigateur->request('GET', self::PAGE.'/999999');
        self::assertResponseStatusCodeSame(404);
        $this->navigateur->request('POST', self::PAGE.'/999999/supprimer');
        self::assertResponseStatusCodeSame(404);
    }

    private function page(): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', self::PAGE);
    }

    private function pageFiche(Utilisateur $compte): Crawler
    {
        $this->navigateur->loginUser($this->administrateur, 'principal');

        return $this->navigateur->request('GET', $this->fiche($compte));
    }

    /** @param array<string, string> $valeurs */
    private function formulaireFiche(Utilisateur $compte, array $valeurs): Form
    {
        return $this->pageFiche($compte)->filter('form[name="utilisateur"]')->form($valeurs);
    }

    /** @return array<string, mixed> valeurs du formulaire de fiche, sans le préfixe « utilisateur » */
    private function valeurs(Form $formulaire): array
    {
        $valeurs = $formulaire->getPhpValues()['utilisateur'] ?? [];
        self::assertIsArray($valeurs);

        return $valeurs;
    }

    private function jetonSuppression(Crawler $page): string
    {
        return (string) $page->filter('dialog#supprimer-utilisateur input[name="_token"]')->attr('value');
    }

    private function seConnecter(string $email): void
    {
        $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submitForm('Se connecter', ['email' => $email, 'mot_de_passe' => UtilisateurFactory::MOT_DE_PASSE]);
    }

    private function fiche(Utilisateur $compte): string
    {
        return self::PAGE.'/'.$compte->getId();
    }

    private function relire(Utilisateur $utilisateur): Utilisateur
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Utilisateur::class, $utilisateur->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
