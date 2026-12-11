<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Service\AccueilClient;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\NotificationFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Accueil client (F4.1) un mercredi à 9 h (heure de Paris) : prochain repas et ses plats, prochaine clôture, bandeau de
 * la semaine (périodes actives seulement, RG-19 ; repas publiés de l'établissement du client, RG-4 et D-2),
 * notifications du client.
 */
final class AccueilClientTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLAccueilDUnClient(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 24]);
        PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 3]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $client = UtilisateurFactory::new()->client($magnan)->create(['prenom' => 'Lucie']);
        $entrees = CategoriePlatFactory::createOne(['libelle' => 'Entrées', 'position' => 1]);
        $plats = CategoriePlatFactory::createOne(['libelle' => 'Plats', 'position' => 2]);
        $gratin = PlatFactory::createOne(['libelle' => 'Gratin', 'categorie' => $plats]);
        $soupe = PlatFactory::createOne(['libelle' => 'Soupe', 'categorie' => $entrees]);

        // Délai de 24 h. Lundi midi : commande validée. Mardi midi : passé. Mercredi midi : brouillon, clos (limite mardi
        // 12 h). Jeudi midi : validée, ouvert. Jeudi soir : ouvert, sans commande (limite mercredi 19 h). Vendredi midi :
        // commande annulée. Samedi : non publié. Dimanche : Nice seulement.
        $lundi = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-14'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-15'), 'periode' => $dejeuner]);
        $mercredi = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => $dejeuner]);
        $jeudiMidi = RepasFactory::new()->publie()->avecPlats($gratin, $soupe)->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        $jeudiSoir = RepasFactory::new()->publie()->avecPlats($soupe)->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $diner]);
        $vendredi = RepasFactory::new()->publie()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-18'), 'periode' => $dejeuner]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-19'), 'periode' => $dejeuner]);
        RepasFactory::new()->publie()->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-20'), 'periode' => $dejeuner]);
        CommandeFactory::new()->validee()->create(['utilisateur' => $client, 'repas' => $lundi]);
        CommandeFactory::createOne(['utilisateur' => $client, 'repas' => $mercredi]);
        $prochaine = CommandeFactory::new()->validee()->avecPlats(...$jeudiMidi->getPlatsProposes()->toArray())->create(['utilisateur' => $client, 'repas' => $jeudiMidi]);
        CommandeFactory::new()->annulee()->create(['utilisateur' => $client, 'repas' => $vendredi]);
        NotificationFactory::createMany(4, ['destinataire' => $client]);
        NotificationFactory::createOne();
        $this->entityManager()->clear();
        $client = $this->entityManager()->find(Utilisateur::class, $client->getId());
        self::assertNotNull($client);

        $accueil = self::getContainer()->get(AccueilClient::class)->construire($client);

        self::assertSame('bonjour', $accueil['salutation']);
        self::assertSame($prochaine->getId(), $accueil['prochaineCommande']?->getId(), 'Le brouillon clos de mercredi midi ne sera pas servi (RG-11).');
        self::assertSame(['Soupe', 'Gratin'], array_map(static fn ($p): string => (string) $p->getPlat()->getLibelle(), $accueil['platsChoisis']), 'Dans l\'ordre des catégories.');
        self::assertSame('Gratin', $accueil['illustration']?->getLibelle(), 'Le plat du jour choisi.');
        self::assertSame($jeudiSoir->getId(), $accueil['prochaineCloture']?->getId(), 'Ferme mercredi à 19 h, avant le vendredi (jeudi 12 h).');
        self::assertSame('2026-12-14', $accueil['lundi']->format('Y-m-d'));

        $semaine = $accueil['semaine'];
        self::assertCount(7, $semaine);
        self::assertSame([false, false, true, false, false, false, false], array_map(static fn (array $j): bool => $j['aujourdhui'], $semaine));
        self::assertSame(['Déjeuner', 'Dîner'], array_map(static fn (array $c): string => $c['periode']->getLibelle(), $semaine[0]['creneaux']), 'RG-19 : le goûter suspendu n\'apparaît pas.');
        $etats = array_map(static fn (array $j): array => array_map(static fn (array $c): EtatCreneau => $c['etat'], $j['creneaux']), $semaine);
        self::assertSame([
            [EtatCreneau::Commande, EtatCreneau::SansMenu],
            [EtatCreneau::Passe, EtatCreneau::SansMenu],
            [EtatCreneau::Clos, EtatCreneau::SansMenu],
            [EtatCreneau::Commande, EtatCreneau::ACommander],
            [EtatCreneau::ACommander, EtatCreneau::SansMenu],
            [EtatCreneau::SansMenu, EtatCreneau::SansMenu],
            [EtatCreneau::SansMenu, EtatCreneau::SansMenu],
        ], $etats, 'Samedi non publié (RG-2), dimanche servi à Nice seulement (D-2).');
        self::assertSame(
            ['Déjeuner', 'Déjeuner', 'Déjeuner', 'Dîner', 'Déjeuner', null, null],
            array_map(static fn (array $j): ?string => $j['cible']?->getLibelle(), $semaine),
            'F4.3 : chaque jour ouvre la première période à commander, sinon la première qui a un menu.',
        );

        self::assertCount(AccueilClient::NOTIFICATIONS, $accueil['notifications']);
        foreach ($accueil['notifications'] as $notification) {
            self::assertSame($client->getId(), $notification->getDestinataire()->getId());
        }
    }

    public function testSansCommandeNiRepasOuvert(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 18:00', new \DateTimeZone('Europe/Paris')));
        PeriodeFactory::new()->dejeuner()->create();
        $client = UtilisateurFactory::new()->client()->create();

        $accueil = self::getContainer()->get(AccueilClient::class)->construire($client);

        self::assertSame('bonsoir', $accueil['salutation']);
        self::assertNull($accueil['prochaineCommande']);
        self::assertSame([], $accueil['platsChoisis']);
        self::assertNull($accueil['illustration']);
        self::assertNull($accueil['prochaineCloture']);
        self::assertSame([], $accueil['notifications']);
        self::assertSame(EtatCreneau::SansMenu, $accueil['semaine'][6]['creneaux'][0]['etat']);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
