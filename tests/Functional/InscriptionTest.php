<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Repository\DemandeClientRepository;
use App\Repository\NotificationRepository;
use App\Repository\UtilisateurRepository;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Inscription (F2.3) : compte et demande en attente (RG-14, RG-22), notifications aux administrateurs, connexion,
 * e-mail déjà utilisé, pot de miel, limite de 5 inscriptions par heure et par adresse IP.
 */
final class InscriptionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        // Le limiteur garde ses compteurs dans le cache du disque : chaque test repart de zéro.
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testLaConnexionMeneALInscription(): void
    {
        $page = $this->navigateur->request('GET', '/connexion');

        self::assertSame('/inscription', $page->selectLink('Demander un accès')->attr('href'));
    }

    public function testLeFormulaireNeProposeQueLesEtablissementsActifsParOrdreAlphabetique(): void
    {
        EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        EtablissementFactory::createOne(['libelle' => 'CS Aubière']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'CS Fermé']);

        $page = $this->navigateur->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Demander un accès');
        $options = $page->filter('select[name="inscription[etablissement]"] option')->each(static fn (Crawler $option): string => $option->text());
        self::assertSame(['Choisissez votre établissement', 'CS Aubière', 'CSP Bellerive'], $options);
        self::assertSelectorExists('.pot-de-miel[aria-hidden="true"] input[name="inscription[siteWeb]"][tabindex="-1"]');
        self::assertSelectorExists('input[name="inscription[motDePasse][first]"][autocomplete="new-password"]');
    }

    public function testLeConsentementRenvoieAuxDonneesPersonnellesDansUnNouvelOnglet(): void
    {
        $this->navigateur->request('GET', '/inscription');

        $libelle = 'label[for="inscription_consentement"]';
        self::assertSelectorTextContains($libelle, 'J\'accepte que mes données (identité, e-mail, établissement, préférences alimentaires et commandes) soient utilisées');
        self::assertSelectorTextSame($libelle.' a[href="/donnees-personnelles"][target="_blank"]', 'Données personnelles (nouvel onglet)');
        self::assertSelectorTextSame($libelle.' a .sr-only', '(nouvel onglet)');
        self::assertSelectorExists($libelle.' input#inscription_consentement[type="checkbox"][required]');
    }

    public function testLInscriptionCreeLeCompteEtLaDemandePuisConnecteSurMonCompte(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $etablissement = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);

        $this->inscrire(['inscription[email]' => ' Camille.Martin@Exemple.fr ', 'inscription[etablissement]' => (string) $etablissement->getId()]);

        self::assertResponseRedirects('/mon-compte');
        $utilisateur = $this->utilisateurs()->trouverParEmail('camille.martin@exemple.fr');
        self::assertNotNull($utilisateur);
        self::assertSame('Camille', $utilisateur->getPrenom());
        self::assertSame('Martin', $utilisateur->getNom());
        self::assertSame([Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
        self::assertNull($utilisateur->getEtablissement());
        self::assertNotNull($utilisateur->getDerniereConnexion(), 'La connexion automatique compte comme une connexion.');

        $demande = self::getContainer()->get(DemandeClientRepository::class)->trouverEnAttente($utilisateur);
        self::assertNotNull($demande);
        self::assertSame($etablissement->getId(), $demande->getEtablissement()->getId());

        $types = array_map(
            static fn ($notification): TypeNotification => $notification->getType(),
            self::getContainer()->get(NotificationRepository::class)->findBy(['destinataire' => $administrateur->getId()], ['id' => 'ASC']),
        );
        self::assertSame([TypeNotification::NouvelleInscription, TypeNotification::NouvelleDemande], $types);

        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.toast', 'Votre compte est créé.');
        self::assertSelectorTextContains('main', 'Votre demande pour rejoindre CSP Bellerive');
    }

    public function testUnEmailDejaUtiliseEstRefuseAvecUnMessageClair(): void
    {
        UtilisateurFactory::createOne(['email' => 'camille.martin@exemple.fr']);

        $this->inscrire(['inscription[email]' => 'CAMILLE.MARTIN@exemple.fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#inscription_email_erreurs', 'Un compte existe déjà avec cette adresse e-mail.');
        self::assertSelectorExists('input#inscription_email[aria-invalid="true"]');
        self::assertSelectorExists('.email-connu a[href="/connexion"]');
        self::assertSame(1, $this->utilisateurs()->count([]));
        self::assertSame(0, self::getContainer()->get(DemandeClientRepository::class)->count([]));
    }

    public function testLesSaisiesInvalidesSontRefuseesChampParChamp(): void
    {
        EtablissementFactory::new()->inactif()->create(['libelle' => 'CS Fermé']);
        $ferme = EtablissementFactory::find(['libelle' => 'CS Fermé']);

        $cas = [
            'mots de passe différents' => [['inscription[motDePasse][second]' => 'autre-mot-de-passe'], '#inscription_motDePasse_first_erreurs', 'Les deux mots de passe ne sont pas identiques.'],
            'mot de passe de 7 caractères' => [['inscription[motDePasse][first]' => '1234567', 'inscription[motDePasse][second]' => '1234567'], '#inscription_motDePasse_first_erreurs', 'au moins 8 caractères'],
            'mot de passe vide' => [['inscription[motDePasse][first]' => '', 'inscription[motDePasse][second]' => ''], '#inscription_motDePasse_first_erreurs', 'Choisissez un mot de passe.'],
            'e-mail invalide' => [['inscription[email]' => 'pas-un-email'], '#inscription_email_erreurs', 'adresse e-mail valide'],
            'prénom vide' => [['inscription[prenom]' => '  '], '#inscription_prenom_erreurs', 'ne doit pas être vide'],
            'nom trop long' => [['inscription[nom]' => str_repeat('a', 61)], '#inscription_nom_erreurs', '60 caractères'],
            'sans établissement' => [['inscription[etablissement]' => ''], '#inscription_etablissement_erreurs', 'Choisissez votre établissement.'],
            'établissement désactivé' => [['inscription[etablissement]' => (string) $ferme->getId()], '#inscription_etablissement_erreurs', 'Cet établissement n\'est pas proposé.'],
            'établissement inexistant' => [['inscription[etablissement]' => '999999'], '#inscription_etablissement_erreurs', 'Cet établissement n\'est pas proposé.'],
            'sans consentement' => [['inscription[consentement]' => null], '#inscription_consentement_erreurs', 'Votre accord est nécessaire'],
        ];

        foreach ($cas as $libelle => [$valeurs, $selecteur, $message]) {
            $this->inscrire($valeurs);

            self::assertResponseStatusCodeSame(422, $libelle);
            self::assertSelectorTextContains($selecteur, $message, $libelle);
        }
        self::assertSame(0, $this->utilisateurs()->count([]));
    }

    public function testLesValeursAuxBornesSontAcceptees(): void
    {
        $this->inscrire([
            'inscription[prenom]' => str_repeat('é', 60),
            'inscription[nom]' => str_repeat('n', 60),
            'inscription[motDePasse][first]' => '12345678',
            'inscription[motDePasse][second]' => '12345678',
        ]);

        self::assertResponseRedirects('/mon-compte');
        $utilisateur = $this->utilisateurs()->trouverParEmail('camille.martin@exemple.fr');
        self::assertNotNull($utilisateur);
        self::assertSame(str_repeat('é', 60), $utilisateur->getPrenom());
        self::assertSame(str_repeat('n', 60), $utilisateur->getNom());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($utilisateur, '12345678'));
    }

    public function testUnJetonFauxEstRefuse(): void
    {
        $this->inscrire(['inscription[_token]' => 'faux']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.login-form [role="alert"]', 'jeton CSRF');
        self::assertSame(0, $this->utilisateurs()->count([]));
    }

    public function testLePotDeMielRempliEstRefuseEnSilence(): void
    {
        UtilisateurFactory::new()->admin()->create();

        $this->inscrire(['inscription[siteWeb]' => 'https://robot.example']);

        self::assertResponseRedirects('/connexion');
        self::assertSame(1, $this->utilisateurs()->count([]), 'Seul l\'administrateur existe.');
        self::assertSame(0, self::getContainer()->get(DemandeClientRepository::class)->count([]));
        self::assertSame(0, self::getContainer()->get(NotificationRepository::class)->count([]));
        $this->navigateur->followRedirect();
        self::assertSelectorNotExists('.toast');
    }

    public function testAuDelaDeCinqInscriptionsParHeureEtParAdresseUnMessageFaitPatienter(): void
    {
        for ($numero = 1; $numero <= 5; ++$numero) {
            $this->inscrire(['inscription[email]' => 'convive'.$numero.'@exemple.fr']);
            self::assertResponseRedirects('/mon-compte', message: 'Inscription '.$numero);
            $this->navigateur->getCookieJar()->clear();
        }

        $this->inscrire(['inscription[email]' => 'convive6@exemple.fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.login-form [role="alert"]', 'Trop d\'inscriptions depuis votre réseau. Réessayez dans');
        self::assertNull($this->utilisateurs()->trouverParEmail('convive6@exemple.fr'));

        $this->inscrire(['inscription[email]' => 'convive6@exemple.fr'], '192.0.2.10');
        self::assertResponseRedirects('/mon-compte', message: 'Une autre adresse IP a sa propre limite.');
    }

    public function testLesSaisiesInvalidesNeComptentPasDansLaLimite(): void
    {
        for ($numero = 1; $numero <= 6; ++$numero) {
            $this->inscrire(['inscription[consentement]' => null]);
            self::assertResponseStatusCodeSame(422);
        }

        $this->inscrire();

        self::assertResponseRedirects('/mon-compte');
    }

    public function testUnUtilisateurConnecteEstRenvoyeVersLAccueil(): void
    {
        $this->navigateur->loginUser(UtilisateurFactory::createOne(), 'principal');

        $this->navigateur->request('GET', '/inscription');

        self::assertResponseRedirects('/');
    }

    /**
     * Remplit et envoie le formulaire, avec des valeurs valides par défaut (un établissement actif est créé au besoin).
     * Une valeur null décoche la case ou retire le champ.
     *
     * @param array<string, string|null> $valeurs
     */
    private function inscrire(array $valeurs = [], string $adresseIp = '127.0.0.1'): void
    {
        if (!\array_key_exists('inscription[etablissement]', $valeurs)) {
            $valeurs['inscription[etablissement]'] = (string) EtablissementFactory::createOne()->getId();
        }
        $page = $this->navigateur->request('GET', '/inscription', server: ['REMOTE_ADDR' => $adresseIp]);
        $formulaire = $page->selectButton('Créer mon compte')->form();
        $parametres = $formulaire->getPhpValues();
        $parametres['inscription'] = array_replace($parametres['inscription'], [
            'prenom' => 'Camille',
            'nom' => 'Martin',
            'email' => 'camille.martin@exemple.fr',
            'motDePasse' => ['first' => 'un-mot-de-passe', 'second' => 'un-mot-de-passe'],
            'consentement' => '1',
            'siteWeb' => '',
        ]);
        foreach ($valeurs as $nom => $valeur) {
            preg_match_all('/\[([^]]*)]/', $nom, $cles);
            $cible = &$parametres['inscription'];
            foreach (\array_slice($cles[1], 0, -1) as $cle) {
                $cible = &$cible[$cle];
            }
            $derniere = $cles[1][\count($cles[1]) - 1];
            if (null === $valeur) {
                unset($cible[$derniere]);
            } else {
                $cible[$derniere] = $valeur;
            }
            unset($cible);
        }

        $this->navigateur->request('POST', '/inscription', $parametres, server: ['REMOTE_ADDR' => $adresseIp]);
    }

    private function utilisateurs(): UtilisateurRepository
    {
        return self::getContainer()->get(UtilisateurRepository::class);
    }
}
