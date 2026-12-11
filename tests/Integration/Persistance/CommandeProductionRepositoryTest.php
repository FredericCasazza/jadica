<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Repository\CommandeRepository;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Synthèse de production (F5.2) : commandes validées seulement (RG-11) des repas d'un jour, filtrées par période et par
 * établissement de la commande (RG-6), triées par période puis par convive, avec leurs associations (sans N+1).
 */
final class CommandeProductionRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Periode $dejeuner;
    private Periode $diner;
    private Etablissement $magnan;
    private Etablissement $cagnes;
    private Utilisateur $camille;
    private Utilisateur $bruno;
    private \DateTimeImmutable $jeudi;

    protected function setUp(): void
    {
        $this->jeudi = new \DateTimeImmutable('2026-12-17', new \DateTimeZone('Europe/Paris'));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $this->diner = PeriodeFactory::createOne(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->cagnes = EtablissementFactory::createOne(['libelle' => 'Caserne Cagnes']);
        $this->camille = UtilisateurFactory::new()->client($this->magnan)->create(['prenom' => 'Camille', 'nom' => 'Martin']);
        $this->bruno = UtilisateurFactory::new()->client($this->cagnes)->create(['prenom' => 'Bruno', 'nom' => 'Alba']);
    }

    /** RG-11 : ni brouillon ni annulée ; ce jour seulement ; par période (heure), puis par nom et prénom. */
    public function testLesValideesDuJourDansLOrdre(): void
    {
        $dejeuner = $this->repas('2026-12-17', $this->dejeuner);
        $diner = $this->repas('2026-12-17', $this->diner);
        $alice = UtilisateurFactory::new()->client($this->magnan)->create(['prenom' => 'Alice', 'nom' => 'Martin']);
        $attendues = [
            $this->commande($this->bruno, $dejeuner),
            $this->commande($alice, $dejeuner),
            $this->commande($this->camille, $dejeuner),
            $this->commande($this->camille, $diner),
        ];
        $this->commande(UtilisateurFactory::new()->client($this->magnan)->create(), $dejeuner, StatutCommande::Brouillon);
        $this->commande(UtilisateurFactory::new()->client($this->magnan)->create(), $dejeuner, StatutCommande::Annulee);
        $this->commande($this->camille, $this->repas('2026-12-16', $this->dejeuner));
        $this->commande($this->camille, $this->repas('2026-12-18', $this->dejeuner));

        self::assertSame($this->identifiants($attendues), $this->trouver());
    }

    /** Période ; établissement de la commande (RG-6), pas celui du convive aujourd'hui. */
    public function testLesFiltres(): void
    {
        $deCamille = $this->commande($this->camille, $this->repas('2026-12-17', $this->dejeuner));
        $deBruno = $this->commande($this->bruno, $this->repas('2026-12-17', $this->diner));

        self::assertSame($this->identifiants([$deCamille]), $this->trouver(periode: (int) $this->dejeuner->getId()));
        self::assertSame($this->identifiants([$deBruno]), $this->trouver(periode: (int) $this->diner->getId()));

        $this->camille->setEtablissement($this->cagnes);
        $this->entityManager()->flush();
        self::assertSame($this->identifiants([$deCamille]), $this->trouver(etablissement: (int) $this->magnan->getId()));
        self::assertSame($this->identifiants([$deBruno]), $this->trouver(etablissement: (int) $this->cagnes->getId()));
        self::assertSame([], $this->trouver(periode: (int) $this->diner->getId(), etablissement: (int) $this->magnan->getId()));
    }

    public function testLesAssociationsSontChargees(): void
    {
        $this->commande($this->camille, $this->repas('2026-12-17', $this->dejeuner));
        $this->entityManager()->clear();

        $commandes = $this->depot()->trouverValideesPourLaProduction($this->jeudi);

        self::assertCount(1, $commandes);
        $commande = $commandes[0];
        $em = $this->entityManager();
        self::assertFalse($em->isUninitializedObject($commande->getUtilisateur()), 'Convive chargé (pas de N+1).');
        self::assertFalse($em->isUninitializedObject($commande->getEtablissement()), 'Établissement chargé.');
        self::assertFalse($em->isUninitializedObject($commande->getRepas()->getPeriode() ?? self::fail('Sans période.')), 'Période chargée.');
        foreach ([$commande->getPlatsChoisis(), $commande->getRepas()->getEtablissements()] as $collection) {
            self::assertInstanceOf(PersistentCollection::class, $collection);
            self::assertTrue($collection->isInitialized(), 'Collection chargée avec la commande.');
        }
        $choisi = $commande->getPlatsChoisis()->first() ?: self::fail('Sans plat.');
        self::assertFalse($em->isUninitializedObject($choisi->getPlat()->getCategorie() ?? self::fail('Sans catégorie.')), 'Catégorie chargée.');
    }

    private function repas(string $date, Periode $periode): Repas
    {
        return RepasFactory::new()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Gratin '.$date.$periode->getLibelle(), 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 1])]),
            PlatFactory::createOne(['libelle' => 'Flan '.$date.$periode->getLibelle(), 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 2])]),
        )->pour($this->magnan, $this->cagnes)->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode, 'publie' => true]);
    }

    private function commande(Utilisateur $utilisateur, Repas $repas, StatutCommande $statut = StatutCommande::Validee): Commande
    {
        $fabrique = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray());
        $fabrique = match ($statut) {
            StatutCommande::Validee => $fabrique->validee(),
            StatutCommande::Annulee => $fabrique->annulee(),
            StatutCommande::Brouillon => $fabrique,
        };

        return $fabrique->create(['utilisateur' => $utilisateur, 'repas' => $repas]);
    }

    /** @return list<int|null> */
    private function trouver(?int $periode = null, ?int $etablissement = null): array
    {
        return $this->identifiants($this->depot()->trouverValideesPourLaProduction($this->jeudi, $periode, $etablissement));
    }

    /**
     * @param list<Commande> $commandes
     *
     * @return list<int|null>
     */
    private function identifiants(array $commandes): array
    {
        return array_map(static fn (Commande $c): ?int => $c->getId(), $commandes);
    }

    private function depot(): CommandeRepository
    {
        return self::getContainer()->get(CommandeRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
