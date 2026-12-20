<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Enum\LabelPlat;
use App\Form\Donnees\FiltrePlats;
use App\Repository\PlatRepository;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Liste des fiches plats (F3.4) : filtres, tri, pagination, nombre de repas, sans N+1 ; plats proposables (F3.5).
 */
final class PlatRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaListeEstTrieeEtPagineeSansRequeteParLigne(): void
    {
        $tarte = PlatFactory::new()->avecAllergenes('gluten', 'oeufs')->create(['libelle' => 'Tarte aux pommes']);
        $blanquette = PlatFactory::new()->avecAllergenes('lait')->create(['libelle' => 'Blanquette']);
        PlatFactory::createOne(['libelle' => 'Velouté']);
        RepasFactory::new()->avecPlats($blanquette, $tarte)->create();
        RepasFactory::new()->avecPlats($blanquette)->create();
        $this->entityManager()->clear();

        $premiere = $this->depot()->rechercher(new FiltrePlats(), 2);
        $seconde = $this->depot()->rechercher(new FiltrePlats(), 2, 2);

        self::assertSame(['Blanquette', 'Tarte aux pommes'], $this->libelles($premiere));
        self::assertSame(['Velouté'], $this->libelles($seconde));
        self::assertSame([2, 1], array_column($premiere, 'menus'), 'Nombre de repas où le plat est proposé.');
        self::assertSame([0], array_column($seconde, 'menus'));
        self::assertSame(3, $this->depot()->compterRecherche(new FiltrePlats()));

        foreach ([...$premiere, ...$seconde] as ['plat' => $plat]) {
            self::assertFalse($this->entityManager()->isUninitializedObject($plat->getCategorie()), 'Catégorie chargée avec la liste (pas de N+1).');
            $allergenes = $plat->getAllergenes();
            self::assertInstanceOf(PersistentCollection::class, $allergenes);
            self::assertTrue($allergenes->isInitialized(), 'Allergènes chargés en une requête (pas de N+1).');
        }
        self::assertCount(2, $premiere[1]['plat']->getAllergenes());
    }

    public function testLesFiltres(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée']);
        $dessert = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Dessert']);
        PlatFactory::new()->avecAllergenes('celeri')->avecLabels(LabelPlat::Bio, LabelPlat::Vegetarien)->create(['libelle' => 'Velouté', 'categorie' => $entree]);
        PlatFactory::new()->avecLabels(LabelPlat::PecheDurable)->create(['libelle' => 'Salade_niçoise', 'categorie' => $entree]);
        PlatFactory::new()->avecAllergenes('gluten', 'lait')->avecLabels(LabelPlat::Maison)->inactif()->create(['libelle' => 'Tarte', 'categorie' => $dessert]);

        self::assertSame(['Salade_niçoise', 'Velouté'], $this->chercher(['categorie' => (string) $entree->getId()]));
        self::assertSame(['Tarte'], $this->chercher(['categorie' => (string) $dessert->getId()]), 'Catégorie désactivée.');
        self::assertSame(['Velouté'], $this->chercher(['label' => LabelPlat::Bio]));
        self::assertSame(['Salade_niçoise'], $this->chercher(['label' => LabelPlat::PecheDurable]), '« _ » du label cherché tel quel.');
        self::assertSame(['Tarte'], $this->chercher(['allergene' => (string) AllergeneFactory::parCodes('lait')[0]->getId()]));
        self::assertSame([], $this->chercher(['allergene' => (string) AllergeneFactory::parCodes('soja')[0]->getId()]));
        self::assertSame(['Salade_niçoise', 'Velouté'], $this->chercher(['statut' => FiltrePlats::ACTIFS]));
        self::assertSame(['Tarte'], $this->chercher(['statut' => FiltrePlats::INACTIFS]));
        self::assertSame(['Velouté'], $this->chercher(['recherche' => ' VELOUTE ']), 'Sans tenir compte des majuscules ni des accents.');
        self::assertSame(['Salade_niçoise'], $this->chercher(['recherche' => 'e_n']), '« _ » cherché tel quel.');
        self::assertSame([], $this->chercher(['recherche' => '%']), '« % » cherché tel quel.');
        self::assertSame(['Velouté'], $this->chercher(['categorie' => (string) $entree->getId(), 'label' => LabelPlat::Vegetarien, 'allergene' => (string) AllergeneFactory::parCodes('celeri')[0]->getId(), 'statut' => FiltrePlats::ACTIFS]), 'Filtres combinés.');
        self::assertSame(1, $this->depot()->compterRecherche($this->filtre(['label' => LabelPlat::Bio])));
        self::assertSame(2, $this->depot()->compterActifs());
    }

    /** Critère de F3.4 : un plat désactivé n'est plus proposable, mais reste dans les repas qui le proposent. */
    public function testUnPlatDesactiveNEstPlusProposableMaisResteDansSesRepas(): void
    {
        $blanquette = PlatFactory::createOne(['libelle' => 'Blanquette']);
        $ancien = PlatFactory::new()->inactif()->create(['libelle' => 'Ancien plat']);
        PlatFactory::createOne(['libelle' => 'Aligot']);
        $repas = RepasFactory::new()->avecPlats($ancien, $blanquette)->create();
        $this->entityManager()->clear();

        /** @var list<Plat> $proposables */
        $proposables = $this->depot()->requeteProposables()->getQuery()->getResult();
        self::assertSame(['Aligot', 'Blanquette'], array_map(static fn (Plat $plat): string => $plat->getLibelle(), $proposables));

        $repas = $this->entityManager()->find($repas::class, $repas->getId());
        self::assertNotNull($repas);
        self::assertSame(['Ancien plat', 'Blanquette'], $repas->getPlatsProposes()->map(static fn ($propose): string => $propose->getPlat()->getLibelle())->getValues());
    }

    /**
     * @param array<string, mixed> $valeurs
     *
     * @return list<string>
     */
    private function chercher(array $valeurs): array
    {
        return $this->libelles($this->depot()->rechercher($this->filtre($valeurs), 20));
    }

    /** F3.5 : fiches actives de la catégorie, pas encore proposées dans le repas, cherchées sans accents, limitées. */
    public function testLaRechercheDesPlatsAProposer(): void
    {
        $plat = CategoriePlatFactory::createOne(['libelle' => 'Plat']);
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert']);
        $blanquette = PlatFactory::new()->avecAllergenes('lait')->create(['libelle' => 'Blanquette de veau', 'categorie' => $plat]);
        PlatFactory::createOne(['libelle' => 'Bœuf bourguignon', 'categorie' => $plat]);
        PlatFactory::createOne(['libelle' => 'Écrasé de pommes de terre', 'categorie' => $plat]);
        PlatFactory::new()->inactif()->create(['libelle' => 'Blanquette ancienne', 'categorie' => $plat]);
        PlatFactory::createOne(['libelle' => 'Blanc-manger', 'categorie' => $dessert]);
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette de la mer', 'categorie' => $plat]))->create();
        $this->entityManager()->clear();
        $repas = $this->entityManager()->find(Repas::class, $repas->getId());
        $plat = $this->entityManager()->find(CategoriePlat::class, $plat->getId());
        self::assertNotNull($repas);
        self::assertNotNull($plat);

        self::assertSame(['Blanquette de veau'], $this->libellesPlats($this->depot()->rechercherProposables($repas, $plat, 'BLANQ', 8)), 'Ni suspendue, ni déjà proposée, ni d\'une autre catégorie.');
        self::assertSame(['Écrasé de pommes de terre'], $this->libellesPlats($this->depot()->rechercherProposables($repas, $plat, ' ecrase ', 8)), 'Sans tenir compte des accents.');
        self::assertSame(['Blanquette de veau', 'Bœuf bourguignon', 'Écrasé de pommes de terre'], $this->libellesPlats($this->depot()->rechercherProposables($repas, $plat, '', 8)));
        self::assertSame(['Blanquette de veau', 'Bœuf bourguignon'], $this->libellesPlats($this->depot()->rechercherProposables($repas, $plat, '', 2)), 'Limite.');
        self::assertSame([], $this->depot()->rechercherProposables($repas, $plat, '%', 8), 'Joker cherché tel quel.');

        $trouve = $this->depot()->rechercherProposables($repas, $plat, 'veau', 8)[0];
        self::assertSame($blanquette->getId(), $trouve->getId());
        $allergenes = $trouve->getAllergenes();
        self::assertInstanceOf(PersistentCollection::class, $allergenes);
        self::assertTrue($allergenes->isInitialized(), 'Allergènes chargés avec la recherche.');
    }

    /** F3.9 : plats par défaut d'une catégorie, recherche de ceux à ajouter, plats proposés d'office (RG-19). */
    public function testLesPlatsParDefaut(): void
    {
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]);
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $fromage = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 2]);
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Yaourt', 'categorie' => $dessert]);
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Fruit', 'categorie' => $dessert]);
        PlatFactory::new()->parDefaut()->inactif()->create(['libelle' => 'Compote', 'categorie' => $dessert]);
        PlatFactory::createOne(['libelle' => 'Flan', 'categorie' => $dessert]);
        PlatFactory::createOne(['libelle' => 'Flan pâtissier', 'categorie' => $dessert]);
        PlatFactory::new()->inactif()->create(['libelle' => 'Flan coco', 'categorie' => $dessert]);
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Salade verte', 'categorie' => $entree]);
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Comté', 'categorie' => $fromage]);

        self::assertSame(['Compote', 'Fruit', 'Yaourt'], $this->libellesPlats($this->depot()->trouverParDefaut($dessert)), 'Suspendus compris, par intitulé.');
        self::assertSame(['Flan', 'Flan pâtissier'], $this->libellesPlats($this->depot()->rechercherParDefautPossibles($dessert, 'FLAN', 8)), 'Actifs, pas encore par défaut.');
        self::assertSame(['Flan'], $this->libellesPlats($this->depot()->rechercherParDefautPossibles($dessert, '', 1)), 'Limite.');
        self::assertSame([], $this->depot()->rechercherParDefautPossibles($dessert, '100%', 8), 'Caractères spéciaux échappés.');
        self::assertSame(
            ['Salade verte', 'Fruit', 'Yaourt'],
            $this->libellesPlats($this->depot()->trouverParDefautProposables()),
            'RG-19 : ni plat suspendu, ni catégorie suspendue ; ordre de la composition, puis intitulé.',
        );
    }

    /**
     * @param list<Plat> $plats
     *
     * @return list<string>
     */
    private function libellesPlats(array $plats): array
    {
        return array_map(static fn (Plat $plat): string => $plat->getLibelle(), $plats);
    }

    /** @param array<string, mixed> $valeurs */
    private function filtre(array $valeurs): FiltrePlats
    {
        $filtre = new FiltrePlats();
        foreach ($valeurs as $propriete => $valeur) {
            $filtre->{$propriete} = $valeur;
        }

        return $filtre;
    }

    /**
     * @param list<array{plat: Plat, menus: int}> $lignes
     *
     * @return list<string>
     */
    private function libelles(array $lignes): array
    {
        return array_map(static fn (array $ligne): string => $ligne['plat']->getLibelle(), $lignes);
    }

    private function depot(): PlatRepository
    {
        return self::getContainer()->get(PlatRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
