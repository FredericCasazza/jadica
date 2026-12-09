<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\DemandeClient;
use App\Entity\Invitation;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Exception\DernierAdministrateurException;
use App\Service\SuppressionCompte;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Suppression d'un compte et de ses commandes (F2.7, partagée avec la gestion des utilisateurs en F2.8). */
final class SuppressionCompteTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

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

    private function service(): SuppressionCompte
    {
        return self::getContainer()->get(SuppressionCompte::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
