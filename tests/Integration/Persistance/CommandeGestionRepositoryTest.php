<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Form\Donnees\FiltreCommandes;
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
 * Liste des commandes de la gestion (F5.1) : semaine du lundi 14 décembre 2026, filtres (période, établissement de la
 * commande, statut), recherche (convive, numéro, plat), tri, pagination, compteurs par statut, sans N+1 ; détail.
 */
final class CommandeGestionRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Periode $dejeuner;
    private Periode $diner;
    private Etablissement $magnan;
    private Etablissement $cagnes;
    private Utilisateur $camille;
    private Utilisateur $bruno;
    private \DateTimeImmutable $lundi;

    protected function setUp(): void
    {
        $this->lundi = new \DateTimeImmutable('2026-12-14', new \DateTimeZone('Europe/Paris'));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $this->diner = PeriodeFactory::createOne(['libelle' => 'Dîner', 'heureDebut' => new \DateTimeImmutable('19:00'), 'position' => 2]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->cagnes = EtablissementFactory::createOne(['libelle' => 'Caserne Cagnes']);
        $this->camille = UtilisateurFactory::new()->client($this->magnan)->create(['prenom' => 'Camille', 'nom' => 'Martin']);
        $this->bruno = UtilisateurFactory::new()->client($this->cagnes)->create(['prenom' => 'Bruno', 'nom' => 'Alba']);
    }

    /** Seuls les repas de la semaine (lundi et dimanche compris) ; tri par repas (date, période), puis par convive. */
    public function testLaSemaineEtLOrdre(): void
    {
        $mardi = $this->repas('2026-12-15', $this->dejeuner);
        $mardiSoir = $this->repas('2026-12-15', $this->diner);
        $attendues = [
            $this->commande($this->camille, $this->repas('2026-12-14', $this->dejeuner)),
            $this->commande($this->bruno, $mardi),
            $this->commande($this->camille, $mardi),
            $this->commande($this->bruno, $mardiSoir),
            $this->commande($this->camille, $this->repas('2026-12-20', $this->diner)),
        ];
        $this->commande($this->camille, $this->repas('2026-12-13', $this->dejeuner));
        $this->commande($this->camille, $this->repas('2026-12-21', $this->dejeuner));

        self::assertSame($this->identifiants($attendues), $this->identifiants($this->depot()->rechercherPourLaGestion(new FiltreCommandes(), $this->lundi, 50)));
    }

    public function testLesFiltres(): void
    {
        $mardi = $this->repas('2026-12-15', $this->dejeuner);
        $validee = $this->commande($this->camille, $mardi, StatutCommande::Validee);
        $brouillon = $this->commande($this->bruno, $mardi);
        $annulee = $this->commande($this->camille, $this->repas('2026-12-16', $this->diner), StatutCommande::Annulee);

        self::assertSame($this->identifiants([$brouillon, $validee]), $this->trouver(periode: (string) $this->dejeuner->getId()));
        self::assertSame($this->identifiants([$annulee]), $this->trouver(periode: (string) $this->diner->getId()));
        self::assertSame($this->identifiants([$validee]), $this->trouver(statut: StatutCommande::Validee));

        // RG-6 : l'établissement de la commande, pas celui du convive aujourd'hui.
        $this->camille->setEtablissement($this->cagnes);
        $this->entityManager()->flush();
        self::assertSame($this->identifiants([$validee, $annulee]), $this->trouver(etablissement: (string) $this->magnan->getId()));
        self::assertSame($this->identifiants([$brouillon]), $this->trouver(etablissement: (string) $this->cagnes->getId()));

        $filtre = $this->filtre(etablissement: (string) $this->magnan->getId());
        $filtre->statut = StatutCommande::Annulee;
        self::assertSame(['brouillon' => 0, 'validee' => 1, 'annulee' => 1], $this->depot()->compterParStatutPourLaGestion($filtre, $this->lundi), 'Le statut ne filtre pas les compteurs.');
        self::assertSame(['brouillon' => 1, 'validee' => 1, 'annulee' => 1], $this->depot()->compterParStatutPourLaGestion(new FiltreCommandes(), $this->lundi));
        self::assertSame(['brouillon' => 0, 'validee' => 0, 'annulee' => 0], $this->depot()->compterParStatutPourLaGestion(new FiltreCommandes(), $this->lundi->modify('+7 days')));
    }

    /** Convive (« prénom nom » ou « nom prénom »), numéro, plat ; les plats de la commande trouvée sont tous chargés. */
    public function testLaRecherche(): void
    {
        $mardi = $this->repas('2026-12-15', $this->dejeuner);
        $deCamille = $this->commande($this->camille, $mardi);
        $deBruno = $this->commande($this->bruno, $mardi);

        foreach (['camille mar', 'Martin Camille', 'MARTIN'] as $texte) {
            self::assertSame($this->identifiants([$deCamille]), $this->trouver(recherche: $texte), $texte);
        }
        foreach ([(string) $deBruno->getId(), '#'.$deBruno->getId(), 'n° '.$deBruno->getId()] as $texte) {
            self::assertSame($this->identifiants([$deBruno]), $this->trouver(recherche: $texte), $texte);
        }
        self::assertSame([], $this->trouver(recherche: '%'), 'Caractères de LIKE échappés.');

        $gratin = $mardi->getPlatsProposes()->findFirst(static fn (int $cle, $propose): bool => str_starts_with((string) $propose->getPlat()->getLibelle(), 'Gratin'));
        $deBruno->retirerPlat($gratin ?? self::fail('Repas sans gratin.'));
        $this->entityManager()->flush();
        self::assertSame($this->identifiants([$deCamille]), $this->trouver(recherche: 'gratin'));
        $this->entityManager()->clear();
        $trouvees = $this->depot()->rechercherPourLaGestion($this->filtre(recherche: 'gratin'), $this->lundi, 50);
        self::assertCount(2, $trouvees[0]->getPlatsChoisis(), 'Tous les plats de la commande, pas seulement celui cherché.');
    }

    public function testLaPaginationEtLesAssociationsChargees(): void
    {
        $repas = $this->repas('2026-12-15', $this->dejeuner);
        $commandes = [$this->commande($this->bruno, $repas), $this->commande($this->camille, $repas)];
        foreach (['Alice', 'Zoé'] as $prenom) {
            $commandes[] = $this->commande(UtilisateurFactory::new()->client($this->magnan)->create(['prenom' => $prenom, 'nom' => 'Zola']), $repas);
        }
        $this->entityManager()->clear();

        $page = $this->depot()->rechercherPourLaGestion(new FiltreCommandes(), $this->lundi, 2, 2);
        self::assertSame($this->identifiants(\array_slice($commandes, 2)), $this->identifiants($page));
        foreach ($page as $commande) {
            $em = $this->entityManager();
            self::assertFalse($em->isUninitializedObject($commande->getUtilisateur()), 'Convive chargé (pas de N+1).');
            self::assertFalse($em->isUninitializedObject($commande->getEtablissement()), 'Établissement chargé.');
            self::assertFalse($em->isUninitializedObject($commande->getRepas()->getPeriode() ?? self::fail('Sans période.')), 'Période chargée.');
            foreach ([$commande->getPlatsChoisis(), $commande->getRepas()->getEtablissements()] as $collection) {
                self::assertInstanceOf(PersistentCollection::class, $collection);
                self::assertTrue($collection->isInitialized(), 'Collection chargée avec la liste.');
            }
            $choisi = $commande->getPlatsChoisis()->first() ?: self::fail('Sans plat.');
            self::assertFalse($em->isUninitializedObject($choisi->getPlat()->getCategorie() ?? self::fail('Sans catégorie.')), 'Catégorie chargée.');
        }
    }

    public function testLeDetailQuelQueSoitLeConvive(): void
    {
        $commande = $this->commande($this->bruno, $this->repas('2026-12-15', $this->dejeuner));
        $this->entityManager()->clear();

        $trouvee = $this->depot()->trouverPourLaGestion((int) $commande->getId()) ?? self::fail('Commande introuvable.');
        self::assertSame($commande->getId(), $trouvee->getId());
        self::assertFalse($this->entityManager()->isUninitializedObject($trouvee->getUtilisateur()), 'Convive chargé.');
        self::assertNull($this->depot()->trouverPourLaGestion(999999));
    }

    private function repas(string $date, Periode $periode): Repas
    {
        return RepasFactory::new()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Gratin '.$date.$periode->getLibelle(), 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 1])]),
            PlatFactory::createOne(['libelle' => 'Flan '.$date.$periode->getLibelle(), 'categorie' => CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 2])]),
        )->pour($this->magnan, $this->cagnes)->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode, 'publie' => true]);
    }

    private function commande(Utilisateur $utilisateur, Repas $repas, StatutCommande $statut = StatutCommande::Brouillon): Commande
    {
        $fabrique = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray());
        $fabrique = match ($statut) {
            StatutCommande::Validee => $fabrique->validee(),
            StatutCommande::Annulee => $fabrique->annulee(),
            StatutCommande::Brouillon => $fabrique,
        };

        return $fabrique->create(['utilisateur' => $utilisateur, 'repas' => $repas]);
    }

    private function filtre(?string $recherche = null, ?string $periode = null, ?string $etablissement = null, ?StatutCommande $statut = null): FiltreCommandes
    {
        $filtre = new FiltreCommandes();
        $filtre->recherche = $recherche;
        $filtre->periode = $periode;
        $filtre->etablissement = $etablissement;
        $filtre->statut = $statut;

        return $filtre;
    }

    /** @return list<int|null> */
    private function trouver(?string $recherche = null, ?string $periode = null, ?string $etablissement = null, ?StatutCommande $statut = null): array
    {
        return $this->identifiants($this->depot()->rechercherPourLaGestion($this->filtre($recherche, $periode, $etablissement, $statut), $this->lundi, 50));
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
