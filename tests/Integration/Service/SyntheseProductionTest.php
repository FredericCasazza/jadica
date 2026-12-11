<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Form\Donnees\FiltreProduction;
use App\Service\SyntheseProduction;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Synthèse de production (F5.2) du jeudi 17 décembre 2026 : commandes validées seulement (RG-11), menus retirés exclus
 * et comptés (décision de F5.2), quantités par catégorie, par plat et par établissement de la commande (RG-6), totaux
 * égaux à la somme des commandes (critère), liste nominative triée par nom puis prénom avec les remarques (critère).
 */
final class SyntheseProductionTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Periode $dejeuner;
    private Periode $diner;
    private Etablissement $magnan;
    private Etablissement $cagnes;
    private Repas $repas;
    /** @var array<string, Plat> */
    private array $plats = [];

    protected function setUp(): void
    {
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $this->diner = PeriodeFactory::createOne(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->cagnes = EtablissementFactory::createOne(['libelle' => 'Caserne Cagnes']);
        $entrees = CategoriePlatFactory::createOne(['libelle' => 'Entrées', 'position' => 1]);
        $plats = CategoriePlatFactory::createOne(['libelle' => 'Plats', 'position' => 2]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 3]);
        foreach (['Flan' => $desserts, 'Poisson' => $plats, 'Daube' => $plats, 'Salade' => $entrees] as $libelle => $categorie) {
            $this->plats[$libelle] = PlatFactory::createOne(['libelle' => $libelle, 'categorie' => $categorie]);
        }
        $this->repas = $this->repas($this->dejeuner, [$this->magnan, $this->cagnes]);
    }

    /** Critères : totaux = somme des commandes validées ; remarques dans la liste nominative. */
    public function testLeBonDeCuisine(): void
    {
        $this->commande('Camille', 'Martin', $this->magnan, ['Salade', 'Daube', 'Flan'], remarque: 'Sans sel');
        $this->commande('Bruno', 'Alba', $this->cagnes, ['Daube', 'Flan']);
        $this->commande('Alice', 'Zola', $this->magnan, ['Poisson']);
        $this->commande('Denis', 'Brouillon', $this->magnan, ['Daube'], validee: false);

        $synthese = $this->construire();

        self::assertSame(0, $synthese['retirees']);
        self::assertSame(3, $synthese['couverts']);
        self::assertCount(1, $synthese['bons']);
        $bon = $synthese['bons'][0];
        self::assertSame($this->dejeuner, $bon['periode']);
        self::assertSame(3, $bon['couverts'], 'RG-11 : le brouillon ne compte pas.');
        self::assertSame(['Caserne Cagnes', 'Caserne Magnan'], array_map(static fn (Etablissement $e): string => $e->getLibelle(), $bon['etablissements']));
        $couverts = $bon['couvertsParEtablissement'];
        ksort($couverts);
        self::assertSame([$this->magnan->getId() => 2, $this->cagnes->getId() => 1], $couverts, 'Couverts par établissement.');
        self::assertSame([
            'Entrées' => ['Salade' => [1, [$this->magnan->getId() => 1]]],
            'Plats' => ['Daube' => [2, [$this->magnan->getId() => 1, $this->cagnes->getId() => 1]], 'Poisson' => [1, [$this->magnan->getId() => 1]]],
            'Desserts' => ['Flan' => [2, [$this->magnan->getId() => 1, $this->cagnes->getId() => 1]]],
        ], $this->quantites($bon), 'Par catégorie (ordre des positions), puis par quantité décroissante.');
        foreach ($bon['categories'] as $groupe) {
            foreach ($groupe['plats'] as $ligne) {
                self::assertSame($ligne['total'], array_sum($ligne['parEtablissement']), 'Total = somme des établissements.');
            }
        }

        self::assertSame(
            [['Alba', 'Daube, Flan', null], ['Martin', 'Salade, Daube, Flan', 'Sans sel'], ['Zola', 'Poisson', null]],
            array_map(static fn (array $convive): array => [
                $convive['commande']->getUtilisateur()->getNom(),
                implode(', ', array_map(static fn ($propose): string => $propose->getPlat()->getLibelle(), $convive['plats'])),
                $convive['commande']->getRemarque(),
            ], $bon['convives']),
            'Liste nominative par nom puis prénom, plats dans l\'ordre des catégories, remarque.',
        );
    }

    /** Établissement de la commande (RG-6) et période ; un bon par période. */
    public function testLesFiltresEtLesPeriodes(): void
    {
        $camille = $this->commande('Camille', 'Martin', $this->magnan, ['Daube']);
        $this->commande('Bruno', 'Alba', $this->cagnes, ['Daube']);
        $this->commande('Camille', 'Martin', $this->magnan, ['Flan'], repas: $this->repas($this->diner, [$this->magnan]), convive: $camille->getUtilisateur());

        $tout = $this->construire();
        self::assertSame(['Déjeuner', 'Dîner'], array_map(static fn (array $bon): string => $bon['periode']->getLibelle(), $tout['bons']));
        self::assertSame(3, $tout['couverts']);

        $magnan = $this->construire(etablissement: $this->magnan);
        self::assertSame([1, 1], array_column($magnan['bons'], 'couverts'), 'Établissement de la commande (RG-6) : Camille seulement.');
        self::assertSame(['Plats' => ['Daube' => [1, [$this->magnan->getId() => 1]]]], $this->quantites($magnan['bons'][0]));

        $diner = $this->construire(periode: $this->diner);
        self::assertCount(1, $diner['bons']);
        self::assertSame($this->diner, $diner['bons'][0]['periode']);

        self::assertSame(['bons' => [], 'couverts' => 0, 'retirees' => 0], $this->construire(jour: '2026-12-18'), 'Rien à produire.');
    }

    /** Décision de F5.2 : repas dépublié, retiré à l'établissement de la commande, période suspendue : exclus et comptés. */
    public function testLesMenusRetiresSontExclusEtComptes(): void
    {
        $this->commande('Camille', 'Martin', $this->magnan, ['Daube']);
        $this->commande('Bruno', 'Alba', $this->magnan, ['Flan'], repas: $this->repas($this->diner, [$this->magnan], publie: false));
        $this->commande('Chloé', 'Roux', $this->cagnes, ['Flan'], repas: $this->repas($this->diner, [EtablissementFactory::createOne()]));
        $gouter = PeriodeFactory::createOne(['libelle' => 'Goûter', 'heureDebut' => new \DateTimeImmutable('16:00'), 'position' => 3, 'actif' => false]);
        $this->commande('Denis', 'Blanc', $this->magnan, ['Flan'], repas: $this->repas($gouter, [$this->magnan]));

        $synthese = $this->construire();

        self::assertSame(3, $synthese['retirees']);
        self::assertSame(1, $synthese['couverts']);
        self::assertSame(['Déjeuner'], array_map(static fn (array $bon): string => $bon['periode']->getLibelle(), $synthese['bons']));
        self::assertSame(['Plats' => ['Daube' => [1, [$this->magnan->getId() => 1]]]], $this->quantites($synthese['bons'][0]));
    }

    /**
     * @param list<Etablissement> $etablissements
     */
    private function repas(Periode $periode, array $etablissements, bool $publie = true): Repas
    {
        return RepasFactory::new()->avecPlats(...array_values($this->plats))
            ->pour(...$etablissements)
            ->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $periode, 'publie' => $publie]);
    }

    /**
     * @param list<string> $plats
     */
    private function commande(string $prenom, string $nom, Etablissement $etablissement, array $plats, ?string $remarque = null, bool $validee = true, ?Repas $repas = null, ?Utilisateur $convive = null): Commande
    {
        $repas ??= $this->repas;
        $convive ??= UtilisateurFactory::new()->client($etablissement)->create(['prenom' => $prenom, 'nom' => $nom]);
        $choisis = array_values(array_filter(
            $repas->getPlatsProposes()->toArray(),
            static fn ($propose): bool => \in_array($propose->getPlat()->getLibelle(), $plats, true),
        ));
        $fabrique = CommandeFactory::new()->avecPlats(...$choisis);

        return ($validee ? $fabrique->validee() : $fabrique)->create(['utilisateur' => $convive, 'repas' => $repas, 'remarque' => $remarque]);
    }

    /**
     * @return array{bons: list<array<string, mixed>>, couverts: int, retirees: int}
     */
    private function construire(string $jour = '2026-12-17', ?Periode $periode = null, ?Etablissement $etablissement = null): array
    {
        $filtre = new FiltreProduction();
        $filtre->periode = null === $periode ? null : (string) $periode->getId();
        $filtre->etablissement = null === $etablissement ? null : (string) $etablissement->getId();

        return self::getContainer()->get(SyntheseProduction::class)->construire($filtre, new \DateTimeImmutable($jour, new \DateTimeZone('Europe/Paris')));
    }

    /**
     * Quantités d'un bon : catégorie => plat => [total, par établissement].
     *
     * @param array<string, mixed> $bon
     *
     * @return array<string, array<string, array{int, array<int, int>}>>
     */
    private function quantites(array $bon): array
    {
        $quantites = [];
        foreach ($bon['categories'] as $groupe) {
            foreach ($groupe['plats'] as $ligne) {
                $parEtablissement = $ligne['parEtablissement'];
                ksort($parEtablissement);
                $quantites[$groupe['categorie']?->getLibelle() ?? ''][$ligne['plat']->getLibelle()] = [$ligne['total'], $parEtablissement];
            }
        }

        return $quantites;
    }
}
