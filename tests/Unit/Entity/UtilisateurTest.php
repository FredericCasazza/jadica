<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Allergene;
use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Enum\TypeNotification;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class UtilisateurTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testLeRoleUtilisateurEstToujoursPresent(): void
    {
        $utilisateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_CHEF]);

        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
    }

    public function testUneConnexionVideLaDateDAvertissementDInactivite(): void
    {
        $utilisateur = new Utilisateur();
        self::assertNull($utilisateur->getDateAvertissementInactivite());

        $utilisateur->avertirDeLInactivite(new \DateTimeImmutable('2026-11-13 03:00'));
        self::assertEquals(new \DateTimeImmutable('2026-11-13 03:00'), $utilisateur->getDateAvertissementInactivite());

        $utilisateur->setDerniereConnexion(new \DateTimeImmutable('2026-11-20 09:00'));
        self::assertNull($utilisateur->getDateAvertissementInactivite(), 'F6.4 : la reconnexion annule la suppression.');
    }

    public function testDesactiverLeCompteVideLaDateDAvertissementDInactivite(): void
    {
        $utilisateur = new Utilisateur();
        $utilisateur->avertirDeLInactivite(new \DateTimeImmutable('2026-11-13 03:00'));

        $utilisateur->setActif(true);
        self::assertNotNull($utilisateur->getDateAvertissementInactivite(), 'Enregistrer un compte actif ne change rien.');

        $utilisateur->setActif(false);
        self::assertNull($utilisateur->getDateAvertissementInactivite(), 'F6.4 : réactivé, le compte sera averti de nouveau.');

        $utilisateur->avertirDeLInactivite(new \DateTimeImmutable('2026-11-13 03:00'));
        $utilisateur->annulerAvertissementInactivite();
        self::assertNull($utilisateur->getDateAvertissementInactivite());
    }

    public function testLEmailEstNormalise(): void
    {
        $utilisateur = (new Utilisateur())->setEmail('  Camille.Martin@Exemple.FR ');

        self::assertSame('camille.martin@exemple.fr', $utilisateur->getEmail());
    }

    public function testLaSessionNeContientPasLeHashDuMotDePasse(): void
    {
        $utilisateur = (new Utilisateur())->setMotDePasse('$2y$04$hash-secret');

        self::assertStringNotContainsString('hash-secret', serialize($utilisateur));
    }

    public function testLaSessionNeGardeQueDeQuoiReconnaitreLeCompte(): void
    {
        $utilisateur = (new Utilisateur())->setEmail('camille@exemple.fr')->setRoles([Utilisateur::ROLE_CLIENT])
            ->setEtablissement((new Etablissement())->setLibelle('Caserne de Nice'))
            ->setAllergenesASignaler([new Allergene('gluten', 'Gluten')]);

        $copie = unserialize(serialize($utilisateur));

        self::assertInstanceOf(Utilisateur::class, $copie);
        self::assertSame('camille@exemple.fr', $copie->getUserIdentifier());
        self::assertSame([Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $copie->getRoles());
        self::assertTrue($copie->isActif());
        self::assertNull($copie->getEtablissement());
        self::assertStringNotContainsString('Caserne', serialize($utilisateur));
        self::assertStringNotContainsString(Allergene::class, serialize($utilisateur));
    }

    public function testLaSessionResteOuverteTantQueRienDeSensibleNAChange(): void
    {
        $enBase = (new Utilisateur())->setEmail('camille@exemple.fr')->setRoles([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_CLIENT])
            ->setMotDePasse('$2y$04$hash')->setPrenom('Camille');
        $enSession = unserialize(serialize($enBase));
        self::assertInstanceOf(Utilisateur::class, $enSession);

        self::assertTrue($enSession->isEqualTo($enBase), 'Le mot de passe est comparé à son empreinte gardée en session.');
        self::assertTrue($enBase->isEqualTo($enBase));
        $enBase->setPrenom('Camilla')->setRoles([Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF]);
        self::assertTrue($enSession->isEqualTo($enBase), 'Ni le prénom ni l\'ordre des rôles ne comptent.');
    }

    public function testUnRoleGagneLaisseLaSessionOuverte(): void
    {
        // F2.6 : une demande acceptée donne le rôle client sans déconnecter l'utilisateur.
        $original = static fn (): Utilisateur => (new Utilisateur())->setEmail('camille@exemple.fr')->setMotDePasse('$2y$04$hash');
        $enSession = unserialize(serialize($original()));
        self::assertInstanceOf(Utilisateur::class, $enSession);

        self::assertTrue($enSession->isEqualTo($original()->ajouterRole(Utilisateur::ROLE_CLIENT)));
    }

    public function testLaSessionSeFermeQuandUnElementSensibleChange(): void
    {
        // RG-23 pour la désactivation ; e-mail, mot de passe et rôles comme Symfony par défaut.
        $original = static fn (): Utilisateur => (new Utilisateur())->setEmail('camille@exemple.fr')
            ->setRoles([Utilisateur::ROLE_CLIENT])->setMotDePasse('$2y$04$hash');
        $enSession = unserialize(serialize($original()));
        self::assertInstanceOf(Utilisateur::class, $enSession);

        self::assertFalse($enSession->isEqualTo($original()->setActif(false)), 'compte désactivé');
        self::assertFalse($enSession->isEqualTo($original()->setEmail('autre@exemple.fr')), 'e-mail');
        self::assertFalse($enSession->isEqualTo($original()->setMotDePasse('$2y$04$autre')), 'mot de passe');
        self::assertFalse($enSession->isEqualTo($original()->setRoles([])), 'rôle retiré');
        self::assertFalse($enSession->isEqualTo($original()->setRoles([Utilisateur::ROLE_CHEF])), 'rôle remplacé');
        self::assertFalse($original()->setActif(false)->isEqualTo($original()), 'session d\'un compte désactivé');
    }

    public function testUnNouveauCompteEstActifSansRegimeEtRecoitToutesLesNotifications(): void
    {
        $utilisateur = new Utilisateur();

        self::assertTrue($utilisateur->isActif());
        self::assertSame(Regime::Aucun, $utilisateur->getRegime());
        self::assertSame(TypeNotification::cases(), $utilisateur->getNotificationsActivees()); // §9
        self::assertCount(0, $utilisateur->getAllergenesASignaler());
        self::assertNull($utilisateur->getEtablissement());
        self::assertNull($utilisateur->getDateCreation());
        self::assertNull($utilisateur->getDerniereConnexion());
        self::assertNull($utilisateur->getDateExpirationJeton());
    }

    public function testLesPreferencesSontModifiables(): void
    {
        $gluten = new Allergene('gluten', 'Gluten');
        $lait = new Allergene('lait', 'Lait');
        $utilisateur = (new Utilisateur())
            ->setActif(false)
            ->setRegime(Regime::SansPorc)
            ->setAllergenesASignaler([$gluten, $lait, $gluten])
            ->setNotificationsActivees([TypeNotification::CommandeValidee, TypeNotification::CommandeValidee])
            ->setDerniereConnexion(new \DateTimeImmutable('2026-12-09 08:00'));

        self::assertFalse($utilisateur->isActif());
        self::assertSame(Regime::SansPorc, $utilisateur->getRegime());
        self::assertSame([$gluten, $lait], $utilisateur->getAllergenesASignaler()->getValues());
        self::assertSame([TypeNotification::CommandeValidee], $utilisateur->getNotificationsActivees());
        self::assertTrue($utilisateur->isNotificationActivee(TypeNotification::CommandeValidee));
        self::assertFalse($utilisateur->isNotificationActivee(TypeNotification::NouvelleDemande));
        self::assertSame('2026-12-09 08:00', $utilisateur->getDerniereConnexion()?->format('Y-m-d H:i'));
        self::assertSame([], $utilisateur->setNotificationsActivees([])->getNotificationsActivees());
    }

    public function testAjouterUnRoleGardeLesAutres(): void
    {
        $utilisateur = (new Utilisateur())->setRoles([Utilisateur::ROLE_CHEF])
            ->ajouterRole(Utilisateur::ROLE_CLIENT)->ajouterRole(Utilisateur::ROLE_CLIENT);

        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $utilisateur->getRoles());
    }

    public function testUnJetonDeReinitialisationEstValableDeuxJours(): void
    {
        $utilisateur = (new Utilisateur())->definirJetonReinitialisation('jeton-secret', new \DateTimeImmutable('2026-12-09 10:00:00'));

        // RG-16
        self::assertSame('2026-12-11 10:00:00', $utilisateur->getDateExpirationJeton()?->format('Y-m-d H:i:s'));
        self::assertTrue($utilisateur->isJetonReinitialisationValide('jeton-secret', new \DateTimeImmutable('2026-12-11 09:59:59')));
        self::assertFalse($utilisateur->isJetonReinitialisationValide('jeton-secret', new \DateTimeImmutable('2026-12-11 10:00:00')));
        self::assertFalse($utilisateur->isJetonReinitialisationValide('autre-jeton', new \DateTimeImmutable('2026-12-09 10:00:01')));
    }

    public function testUnJetonDeReinitialisationNeSertQuUneFois(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-09 10:00:00');
        $utilisateur = (new Utilisateur())->definirJetonReinitialisation('jeton-secret', $maintenant);

        $utilisateur->consommerJetonReinitialisation(); // RG-16

        self::assertFalse($utilisateur->isJetonReinitialisationValide('jeton-secret', $maintenant));
        self::assertNull($utilisateur->getDateExpirationJeton());
    }

    public function testUnNouveauJetonRemplaceLePrecedent(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-09 10:00:00');
        $utilisateur = (new Utilisateur())->definirJetonReinitialisation('premier', $maintenant)->definirJetonReinitialisation('second', $maintenant);

        self::assertFalse($utilisateur->isJetonReinitialisationValide('premier', $maintenant));
        self::assertTrue($utilisateur->isJetonReinitialisationValide('second', $maintenant));
        self::assertFalse((new Utilisateur())->isJetonReinitialisationValide('', $maintenant), 'Sans jeton, rien n\'est valide.');
    }

    /** §9 : un client ne reçoit aucune notification, un chef celles des commandes, un administrateur toutes (F2.7). */
    public function testLesTypesDeNotificationRecevablesDependentDesRoles(): void
    {
        self::assertSame([], (new Utilisateur())->getTypesNotificationRecevables(), 'Utilisateur');
        self::assertSame([], (new Utilisateur())->setRoles([Utilisateur::ROLE_CLIENT])->getTypesNotificationRecevables(), 'Client');
        self::assertSame(
            [TypeNotification::CommandeValidee, TypeNotification::CommandeAnnulee],
            (new Utilisateur())->setRoles([Utilisateur::ROLE_CHEF])->getTypesNotificationRecevables(),
        );
        self::assertSame(TypeNotification::cases(), (new Utilisateur())->setRoles([Utilisateur::ROLE_ADMIN])->getTypesNotificationRecevables());
    }

    /** RG-20 : seuls les allergènes du plat que l'utilisateur a demandé à voir signalés sont retournés. */
    public function testLesAllergenesSignalesSontCeuxDuPlatQueLUtilisateurSurveille(): void
    {
        $gluten = new Allergene('gluten', 'Gluten');
        $lait = new Allergene('lait', 'Lait');
        $oeufs = new Allergene('oeufs', 'Œufs');
        $plat = (new Plat())->setAllergenes([$gluten, $lait]);

        self::assertSame([], (new Utilisateur())->getAllergenesSignalesDans($plat), 'Aucune allergie signalée.');
        self::assertSame([], (new Utilisateur())->setAllergenesASignaler([$oeufs])->getAllergenesSignalesDans($plat), 'Allergène absent du plat.');
        self::assertSame([$lait], (new Utilisateur())->setAllergenesASignaler([$oeufs, $lait])->getAllergenesSignalesDans($plat));
        self::assertSame([$gluten, $lait], (new Utilisateur())->setAllergenesASignaler([$lait, $gluten])->getAllergenesSignalesDans($plat));
    }

    public function testLaDateDeCreationSuitLHorloge(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $utilisateur = new Utilisateur();

        $utilisateur->horodaterCreation();

        self::assertSame('2026-12-09 10:00:00', $utilisateur->getDateCreation()?->format('Y-m-d H:i:s'));
    }
}
