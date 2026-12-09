<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\DemandeClient;
use App\Entity\Invitation;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\Regime;
use App\Enum\StatutDemande;
use App\Enum\TypeNotification;
use App\Repository\DemandeClientRepository;
use App\Repository\ParametreRepository;
use App\Security\EmpreinteJeton;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Enregistrement de l'utilisateur complet, des demandes, invitations, notifications et paramètres (F1.5). */
final class ComptesPersistanceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLaMigrationCreeLaLigneDesParametresAvecLesValeursParDefaut(): void
    {
        $parametres = self::getContainer()->get(ParametreRepository::class);

        $parametre = $parametres->obtenir();

        self::assertSame(1, $parametres->count());
        self::assertNotNull($parametre->getId());
        self::assertSame(0, $parametre->getDureeInactiviteSession());
        self::assertSame(0, $parametre->getDureeConservationCommandes());
    }

    public function testLesParametresModifiesSontRelus(): void
    {
        $parametres = self::getContainer()->get(ParametreRepository::class);
        $parametres->obtenir()->setDureeInactiviteSession(30)->setDureeConservationCommandes(365);
        $gestionnaire = $this->gestionnaire();
        $gestionnaire->flush();
        $gestionnaire->clear();

        self::assertSame(30, $parametres->obtenir()->getDureeInactiviteSession());
        self::assertSame(365, $parametres->obtenir()->getDureeConservationCommandes());
    }

    public function testSansSaLigneLesParametresSignalentLesMigrationsManquantes(): void
    {
        $this->gestionnaire()->getConnection()->executeStatement('DELETE FROM parametre');

        $this->expectException(\LogicException::class);
        self::getContainer()->get(ParametreRepository::class)->obtenir();
    }

    public function testUnUtilisateurCompletEstEnregistreEtRelu(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $utilisateur = UtilisateurFactory::createOne([
            'regime' => Regime::Vegetarien,
            'allergenesASignaler' => AllergeneFactory::parCodes('gluten', 'lait'),
            'notificationsActivees' => [TypeNotification::CommandeValidee],
            'actif' => false,
        ]);
        $utilisateur->definirJetonReinitialisation('jeton-secret', new \DateTimeImmutable('2026-12-09 10:00:00'));
        $this->gestionnaire()->flush();

        $relu = $this->relire(Utilisateur::class, $utilisateur->getId());

        self::assertSame(Regime::Vegetarien, $relu->getRegime());
        self::assertSame(['gluten', 'lait'], $relu->getAllergenesASignaler()->map(static fn ($a): string => $a->getCode())->getValues());
        self::assertSame([TypeNotification::CommandeValidee], $relu->getNotificationsActivees());
        self::assertFalse($relu->isActif());
        self::assertSame('2026-12-09 10:00:00', $relu->getDateCreation()?->format('Y-m-d H:i:s'));
        self::assertTrue($relu->isJetonReinitialisationValide('jeton-secret', new \DateTimeImmutable('2026-12-10 10:00:00')));

        // Seule l'empreinte du jeton est en base (critère de F2.4).
        $enBase = $this->gestionnaire()->getConnection()->fetchOne('SELECT jeton_reinitialisation FROM utilisateur WHERE id = ?', [$utilisateur->getId()]);
        self::assertSame(EmpreinteJeton::calculer('jeton-secret'), $enBase);
    }

    public function testUnNouvelUtilisateurRecoitLesValeursParDefaut(): void
    {
        $relu = $this->relire(Utilisateur::class, UtilisateurFactory::createOne()->getId());

        self::assertTrue($relu->isActif());
        self::assertSame(Regime::Aucun, $relu->getRegime());
        self::assertSame(TypeNotification::cases(), $relu->getNotificationsActivees());
        self::assertNotNull($relu->getDateCreation());
    }

    public function testDeuxUtilisateursNePeuventPasAvoirLeMemeJeton(): void
    {
        $maintenant = new \DateTimeImmutable();
        UtilisateurFactory::createOne()->definirJetonReinitialisation('meme-jeton', $maintenant);
        UtilisateurFactory::createOne()->definirJetonReinitialisation('meme-jeton', $maintenant);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->gestionnaire()->flush();
    }

    public function testUneDemandeAccepteeEstRelueAvecSonTraitement(): void
    {
        $nice = EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $demande = DemandeClientFactory::createOne(['etablissement' => $nice]);

        $demande->accepter($administrateur, new \DateTimeImmutable('2026-12-10 08:00:00'));
        $this->gestionnaire()->flush();

        $relue = $this->relire(DemandeClient::class, $demande->getId());
        self::assertSame(StatutDemande::Acceptee, $relue->getStatut());
        self::assertSame($administrateur->getId(), $relue->getTraiteePar()?->getId());
        self::assertSame('2026-12-10 08:00:00', $relue->getDateTraitement()?->format('Y-m-d H:i:s'));
        self::assertSame('Caserne de Nice', $relue->getUtilisateur()->getEtablissement()?->getLibelle()); // RG-15
        self::assertContains(Utilisateur::ROLE_CLIENT, $relue->getUtilisateur()->getRoles());
    }

    public function testOnRetrouveLaDemandeEnAttenteDUnUtilisateur(): void
    {
        $utilisateur = UtilisateurFactory::createOne();
        DemandeClientFactory::createOne(['utilisateur' => $utilisateur])->refuser(UtilisateurFactory::createOne(), null, new \DateTimeImmutable());
        DemandeClientFactory::createOne(); // d'un autre utilisateur
        $demandes = self::getContainer()->get(DemandeClientRepository::class);
        $this->gestionnaire()->flush();

        self::assertNull($demandes->trouverEnAttente($utilisateur)); // RG-14

        $enAttente = DemandeClientFactory::createOne(['utilisateur' => $utilisateur]);
        $trouvee = self::getContainer()->get(DemandeClientRepository::class)->trouverEnAttente($utilisateur);
        self::assertSame($enAttente->getId(), $trouvee?->getId());
    }

    public function testUneInvitationEstRelueAvecLEmpreinteDeSonJeton(): void
    {
        $invitation = InvitationFactory::createOne(['jeton' => 'jeton-d-invitation']);

        $relue = $this->relire(Invitation::class, $invitation->getId());

        self::assertTrue($relue->correspondAuJeton('jeton-d-invitation'));
        self::assertSame(Utilisateur::ROLE_CLIENT, $relue->getRole());
        self::assertNotNull($relue->getEtablissement());
        self::assertNotNull($relue->getCreePar());
        $enBase = $this->gestionnaire()->getConnection()->fetchOne('SELECT jeton FROM invitation WHERE id = ?', [$invitation->getId()]);
        self::assertSame(EmpreinteJeton::calculer('jeton-d-invitation'), $enBase);
    }

    public function testDeuxInvitationsNePeuventPasAvoirLeMemeJeton(): void
    {
        InvitationFactory::createOne(['jeton' => 'meme-jeton']);

        $this->expectException(UniqueConstraintViolationException::class);
        InvitationFactory::createOne(['jeton' => 'meme-jeton']);
    }

    public function testUneNotificationLueEstRelue(): void
    {
        $notification = NotificationFactory::createOne(['type' => TypeNotification::CommandeAnnulee]);
        $notification->marquerLue();
        $this->gestionnaire()->flush();

        $relue = $this->relire(Notification::class, $notification->getId());

        self::assertTrue($relue->isLue());
        self::assertSame(TypeNotification::CommandeAnnulee, $relue->getType());
    }

    public function testSupprimerUnUtilisateurSupprimeSesDemandesEtSesNotificationsEtGardeSesTraces(): void
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $utilisateur = UtilisateurFactory::createOne(['allergenesASignaler' => AllergeneFactory::parCodes('gluten')]);
        DemandeClientFactory::createOne(['utilisateur' => $utilisateur]);
        NotificationFactory::createOne(['destinataire' => $utilisateur]);
        $demandeTraitee = DemandeClientFactory::createOne();
        $demandeTraitee->refuser($administrateur, null, new \DateTimeImmutable());
        $invitation = InvitationFactory::createOne(['creePar' => $administrateur]);
        $gestionnaire = $this->gestionnaire();
        $gestionnaire->flush();

        $gestionnaire->remove($utilisateur);
        $gestionnaire->remove($administrateur);
        $gestionnaire->flush();

        $connexion = $gestionnaire->getConnection();
        self::assertSame(1, (int) $connexion->fetchOne('SELECT COUNT(*) FROM demande_client'));
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM notification'));
        self::assertSame(0, (int) $connexion->fetchOne('SELECT COUNT(*) FROM utilisateur_allergene'));
        self::assertSame(14, (int) $connexion->fetchOne('SELECT COUNT(*) FROM allergene'));
        // Les traces de l'administrateur supprimé restent, sans lui.
        self::assertNull($this->relire(DemandeClient::class, $demandeTraitee->getId())->getTraiteePar());
        self::assertNull($this->relire(Invitation::class, $invitation->getId())->getCreePar());
    }

    public function testChaqueValeurDesEnumsALibelle(): void
    {
        $traducteur = self::getContainer()->get(TranslatorInterface::class);
        $libelles = static fn (array $cas): array => array_map(static fn ($c): string => $c->trans($traducteur), $cas);

        self::assertSame(['Aucun régime particulier', 'Végétarien', 'Sans porc', 'Sans gluten'], $libelles(Regime::cases()));
        self::assertSame(['En attente', 'Acceptée', 'Refusée'], $libelles(StatutDemande::cases()));
        self::assertSame(['Nouvelle inscription', 'Nouvelle demande d\'accès', 'Commande validée', 'Commande annulée'], $libelles(TypeNotification::cases()));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function relire(string $classe, ?int $id): object
    {
        $gestionnaire = $this->gestionnaire();
        $gestionnaire->clear();
        $objet = $gestionnaire->find($classe, $id);
        self::assertNotNull($objet);

        return $objet;
    }

    private function gestionnaire(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
