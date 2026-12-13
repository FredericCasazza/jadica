<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Contrôle d'accès (F2.1) : clients non validés envoyés sur « Mon compte », espace gestion, comptes désactivés
 * (RG-23), date de dernière connexion.
 */
final class ControleAccesTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
    }

    public function testUnUtilisateurPasEncoreClientEstEnvoyeSurMonCompte(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin']), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertResponseRedirects('/mon-compte');
        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.toast', 'Votre accès aux menus n\'est pas encore ouvert');
        self::assertSelectorTextContains('h1', 'Mon compte');
        self::assertInputValueSame('profil[prenom]', 'Camille');
        self::assertSelectorTextContains('.banner', 'Vous n\'êtes rattaché à aucun établissement');
        self::assertSelectorNotExists('.etab-card');
    }

    public function testMonCompteMontreLaDemandeEnAttente(): void
    {
        $utilisateur = UtilisateurFactory::createOne();
        DemandeClientFactory::createOne([
            'utilisateur' => $utilisateur,
            'etablissement' => EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']),
            'dateCreation' => new \DateTimeImmutable('2026-12-07 09:00'),
        ]);
        $this->navigateur->loginUser($utilisateur, 'principal');

        $this->navigateur->request('GET', '/mon-compte');

        self::assertSelectorTextContains('.banner', 'Demande en cours de traitement.');
        self::assertSelectorTextContains('.banner', 'Votre demande pour rejoindre Caserne de Nice, envoyée le 7 décembre 2026');
    }

    public function testMonCompteMontreLaDerniereDemandeRefuseeEtSonMotif(): void
    {
        $utilisateur = UtilisateurFactory::createOne();
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $ancienne = DemandeClientFactory::createOne(['utilisateur' => $utilisateur, 'dateCreation' => new \DateTimeImmutable('2026-11-02 09:00')]);
        $ancienne->refuser($administrateur, 'Premier refus', new \DateTimeImmutable('2026-11-03 09:00'));
        $derniere = DemandeClientFactory::createOne([
            'utilisateur' => $utilisateur,
            'etablissement' => EtablissementFactory::createOne(['libelle' => 'Caserne d\'Antibes']),
            'dateCreation' => new \DateTimeImmutable('2026-12-02 09:00'),
        ]);
        $derniere->refuser($administrateur, 'Vous n\'êtes pas affecté à cette caserne.', new \DateTimeImmutable('2026-12-03 09:00'));
        save($ancienne);
        save($derniere);
        $this->navigateur->loginUser($utilisateur, 'principal');

        $this->navigateur->request('GET', '/mon-compte');

        self::assertSelectorTextContains('.banner', 'Votre demande pour rejoindre Caserne d\'Antibes a été refusée le 3 décembre 2026.');
        self::assertSelectorTextContains('.banner', 'Motif : Vous n\'êtes pas affecté à cette caserne.');
        self::assertSelectorTextNotContains('.banner', 'Premier refus');
    }

    public function testUnClientDUnEtablissementDesactiveEstEnvoyeSurMonCompte(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'Caserne de Grasse', 'actif' => false]);
        $this->navigateur->loginUser(UtilisateurFactory::new()->client($etablissement)->create(), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertResponseRedirects('/mon-compte');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.etab-card', 'Caserne de Grasse');
        self::assertSelectorTextContains('.banner', 'Caserne de Grasse ne propose plus de menus pour le moment.');
    }

    public function testUnCompteRattacheSansRoleClientNEstPasDitSansEtablissement(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'Caserne de Cannes']);
        $this->navigateur->loginUser(UtilisateurFactory::createOne(['etablissement' => $etablissement]), 'principal');

        $this->navigateur->request('GET', '/');

        self::assertResponseRedirects('/mon-compte');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.etab-card', 'Caserne de Cannes');
        self::assertSelectorTextContains('.banner', 'Votre compte n\'est pas encore ouvert aux réservations.');
        self::assertSelectorTextNotContains('.banner', 'Vous n\'êtes rattaché à aucun établissement');
    }

    public function testUnClientValideAccedeALAccueilEtVoitSonEtablissement(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris'))); // « Bonjour » avant 18 h (F4.1)
        $etablissement = EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);
        $this->navigateur->loginUser(UtilisateurFactory::new()->client($etablissement)->create(['prenom' => 'Camille']), 'principal');

        $this->navigateur->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Camille');

        $this->navigateur->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.c-nav a[aria-current="page"]', 'Mon compte');
        self::assertSelectorTextContains('.etab-card', 'Caserne de Nice');
        self::assertSelectorNotExists('.banner');
    }

    public function testUnChefSansEtablissementGardeLEspaceGestion(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');

        $this->navigateur->request('GET', '/');
        self::assertResponseRedirects('/mon-compte');

        $this->navigateur->request('GET', '/gestion');
        self::assertResponseIsSuccessful();
    }

    public function testLEspaceGestionEstInterditAuxUtilisateursEtAuxClients(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseStatusCodeSame(403, 'Un refus autre que l\'accès aux menus reste une page 403.');

        $this->navigateur->loginUser(UtilisateurFactory::new()->client()->create(), 'principal');
        $this->navigateur->request('GET', '/gestion');
        self::assertResponseStatusCodeSame(403);
    }

    public function testMonCompteExigeDEtreConnecte(): void
    {
        $this->navigateur->request('GET', '/mon-compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnCompteDesactiveNePeutPasSeConnecter(): void
    {
        // RG-23
        $utilisateur = UtilisateurFactory::new()->client()->inactif()->create(['email' => 'desactive@exemple.fr']);

        $this->seConnecter('desactive@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.form-err', 'Ce compte est désactivé. Contactez votre administrateur.');
        $this->navigateur->request('GET', '/mon-compte');
        self::assertResponseRedirects('/connexion');
        refresh($utilisateur);
        self::assertNull($utilisateur->getDerniereConnexion());
    }

    public function testUnMauvaisMotDePasseNeRevelePasQueLeCompteEstDesactive(): void
    {
        UtilisateurFactory::new()->inactif()->create(['email' => 'desactive@exemple.fr']);

        $this->seConnecter('desactive@exemple.fr', 'mauvais-mot-de-passe');

        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.form-err', 'Identifiants invalides');
        self::assertSelectorTextNotContains('.form-err', 'désactivé');
    }

    public function testUnCompteDesactivePendantSaSessionEstDeconnecte(): void
    {
        // RG-23 : la session ouverte ne survit pas à la désactivation.
        $utilisateur = UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr']);
        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);
        $this->navigateur->request('GET', '/mon-compte');
        self::assertResponseIsSuccessful();

        refresh($utilisateur);
        $utilisateur->setActif(false);
        save($utilisateur);
        $this->navigateur->request('GET', '/mon-compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testUneSessionSurvitAuxChangementsSansRapportAvecLaSecurite(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris'))); // « Bonjour » avant 18 h (F4.1)
        $utilisateur = UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr', 'prenom' => 'Camille']);
        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        refresh($utilisateur);
        $utilisateur->setPrenom('Camilla');
        save($utilisateur);
        $this->navigateur->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Camilla');
    }

    public function testUnRoleRetireFermeLaSession(): void
    {
        $utilisateur = UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr', 'roles' => [Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF]]);
        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        refresh($utilisateur);
        $utilisateur->setRoles([Utilisateur::ROLE_CLIENT]);
        save($utilisateur);
        $this->navigateur->request('GET', '/');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnRoleGagneLaisseLaSessionOuverteEtPrendEffetAussitot(): void
    {
        // Décision de F2.6 (option B) : la session est mise à jour au lieu d'être fermée (StockageJetonRolesAJour).
        $utilisateur = UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr']);
        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        refresh($utilisateur);
        $utilisateur->ajouterRole(Utilisateur::ROLE_CHEF);
        save($utilisateur);
        $this->navigateur->request('GET', '/gestion');

        self::assertResponseIsSuccessful('Le rôle chef gagné donne accès à la gestion sans reconnexion.');
    }

    public function testLaDateDeDerniereConnexionEstEnregistree(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 08:15:00'));
        $utilisateur = UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr']);

        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        self::assertResponseRedirects('/');
        refresh($utilisateur);
        self::assertSame('2026-12-09 08:15:00', $utilisateur->getDerniereConnexion()?->format('Y-m-d H:i:s'));
    }

    public function testSeConnecterAnnuleLaSuppressionAnnonceeDUnCompteInactif(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 08:15:00'));
        $utilisateur = UtilisateurFactory::new()->client()->create(['email' => 'client@exemple.fr']);
        $utilisateur->avertirDeLInactivite(new \DateTimeImmutable('2026-11-20 03:00'));
        save($utilisateur);

        $this->seConnecter('client@exemple.fr', UtilisateurFactory::MOT_DE_PASSE);

        refresh($utilisateur);
        self::assertNull($utilisateur->getDateAvertissementInactivite(), 'F6.4 : la reconnexion annule la suppression.');
    }

    private function seConnecter(string $email, string $motDePasse): void
    {
        $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submitForm('Se connecter', ['email' => $email, 'mot_de_passe' => $motDePasse]);
    }
}
