<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Etablissement;
use App\Form\Donnees\FiltreEtablissements;
use App\Repository\EtablissementRepository;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Liste de la gestion des établissements (F3.1) : filtres, tri, pagination, comptes rattachés en une requête. */
final class EtablissementRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaListeCompteLesComptesRattachesEnUneRequete(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $ancien = EtablissementFactory::new()->inactif()->create(['libelle' => 'CSP Ancien']);
        EtablissementFactory::createOne(['libelle' => 'CSP Vide']);
        UtilisateurFactory::new()->client($bellerive)->many(2)->create();
        UtilisateurFactory::new()->client($bellerive)->inactif()->create();
        UtilisateurFactory::new()->client($ancien)->create();
        $this->entityManager()->clear();

        $premiere = $this->depot()->rechercher(new FiltreEtablissements(), 2);
        $seconde = $this->depot()->rechercher(new FiltreEtablissements(), 2, 2);

        self::assertSame(['CSP Ancien' => 1, 'CSP Bellerive' => 3], $this->comptes($premiere), 'Comptes désactivés compris.');
        self::assertSame(['CSP Vide' => 0], $this->comptes($seconde));
        self::assertSame(3, $this->depot()->compterRecherche(new FiltreEtablissements()));
        self::assertSame(2, $this->depot()->compterActifs());
    }

    public function testLesFiltresDeLibelleEtDeStatut(): void
    {
        EtablissementFactory::createOne(['libelle' => 'CSP Nord_1']);
        EtablissementFactory::createOne(['libelle' => 'CSP Nordique']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'CSP Nord fermé']);
        EtablissementFactory::createOne(['libelle' => 'CSP Sud']);

        self::assertSame(['CSP Nord fermé', 'CSP Nord_1', 'CSP Nordique'], $this->libelles($this->filtre(recherche: ' nord ')));
        self::assertSame(['CSP Nord_1'], $this->libelles($this->filtre(recherche: 'nord_')), 'Le « _ » n\'est pas un joker.');
        self::assertSame(['CSP Nord_1', 'CSP Nordique', 'CSP Sud'], $this->libelles($this->filtre(statut: FiltreEtablissements::ACTIFS)));
        self::assertSame(['CSP Nord fermé'], $this->libelles($this->filtre(statut: FiltreEtablissements::INACTIFS)));
        self::assertSame(1, $this->depot()->compterRecherche($this->filtre(recherche: 'nord', statut: FiltreEtablissements::INACTIFS)));
    }

    public function testTousLesEtablissementsActifsPuisDesactives(): void
    {
        EtablissementFactory::new()->inactif()->create(['libelle' => 'A fermé']);
        EtablissementFactory::createOne(['libelle' => 'C ouvert']);
        EtablissementFactory::createOne(['libelle' => 'B ouvert']);

        self::assertSame(['B ouvert', 'C ouvert', 'A fermé'], array_map(static fn (Etablissement $etablissement): string => $etablissement->getLibelle(), $this->depot()->trouverTous()));
    }

    /** F3.7 : les établissements qui servent déjà un repas modifié restent proposés, même désactivés (RG-19 pour les autres). */
    public function testLesEtablissementsActifsEtCeuxDuRepas(): void
    {
        $ferme = EtablissementFactory::new()->inactif()->create(['libelle' => 'A fermé']);
        EtablissementFactory::new()->inactif()->create(['libelle' => 'D fermé']);
        EtablissementFactory::createOne(['libelle' => 'B ouvert']);

        $libelles = static fn (array $etablissements): array => array_map(static fn (Etablissement $e): string => $e->getLibelle(), $etablissements);
        self::assertSame(['A fermé', 'B ouvert'], $libelles($this->depot()->requeteActifsOu([$ferme])->getQuery()->getResult()));
        self::assertSame(['B ouvert'], $libelles($this->depot()->requeteActifsOu([])->getQuery()->getResult()));
    }

    private function filtre(?string $recherche = null, ?string $statut = null): FiltreEtablissements
    {
        $filtre = new FiltreEtablissements();
        $filtre->recherche = $recherche;
        $filtre->statut = $statut;

        return $filtre;
    }

    /** @return list<string> */
    private function libelles(FiltreEtablissements $filtre): array
    {
        return array_keys($this->comptes($this->depot()->rechercher($filtre, 50)));
    }

    /**
     * @param list<array{etablissement: Etablissement, utilisateurs: int}> $lignes
     *
     * @return array<string, int>
     */
    private function comptes(array $lignes): array
    {
        $comptes = [];
        foreach ($lignes as $ligne) {
            $comptes[$ligne['etablissement']->getLibelle()] = $ligne['utilisateurs'];
        }

        return $comptes;
    }

    private function depot(): EtablissementRepository
    {
        return self::getContainer()->get(EtablissementRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
