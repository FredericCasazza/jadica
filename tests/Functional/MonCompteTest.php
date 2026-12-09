<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Repository\DemandeClientRepository;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * « Mon compte » (F2.7) : profil (identité, préférences alimentaires, notifications), nouvelle demande client, mot de
 * passe, suppression du compte. Mot de passe actuel exigé pour changer d'adresse, de mot de passe ou supprimer le
 * compte, avec 5 erreurs par minute au plus ; la session reste ouverte après un changement d'adresse ou de mot de passe.
 */
final class MonCompteTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PAGE = '/mon-compte';
    private const string EMAIL = 'camille@exemple.fr';

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        // Les identifiants repartent de 1 à chaque test : les compteurs d'essais des tests précédents sont effacés.
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testLaPageEtSesFormulairesExigentDEtreConnecte(): void
    {
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion');

        foreach (['profil', 'mot-de-passe', 'demande', 'suppression'] as $action) {
            $this->navigateur->request('POST', self::PAGE.'/'.$action);
            self::assertResponseRedirects('http://localhost/connexion', message: $action);
        }
    }

    public function testLaPageMontreLeProfilEtLesNotificationsSelonLeRole(): void
    {
        $client = $this->client(['prenom' => 'Camille', 'regime' => Regime::Vegetarien]);
        $client->setAllergenesASignaler(AllergeneFactory::parCodes('lait'));
        $this->sauver();
        $this->navigateur->loginUser($client, 'principal');

        $page = $this->navigateur->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertInputValueSame('profil[prenom]', 'Camille');
        self::assertInputValueSame('profil[email]', self::EMAIL);
        self::assertSame('vegetarien', $page->filter('select[name="profil[regime]"] option[selected]')->attr('value'));
        self::assertCount(14, $page->filter('input[name="profil[allergenes][]"]'), 'Les 14 allergènes.');
        self::assertCount(1, $page->filter('input[name="profil[allergenes][]"]:checked'));
        self::assertSelectorNotExists('#compte-notifications', 'Un client ne reçoit pas de notification.');
        self::assertSelectorExists('form[action="/mon-compte/mot-de-passe"]');
        self::assertSelectorExists('dialog#supprimer-compte');
        self::assertSelectorNotExists('#nouvelle-demande', 'Client validé : pas de nouvelle demande.');

        $this->navigateur->loginUser(UtilisateurFactory::new()->chef()->create(), 'principal');
        $page = $this->navigateur->request('GET', self::PAGE);
        self::assertSame(['Commande validée', 'Commande annulée'], $page->filter('section[aria-labelledby="compte-notifications"] .switch')->each(static fn (Crawler $libelle) => trim($libelle->text())));

        $this->navigateur->loginUser(UtilisateurFactory::new()->admin()->create(), 'principal');
        $page = $this->navigateur->request('GET', self::PAGE);
        self::assertCount(4, $page->filter('input[name="profil[notifications][]"]:checked'), 'Tous les types, activés par défaut.');
    }

    public function testLeProfilEstEnregistre(): void
    {
        $chef = UtilisateurFactory::new()->chef()->create(['email' => self::EMAIL]);
        $this->navigateur->loginUser($chef, 'principal');
        $page = $this->navigateur->request('GET', self::PAGE);
        $formulaire = $page->filter('form#profil')->form();
        $formulaire['profil[prenom]'] = 'Dominique';
        $formulaire['profil[nom]'] = 'Durand';
        $formulaire['profil[regime]'] = 'sans_gluten';
        $this->cocher($formulaire, 'profil[allergenes]', array_map(static fn ($allergene) => (string) $allergene->getId(), AllergeneFactory::parCodes('gluten', 'sesame')));
        $this->cocher($formulaire, 'profil[notifications]', ['commande_annulee']);

        $this->navigateur->submit($formulaire);

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Vos informations sont enregistrées.');
        self::assertInputValueSame('profil[prenom]', 'Dominique');
        $enBase = $this->relire($chef);
        self::assertSame('Durand', $enBase->getNom());
        self::assertSame(Regime::SansGluten, $enBase->getRegime());
        self::assertEqualsCanonicalizing(['gluten', 'sesame'], $enBase->getAllergenesASignaler()->map(static fn ($allergene) => $allergene->getCode())->toArray());
        self::assertSame(
            ['nouvelle_inscription', 'nouvelle_demande', 'commande_annulee'],
            array_map(static fn ($type) => $type->value, $enBase->getNotificationsActivees()),
            'Commande validée décochée ; les types qu\'un chef ne reçoit pas gardent leur réglage.',
        );
    }

    public function testUneSaisieInvalideNEnregistreRienEtNeTouchePasALaSession(): void
    {
        $client = $this->client(['prenom' => 'Camille']);
        $this->seConnecter();

        $this->navigateur->submit($this->formulaireProfil(['profil[prenom]' => '  ', 'profil[nom]' => str_repeat('x', 61)]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#profil_prenom_erreurs', 'Saisissez votre prénom.');
        self::assertSelectorExists('#profil_nom_erreurs');
        self::assertSame('Camille', $this->relire($client)->getPrenom());
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseIsSuccessful('La session est intacte.');
        self::assertInputValueSame('profil[prenom]', 'Camille');
    }

    /** Critère : changer d'e-mail vérifie l'unicité. Garder sa propre adresse, même écrite autrement, est permis. */
    public function testChangerDEmailVerifieLUnicite(): void
    {
        $client = $this->client();
        UtilisateurFactory::createOne(['email' => 'deja.pris@exemple.fr']);
        $this->seConnecter();

        $this->navigateur->submit($this->formulaireProfil([
            'profil[email]' => 'Deja.Pris@Exemple.fr',
            'profil[motDePasseActuel]' => UtilisateurFactory::MOT_DE_PASSE,
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#profil_email_erreurs', 'Un compte existe déjà avec cette adresse e-mail.');
        self::assertSame(self::EMAIL, $this->relire($client)->getEmail());

        $this->navigateur->submit($this->formulaireProfil(['profil[email]' => ' Camille@Exemple.FR ', 'profil[nom]' => 'Martin']));
        self::assertResponseRedirects(self::PAGE, message: 'Sa propre adresse, sans mot de passe.');
        self::assertSame('Martin', $this->relire($client)->getNom());
    }

    /** Décision de l'analyse : changer d'adresse demande le mot de passe actuel ; la session reste ouverte. */
    public function testChangerDEmailDemandeLeMotDePasseEtGardeLaSession(): void
    {
        $client = $this->client();
        $this->seConnecter();

        $this->navigateur->submit($this->formulaireProfil(['profil[email]' => 'nouvelle@exemple.fr']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#profil_motDePasseActuel_erreurs', 'Saisissez votre mot de passe actuel.');
        self::assertSelectorCount(1, '#profil_motDePasseActuel_erreurs li', 'Un champ vide n\'est pas aussi déclaré faux.');

        $this->navigateur->submit($this->formulaireProfil(['profil[email]' => 'nouvelle@exemple.fr', 'profil[motDePasseActuel]' => 'pas-le-bon']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#profil_motDePasseActuel_erreurs', 'Ce mot de passe n\'est pas le bon.');
        self::assertSame(self::EMAIL, $this->relire($client)->getEmail());

        $this->navigateur->submit($this->formulaireProfil(['profil[email]' => 'nouvelle@exemple.fr', 'profil[motDePasseActuel]' => UtilisateurFactory::MOT_DE_PASSE]));
        self::assertResponseRedirects(self::PAGE);
        self::assertSame('nouvelle@exemple.fr', $this->relire($client)->getEmail());

        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful('Toujours connecté.');
        self::assertInputValueSame('profil[email]', 'nouvelle@exemple.fr');
        $this->navigateur->request('GET', '/');
        self::assertResponseIsSuccessful('Toujours client.');

        $this->seDeconnecter();
        $this->seConnecter('nouvelle@exemple.fr');
        self::assertResponseRedirects('/', message: 'Connexion avec la nouvelle adresse.');
    }

    /** Le mot de passe change ; la session courante reste ouverte, les autres sont fermées. */
    public function testChangerDeMotDePasse(): void
    {
        $client = $this->client();
        $this->seConnecter();
        $autreSession = $this->navigateur->getCookieJar()->get('MOCKSESSID');
        self::assertNotNull($autreSession);
        $this->navigateur->getCookieJar()->clear();
        $this->seConnecter();

        $this->changerMotDePasse('', 'nouveau-mot-de-passe', 'nouveau-mot-de-passe');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#modification_mot_de_passe_motDePasseActuel_erreurs', 'Saisissez votre mot de passe actuel.');
        self::assertSelectorCount(1, '#modification_mot_de_passe_motDePasseActuel_erreurs li', 'Un champ vide n\'est pas aussi déclaré faux.');

        $this->changerMotDePasse('pas-le-bon', 'nouveau-mot-de-passe', 'nouveau-mot-de-passe');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#modification_mot_de_passe_motDePasseActuel_erreurs', 'Ce mot de passe n\'est pas le bon.');

        $this->changerMotDePasse(UtilisateurFactory::MOT_DE_PASSE, 'nouveau-mot-de-passe', 'autre-chose');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-err', 'Les deux mots de passe ne sont pas identiques.');

        $this->changerMotDePasse(UtilisateurFactory::MOT_DE_PASSE, 'court', 'court');
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->motDePasseValide($client, UtilisateurFactory::MOT_DE_PASSE), 'Rien n\'a changé.');

        $this->changerMotDePasse(UtilisateurFactory::MOT_DE_PASSE, 'nouveau-mot-de-passe', 'nouveau-mot-de-passe');
        self::assertResponseRedirects(self::PAGE);
        self::assertTrue($this->motDePasseValide($client, 'nouveau-mot-de-passe'));
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Votre mot de passe est modifié.');
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseIsSuccessful('Cette session reste ouverte.');

        $this->navigateur->getCookieJar()->clear();
        $this->navigateur->getCookieJar()->set($autreSession);
        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion', message: 'L\'autre session est fermée.');
    }

    /** Décision de l'analyse : 5 erreurs par minute sur le mot de passe actuel ; ensuite, même le bon est refusé. */
    public function testLesErreursDeMotDePasseSontLimitees(): void
    {
        $client = $this->client();
        $this->navigateur->loginUser($client, 'principal');

        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->changerMotDePasse('pas-le-bon-'.$essai, 'nouveau-mot-de-passe', 'nouveau-mot-de-passe');
            self::assertSelectorTextContains('#modification_mot_de_passe_motDePasseActuel_erreurs', 'Ce mot de passe n\'est pas le bon.', 'Essai '.$essai);
        }

        $this->changerMotDePasse(UtilisateurFactory::MOT_DE_PASSE, 'nouveau-mot-de-passe', 'nouveau-mot-de-passe');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#modification_mot_de_passe_motDePasseActuel_erreurs', 'Trop d\'essais de mot de passe.');
        self::assertTrue($this->motDePasseValide($client, UtilisateurFactory::MOT_DE_PASSE), 'Rien n\'a changé.');

        // La suppression du compte partage la même limite.
        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->submit($page->selectButton('Supprimer définitivement')->form(['suppression_compte[motDePasseActuel]' => UtilisateurFactory::MOT_DE_PASSE]));
        self::assertResponseStatusCodeSame(422);
        $this->relire($client); // Le compte existe toujours.
    }

    /** Une demande refusée peut être suivie d'une nouvelle (RG-14 : une seule en attente). */
    public function testUneNouvelleDemandePeutSuivreUnRefus(): void
    {
        $utilisateur = UtilisateurFactory::createOne(['email' => self::EMAIL]);
        $refusee = DemandeClientFactory::createOne(['utilisateur' => $utilisateur]);
        $refusee->refuser(UtilisateurFactory::new()->admin()->create(), 'Mauvaise caserne', new \DateTimeImmutable());
        $this->sauver();
        EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $inactif = EtablissementFactory::createOne(['libelle' => 'CSP Fermé', 'actif' => false]);
        $this->navigateur->loginUser($utilisateur, 'principal');

        $page = $this->navigateur->request('GET', self::PAGE);
        self::assertSelectorTextContains('.banner', 'Mauvaise caserne');
        self::assertSelectorNotExists('select[name="nouvelle_demande[etablissement]"] option[value="'.$inactif->getId().'"]', 'RG-19');
        $bouton = $page->selectButton('Envoyer la demande');

        $this->navigateur->submit($bouton->form());
        self::assertResponseStatusCodeSame(422, 'Établissement obligatoire.');
        self::assertSelectorTextContains('.form-err', 'Choisissez votre établissement.');

        // RG-19 : un établissement désactivé envoyé directement est refusé.
        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->request('POST', self::PAGE.'/demande', ['nouvelle_demande' => [
            'etablissement' => (string) $inactif->getId(),
            '_token' => (string) $page->filter('input[name="nouvelle_demande[_token]"]')->attr('value'),
        ]]);
        self::assertResponseStatusCodeSame(422, 'Établissement désactivé.');
        self::assertSelectorTextContains('.form-err', 'Cet établissement n\'est pas proposé.');
        self::assertSame(1, DemandeClientFactory::count());

        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->submit($page->selectButton('Envoyer la demande')->form(), ['nouvelle_demande[etablissement]' => (string) $page->filter('select[name="nouvelle_demande[etablissement]"] option:contains("CSP Bellerive")')->attr('value')]);
        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Votre demande pour rejoindre CSP Bellerive est envoyée.');
        self::assertSelectorTextContains('.banner', 'Demande en cours de traitement.');
        self::assertSelectorNotExists('#nouvelle-demande', 'RG-14 : une seule demande en attente.');
        $enAttente = self::getContainer()->get(DemandeClientRepository::class)->trouverEnAttente($utilisateur);
        self::assertSame('CSP Bellerive', $enAttente?->getEtablissement()->getLibelle());

        $this->navigateur->request('POST', self::PAGE.'/demande');
        self::assertResponseStatusCodeSame(403, 'Demande déjà en attente.');
        self::assertSame(2, DemandeClientFactory::count());
    }

    public function testUnClientValideNePeutPasFaireDeDemande(): void
    {
        $this->navigateur->loginUser($this->client(), 'principal');

        $this->navigateur->request('POST', self::PAGE.'/demande', ['nouvelle_demande' => ['etablissement' => (string) EtablissementFactory::createOne()->getId()]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, DemandeClientFactory::count());
    }

    public function testLesJetonsCsrfFauxSontRefuses(): void
    {
        $client = $this->client(['nom' => 'Martin']);
        $this->navigateur->loginUser($client, 'principal');

        $this->navigateur->request('POST', self::PAGE.'/profil', ['profil' => ['prenom' => 'X', 'nom' => 'Pirate', 'email' => self::EMAIL, 'regime' => 'aucun', '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422);
        $this->navigateur->request('POST', self::PAGE.'/suppression', ['suppression_compte' => ['motDePasseActuel' => UtilisateurFactory::MOT_DE_PASSE, '_token' => 'faux']]);
        self::assertResponseStatusCodeSame(422);

        self::assertSame('Martin', $this->relire($client)->getNom());
    }

    /** Suppression après confirmation par mot de passe : le compte et ses commandes disparaissent, la session est fermée. */
    public function testSupprimerSonCompte(): void
    {
        $client = $this->client();
        CommandeFactory::new()->validee()->many(2)->create(['utilisateur' => $client]);
        CommandeFactory::createOne();
        $id = $client->getId();
        $this->seConnecter();

        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->submit($page->selectButton('Supprimer définitivement')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#suppression_compte_motDePasseActuel_erreurs', 'Saisissez votre mot de passe actuel.');
        self::assertSelectorCount(1, '#suppression_compte_motDePasseActuel_erreurs li', 'Un champ vide n\'est pas aussi déclaré faux.');

        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->submit($page->selectButton('Supprimer définitivement')->form(['suppression_compte[motDePasseActuel]' => 'pas-le-bon']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-dialogue-ouvert-value="true"] dialog#supprimer-compte', 'La fenêtre se rouvre avec l\'erreur.');
        self::assertSelectorTextContains('#suppression_compte_motDePasseActuel_erreurs', 'Ce mot de passe n\'est pas le bon.');
        self::assertSame(3, CommandeFactory::count());

        $page = $this->navigateur->request('GET', self::PAGE);
        self::assertSelectorExists('[data-dialogue-ouvert-value="false"]');
        $this->navigateur->submit($page->selectButton('Supprimer définitivement')->form(['suppression_compte[motDePasseActuel]' => UtilisateurFactory::MOT_DE_PASSE]));

        self::assertResponseRedirects('/connexion');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.ok', 'Votre compte et vos commandes ont été supprimés.');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertNull($entityManager->find(Utilisateur::class, $id));
        self::assertSame(0, $entityManager->getRepository(Commande::class)->count(['utilisateur' => $id]));
        self::assertSame(1, CommandeFactory::count(), 'Les commandes des autres restent.');

        $this->navigateur->request('GET', self::PAGE);
        self::assertResponseRedirects('http://localhost/connexion', message: 'Déconnecté.');
        $this->seConnecter();
        self::assertResponseRedirects('http://localhost/connexion', message: 'Le compte n\'existe plus.');
    }

    /** Décision de l'analyse : le dernier administrateur actif ne peut pas supprimer son compte. */
    public function testLeDernierAdministrateurNePeutPasSupprimerSonCompte(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create(['email' => self::EMAIL]);
        $autre = UtilisateurFactory::new()->admin()->create();
        $this->navigateur->loginUser($administrateur, 'principal');

        // Le formulaire est affiché tant qu'un autre administrateur est actif…
        $page = $this->navigateur->request('GET', self::PAGE);
        $formulaire = $page->selectButton('Supprimer définitivement')->form(['suppression_compte[motDePasseActuel]' => UtilisateurFactory::MOT_DE_PASSE]);

        // … qui est désactivé avant l'envoi.
        self::getContainer()->get(EntityManagerInterface::class)->find(Utilisateur::class, $autre->getId())?->setActif(false);
        $this->sauver();
        $this->navigateur->submit($formulaire);

        self::assertResponseRedirects(self::PAGE);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.toast.err', 'Vous êtes le dernier administrateur actif.');
        self::assertSelectorNotExists('dialog#supprimer-compte', 'Le bouton n\'est plus proposé.');
        self::assertSelectorTextContains('section[aria-labelledby="compte-suppression"] .banner', 'Vous êtes le dernier administrateur actif.');
        $this->relire($administrateur); // Le compte existe toujours.
    }

    /** @param array<string, mixed> $attributs */
    private function client(array $attributs = []): Utilisateur
    {
        return UtilisateurFactory::new()->client()->create(['email' => self::EMAIL, ...$attributs]);
    }

    /** Connexion par le formulaire : la session porte un vrai jeton, comme dans le navigateur. */
    private function seConnecter(string $email = self::EMAIL, string $motDePasse = UtilisateurFactory::MOT_DE_PASSE): void
    {
        $this->navigateur->request('GET', '/connexion');
        $this->navigateur->submitForm('Se connecter', ['email' => $email, 'mot_de_passe' => $motDePasse]);
    }

    private function seDeconnecter(): void
    {
        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->submit($page->filter('form[action="/deconnexion"]')->form());
    }

    /** @param array<string, string> $valeurs */
    private function formulaireProfil(array $valeurs): \Symfony\Component\DomCrawler\Form
    {
        $page = $this->navigateur->request('GET', self::PAGE);

        return $page->filter('form#profil')->form($valeurs);
    }

    /**
     * Coche exactement ces valeurs parmi les cases d'un choix multiple, et décoche les autres.
     *
     * @param list<string> $valeurs
     */
    private function cocher(\Symfony\Component\DomCrawler\Form $formulaire, string $nom, array $valeurs): void
    {
        /** @var list<ChoiceFormField> $cases */
        $cases = $formulaire[$nom];
        foreach ($cases as $case) {
            if (\in_array($case->availableOptionValues()[0], $valeurs, true)) {
                $case->tick();
            } else {
                $case->untick();
            }
        }
    }

    private function changerMotDePasse(string $actuel, string $nouveau, string $confirmation): void
    {
        $page = $this->navigateur->request('GET', self::PAGE);
        $this->navigateur->submit($page->selectButton('Changer le mot de passe')->form([
            'modification_mot_de_passe[motDePasseActuel]' => $actuel,
            'modification_mot_de_passe[motDePasse][first]' => $nouveau,
            'modification_mot_de_passe[motDePasse][second]' => $confirmation,
        ]));
    }

    private function motDePasseValide(Utilisateur $utilisateur, string $motDePasse): bool
    {
        return self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->relire($utilisateur), $motDePasse);
    }

    private function relire(Utilisateur $utilisateur): Utilisateur
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(Utilisateur::class, $utilisateur->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }

    private function sauver(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }
}
