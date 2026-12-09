<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\DemandeClient;
use App\Entity\Invitation;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Enum\TypeNotification;
use App\Exception\DernierAdministrateurException;
use App\Form\Donnees\Profil;
use App\Service\MonCompte;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** « Mon compte » (F2.7) : profil, mot de passe, suppression du compte et de ses commandes. */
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

    /**
     * Suppression : le compte, ses commandes (et leurs plats), ses demandes et ses notifications disparaissent ; les
     * commandes des autres restent ; ce qu'il a traité ou créé est conservé sans auteur.
     */
    public function testSupprimerEnleveLeCompteEtSesCommandes(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $utilisateur = UtilisateurFactory::new()->admin()->create(['etablissement' => EtablissementFactory::new()]);
        CommandeFactory::new()->validee()->many(2)->create(['utilisateur' => $utilisateur]);
        CommandeFactory::createOne(['utilisateur' => $utilisateur]);
        $commandeDUnAutre = CommandeFactory::createOne();
        DemandeClientFactory::createOne(['utilisateur' => $utilisateur]);
        $demandeTraitee = DemandeClientFactory::createOne();
        $demandeTraitee->refuser($utilisateur, null, new \DateTimeImmutable());
        NotificationFactory::createOne(['destinataire' => $utilisateur]);
        $invitation = InvitationFactory::createOne(['creePar' => $utilisateur]);
        $this->entityManager()->flush();
        $id = $utilisateur->getId();

        self::assertSame(3, $this->service()->supprimer($utilisateur));

        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(Utilisateur::class, $id));
        self::assertSame(0, $this->entityManager()->getRepository(Commande::class)->count(['utilisateur' => $id]));
        self::assertNotNull($this->entityManager()->find(Commande::class, $commandeDUnAutre->getId()), 'Les commandes des autres restent.');
        self::assertSame(0, $this->entityManager()->getRepository(DemandeClient::class)->count(['utilisateur' => $id]));
        self::assertSame(0, $this->entityManager()->getRepository(Notification::class)->count(['destinataire' => $id]));
        self::assertNull($this->entityManager()->find(DemandeClient::class, $demandeTraitee->getId())?->getTraiteePar(), 'Demande traitée conservée, sans auteur.');
        self::assertNull($this->entityManager()->find(Invitation::class, $invitation->getId())?->getCreePar(), 'Invitation conservée, sans auteur.');
        self::assertNotNull($this->entityManager()->find(Utilisateur::class, $administrateur->getId()));
    }

    /** Décision de l'analyse : le dernier administrateur actif ne peut pas supprimer son compte. */
    public function testLeDernierAdministrateurActifNePeutPasSupprimerSonCompte(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create(['etablissement' => EtablissementFactory::new()]);
        UtilisateurFactory::new()->admin()->inactif()->create();
        UtilisateurFactory::new()->chef()->create();
        CommandeFactory::createOne(['utilisateur' => $administrateur]);

        self::assertFalse($this->service()->peutSupprimer($administrateur));
        try {
            $this->service()->supprimer($administrateur);
            self::fail('Le dernier administrateur actif garde son compte.');
        } catch (DernierAdministrateurException) {
        }

        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Utilisateur::class, $administrateur->getId()));
        self::assertSame(1, CommandeFactory::count(), 'Rien n\'est supprimé.');

        UtilisateurFactory::new()->admin()->create();
        self::assertTrue($this->service()->peutSupprimer($administrateur), 'Avec un second administrateur actif.');
        self::assertTrue($this->service()->peutSupprimer(UtilisateurFactory::new()->chef()->create()), 'Un chef.');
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
