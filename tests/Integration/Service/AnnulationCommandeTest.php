<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Notification;
use App\Entity\Periode;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Enum\TypeNotification;
use App\Exception\CommandeNonAnnulableException;
use App\Service\AnnulationCommande;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Annulation d'une commande validée (F4.6), un mercredi 16 décembre 2026 à 9 h (heure de Paris), déjeuners à 12 h avec
 * 24 h de délai : transition « annuler » datée, notification « commande_annulee » (§9), refus après la date limite
 * (RG-9, D-3) ou pour une commande qui n'est pas validée, sans rien enregistrer.
 */
final class AnnulationCommandeTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private Utilisateur $client;
    private Periode $dejeuner;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->client = UtilisateurFactory::new()->client(EtablissementFactory::createOne())->create(['prenom' => 'Camille', 'nom' => 'Martin']);
    }

    /** §9 : chefs et administrateurs qui reçoivent ce type ; ni les clients, ni ceux qui l'ont désactivé. */
    public function testUneCommandeValideeEstAnnuleeEtLaCuisineNotifiee(): void
    {
        $chef = UtilisateurFactory::new()->chef()->create();
        UtilisateurFactory::new()->admin()->create();
        UtilisateurFactory::new()->chef()->create()->setNotificationsActivees([TypeNotification::CommandeValidee]);
        $this->entityManager()->flush();
        $commande = $this->commande('2026-12-18', StatutCommande::Validee);

        self::mockTime(new \DateTimeImmutable('2026-12-16 10:30', new \DateTimeZone('Europe/Paris')));
        $this->service()->annuler($commande);

        $relue = $this->relire($commande);
        self::assertSame(StatutCommande::Annulee, $relue->getStatut());
        self::assertSame('2026-12-16 10:30', $relue->getDateAnnulation()?->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'));
        self::assertNotNull($relue->getDateValidation(), 'La date de validation reste dans l\'historique.');
        self::assertCount(2, $relue->getPlatsChoisis(), 'Les plats restent visibles dans « Annulées ».');

        $notifications = $this->entityManager()->getRepository(Notification::class)->findAll();
        self::assertCount(2, $notifications, 'Le chef et l\'administrateur ; pas le chef qui l\'a désactivée.');
        self::assertSame(TypeNotification::CommandeAnnulee, $notifications[0]->getType());
        self::assertSame('Camille Martin a annulé sa commande du vendredi 18 décembre Déjeuner', $notifications[0]->getMessage());
        self::assertSame('/gestion/commandes/'.$commande->getId(), $notifications[0]->getLien(), 'Détail de la commande dans la gestion (F5.1).');
        self::assertContains($chef->getId(), array_map(static fn (Notification $n): ?int => $n->getDestinataire()->getId(), $notifications));
    }

    /** RG-9, D-3 : le workflow refuse en dernier recours après la date limite ; rien n'est enregistré. */
    public function testApresLaDateLimiteRienNEstAnnule(): void
    {
        UtilisateurFactory::new()->admin()->create();
        $commande = $this->commande('2026-12-17', StatutCommande::Validee);

        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));
        try {
            $this->service()->annuler($commande);
            self::fail('L\'annulation aurait dû être refusée.');
        } catch (NotEnabledTransitionException) {
        }

        self::assertSame(StatutCommande::Validee, $this->relire($commande)->getStatut());
        self::assertSame(0, $this->entityManager()->getRepository(Notification::class)->count([]));
    }

    /** Décision de F4.6 : un brouillon se retire du panier, une commande annulée ne s'annule pas deux fois. */
    public function testSeuleUneCommandeValideeSAnnule(): void
    {
        UtilisateurFactory::new()->admin()->create();
        foreach (['2026-12-18' => StatutCommande::Brouillon, '2026-12-19' => StatutCommande::Annulee] as $date => $statut) {
            $commande = $this->commande($date, $statut);
            try {
                $this->service()->annuler($commande);
                self::fail('L\'annulation aurait dû être refusée : '.$statut->value.'.');
            } catch (CommandeNonAnnulableException) {
            }
            self::assertSame($statut, $this->relire($commande)->getStatut());
        }
        self::assertSame(0, $this->entityManager()->getRepository(Notification::class)->count([]));
    }

    private function commande(string $date, StatutCommande $statut): Commande
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne())->pour($this->client->getEtablissement() ?? self::fail('Client sans établissement.'))
            ->create(['date' => new \DateTimeImmutable($date), 'periode' => $this->dejeuner, 'publie' => true]);
        $fabrique = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray());
        $fabrique = match ($statut) {
            StatutCommande::Validee => $fabrique->validee(),
            StatutCommande::Annulee => $fabrique->annulee(),
            StatutCommande::Brouillon => $fabrique,
        };

        return $fabrique->create(['utilisateur' => $this->client, 'repas' => $repas]);
    }

    private function relire(Commande $commande): Commande
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(Commande::class, $commande->getId()) ?? self::fail('Commande introuvable.');
    }

    private function service(): AnnulationCommande
    {
        return self::getContainer()->get(AnnulationCommande::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
