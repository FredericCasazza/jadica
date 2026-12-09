<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Enum\TypeNotification;
use App\Form\Donnees\Profil;
use App\Service\MonCompte;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** « Mon compte » (F2.7) : profil et mot de passe (la suppression est testée par SuppressionCompteTest). */
final class MonCompteTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeProfilEstEnregistre(): void
    {
        $utilisateur = UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'camille@exemple.fr']);
        $allergenes = AllergeneFactory::parCodes('gluten', 'lait');
        $profil = Profil::depuis($utilisateur);
        $profil->prenom = '  Dominique ';
        $profil->nom = ' Durand';
        $profil->email = ' Dominique.Durand@Exemple.FR';
        $profil->regime = Regime::SansPorc;
        $profil->allergenes = new ArrayCollection($allergenes);

        $this->service()->modifierProfil($utilisateur, $profil);

        $enBase = $this->relire($utilisateur);
        self::assertSame('Dominique', $enBase->getPrenom());
        self::assertSame('Durand', $enBase->getNom());
        self::assertSame('dominique.durand@exemple.fr', $enBase->getEmail());
        self::assertSame(Regime::SansPorc, $enBase->getRegime());
        self::assertEqualsCanonicalizing(['gluten', 'lait'], $enBase->getAllergenesASignaler()->map(static fn ($allergene) => $allergene->getCode())->toArray());
    }

    /** Un chef ne règle que les notifications de commande ; les autres types gardent leur réglage. */
    public function testLesNotificationsNonRecevablesGardentLeurReglage(): void
    {
        $chef = UtilisateurFactory::new()->chef()->create();
        $chef->setNotificationsActivees([TypeNotification::NouvelleInscription, TypeNotification::CommandeValidee]);
        $profil = Profil::depuis($chef);
        self::assertSame([TypeNotification::CommandeValidee], $profil->notifications, 'Seuls les types recevables sont proposés.');
        $profil->notifications = [TypeNotification::CommandeAnnulee];

        $this->service()->modifierProfil($chef, $profil);

        $enBase = $this->relire($chef);
        self::assertTrue($enBase->isNotificationActivee(TypeNotification::NouvelleInscription), 'Type non recevable : réglage gardé.');
        self::assertFalse($enBase->isNotificationActivee(TypeNotification::NouvelleDemande));
        self::assertFalse($enBase->isNotificationActivee(TypeNotification::CommandeValidee), 'Décoché.');
        self::assertTrue($enBase->isNotificationActivee(TypeNotification::CommandeAnnulee), 'Coché.');
    }

    public function testLeMotDePasseEstChangeEtUnLienDeReinitialisationNeSertPlus(): void
    {
        $utilisateur = UtilisateurFactory::createOne();
        $utilisateur->definirJetonReinitialisation('jeton-en-cours', new \DateTimeImmutable());

        $this->service()->changerMotDePasse($utilisateur, 'nouveau-mot-de-passe');

        $enBase = $this->relire($utilisateur);
        $hacheur = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hacheur->isPasswordValid($enBase, 'nouveau-mot-de-passe'));
        self::assertFalse($hacheur->isPasswordValid($enBase, UtilisateurFactory::MOT_DE_PASSE));
        self::assertFalse($enBase->isJetonReinitialisationValide('jeton-en-cours', new \DateTimeImmutable()));
    }

    private function relire(Utilisateur $utilisateur): Utilisateur
    {
        $this->entityManager()->clear();
        $enBase = $this->entityManager()->find(Utilisateur::class, $utilisateur->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }

    private function service(): MonCompte
    {
        return self::getContainer()->get(MonCompte::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
