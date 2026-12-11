<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Repository\CommandeRepository;
use App\Repository\RepasRepository;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Requêtes de l'accueil client (F4.1) : prochaine commande (repas publié pas encore commencé), plats choisis chargés en
 * une requête, commandes d'une semaine, prochain repas à commander (RG-3, sans commande en cours).
 */
final class AccueilClientRequetesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string PARIS = 'Europe/Paris';

    public function testLaProchaineCommandeEstCelleDuPremierRepasPublieQuiNaPasCommence(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create();
        $mercrediMidi = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => $dejeuner]);
        $mercrediSoir = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => $diner]);
        $mercrediSoirNonPublie = RepasFactory::new()->pour(EtablissementFactory::createOne())->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => $diner]);
        $jeudiMidi = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        $midi = CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $mercrediMidi]);
        // Brouillon d'un repas plus tôt, dont la date limite est atteinte : non servi (RG-11), il ne compte pas.
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => RepasFactory::new()->publie()->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => PeriodeFactory::new()->create(['heureDebut' => new \DateTimeImmutable('11:30')])])]);
        CommandeFactory::new()->annulee()->create(['utilisateur' => $client, 'repas' => $mercrediSoir]);
        CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $mercrediSoirNonPublie]);
        $jeudi = CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $jeudiMidi]);
        CommandeFactory::createOne(['repas' => $mercrediSoir]);

        self::assertSame($midi->getId(), $this->prochaine($client, '2026-12-16 11:59')?->getId());
        self::assertSame($jeudi->getId(), $this->prochaine($client, '2026-12-16 12:00')?->getId(), 'Commencé, le déjeuner ne compte plus ; annulée, non publiée ou d\'un autre client : écartées.');
        self::assertSame($midi->getId(), $this->prochaine($client, '2026-12-16 10:59 UTC')?->getId(), '10 h 59 UTC = 11 h 59 à Paris.');
        self::assertSame($jeudi->getId(), $this->prochaine($client, '2026-12-16 11:00 UTC')?->getId(), '11 h UTC = midi à Paris.');
        self::assertNull($this->prochaine($client, '2026-12-17 12:00'));
    }

    public function testLesPlatsChoisisSontChargesEnUneRequete(): void
    {
        $repas = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne())->create();
        $commande = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray())->create(['repas' => $repas]);
        $this->entityManager()->clear();
        $commande = $this->entityManager()->find(Commande::class, $commande->getId());
        self::assertNotNull($commande);

        $this->commandes()->chargerPlatsChoisis($commande);

        $choisis = $commande->getPlatsChoisis();
        self::assertInstanceOf(PersistentCollection::class, $choisis);
        self::assertTrue($choisis->isInitialized());
        self::assertCount(2, $choisis);
        foreach ($choisis as $choisi) {
            self::assertFalse($this->entityManager()->isUninitializedObject($choisi->getPlat()));
            self::assertFalse($this->entityManager()->isUninitializedObject($choisi->getPlat()->getCategorie()));
        }
    }

    public function testLesCommandesDeLaSemaineSontCellesEnCoursDuClient(): void
    {
        $client = UtilisateurFactory::new()->client()->create();
        $lundi = CommandeFactory::createOne(['utilisateur' => $client, 'repas' => RepasFactory::new()->create(['date' => new \DateTimeImmutable('2026-12-14')])]);
        $dimanche = CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => RepasFactory::new()->create(['date' => new \DateTimeImmutable('2026-12-20')])]);
        CommandeFactory::new()->annulee()->create(['utilisateur' => $client, 'repas' => RepasFactory::new()->create(['date' => new \DateTimeImmutable('2026-12-15')])]);
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => RepasFactory::new()->create(['date' => new \DateTimeImmutable('2026-12-21')])]);
        CommandeFactory::createOne(['repas' => RepasFactory::new()->create(['date' => new \DateTimeImmutable('2026-12-16')])]);

        $commandes = $this->commandes()->trouverDeLUtilisateurEntre($client, new \DateTimeImmutable('2026-12-14'), new \DateTimeImmutable('2026-12-20'));

        self::assertEqualsCanonicalizing([$lundi->getId(), $dimanche->getId()], array_map(static fn (Commande $c): ?int => $c->getId(), $commandes), 'Bornes incluses ; annulée, hors semaine ou d\'un autre client : écartées.');
    }

    /** RG-3 et D-2 : seul un repas publié, encore ouvert et proposé à l'établissement du client, sans commande en cours. */
    public function testLeProchainRepasACommanderEstLeReservableQuiFermeLePlusTot(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone(self::PARIS)));
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create();
        $limite = static fn (string $date): \DateTimeImmutable => new \DateTimeImmutable($date, new \DateTimeZone(self::PARIS));
        RepasFactory::new()->publie()->pour($magnan)->create(['dateLimite' => $limite('2026-12-16 09:00')]);
        RepasFactory::new()->pour($magnan)->create(['dateLimite' => $limite('2026-12-16 10:00')]);
        RepasFactory::new()->publie()->create(['dateLimite' => $limite('2026-12-16 11:00')]);
        $brouillon = RepasFactory::new()->publie()->pour($magnan)->create(['dateLimite' => $limite('2026-12-16 12:00')]);
        $annulee = RepasFactory::new()->publie()->pour($magnan)->create(['dateLimite' => $limite('2026-12-17 12:00')]);
        $plusTard = RepasFactory::new()->publie()->pour($magnan, EtablissementFactory::createOne())->create(['dateLimite' => $limite('2026-12-18 12:00')]);
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => $brouillon]);
        CommandeFactory::new()->annulee()->create(['utilisateur' => $client, 'repas' => $annulee]);
        CommandeFactory::createOne(['repas' => $annulee]);

        self::assertSame($annulee->getId(), $this->aCommander($client, $magnan)?->getId(), 'Date limite atteinte, non publié, autre établissement, brouillon en cours : écartés ; une commande annulée ne compte pas.');

        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => RepasFactory::new()->publie()->pour($magnan)->create(['dateLimite' => $limite('2026-12-17 11:00')])]);
        self::assertSame($annulee->getId(), $this->aCommander($client, $magnan)?->getId());

        self::mockTime(new \DateTimeImmutable('2026-12-18 12:00', new \DateTimeZone(self::PARIS)));
        self::assertNull($this->aCommander($client, $magnan), 'Plus rien d\'ouvert.');
    }

    /** RG-19 (revue de F4.1) : un repas d'une période suspendue n'apparaît ni comme prochain repas ni comme prochaine clôture. */
    public function testUnRepasDUnePeriodeSuspendueNEstPasMontre(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone(self::PARIS)));
        $suspendue = PeriodeFactory::new()->inactive()->create(['heureDebut' => new \DateTimeImmutable('12:00')]);
        $active = PeriodeFactory::new()->create(['heureDebut' => new \DateTimeImmutable('19:00')]);
        $magnan = EtablissementFactory::createOne();
        $client = UtilisateurFactory::new()->client($magnan)->create();
        $limite = static fn (string $date): \DateTimeImmutable => new \DateTimeImmutable($date, new \DateTimeZone(self::PARIS));
        $repasSuspendu = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $suspendue, 'dateLimite' => $limite('2026-12-16 12:00')]);
        $repasActif = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $active, 'dateLimite' => $limite('2026-12-17 19:00')]);

        self::assertSame($repasActif->getId(), $this->aCommander($client, $magnan)?->getId(), 'La période suspendue ferme plus tôt, mais elle est écartée.');

        CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $repasSuspendu]);
        $commandeActive = CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $repasActif]);

        self::assertSame($commandeActive->getId(), $this->prochaine($client, '2026-12-16 09:00')?->getId(), 'La commande du repas de la période suspendue, plus tôt, est écartée.');
        self::assertNull($this->aCommander($client, $magnan));
    }

    private function prochaine(Utilisateur $client, string $maintenant): ?Commande
    {
        $zone = str_ends_with($maintenant, 'UTC') ? new \DateTimeZone('UTC') : new \DateTimeZone(self::PARIS);

        return $this->commandes()->trouverProchaineDe($client, new \DateTimeImmutable(str_replace(' UTC', '', $maintenant), $zone));
    }

    private function aCommander(Utilisateur $client, Etablissement $etablissement): ?Repas
    {
        return self::getContainer()->get(RepasRepository::class)->trouverProchainACommander($client, $etablissement, Clock::get()->now());
    }

    private function commandes(): CommandeRepository
    {
        return self::getContainer()->get(CommandeRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
