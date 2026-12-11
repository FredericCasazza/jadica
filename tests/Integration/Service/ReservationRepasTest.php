<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Exception\CompositionInvalideException;
use App\Exception\LimiteCategorieAtteinteException;
use App\Service\ReservationRepas;
use App\Tests\Factory\AllergeneFactory;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Composition d'un repas (F4.3), un mercredi à 9 h (heure de Paris), repas du jeudi 17 décembre 2026 (date limite :
 * mercredi à 12 h) : création du brouillon au premier plat (RG-6), limites (RG-7, décision 3), commande validée qui
 * reste complète (RG-8, décision 2), brouillon vidé supprimé (décision 4), suggestion du chef sans les allergènes du
 * profil (RG-20, décision 5), reprise d'une commande annulée (§8, décision 6), remarque, garde de la date limite (RG-9).
 */
final class ReservationRepasTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private Utilisateur $client;
    private Repas $repas;
    /** @var array<string, PlatRepas> plats proposés, par libellé */
    private array $proposes = [];

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));

        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne();
        $this->client = UtilisateurFactory::new()->client($magnan)->create(['allergenesASignaler' => AllergeneFactory::parCodes('gluten')]);
        $entrees = CategoriePlatFactory::new()->obligatoire()->limiteeA(2)->create(['libelle' => 'Entrées', 'position' => 1]);
        $plats = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plats', 'position' => 2]);
        $desserts = CategoriePlatFactory::createOne(['libelle' => 'Desserts', 'position' => 3]);
        $this->repas = RepasFactory::new()->publie()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Daube', 'categorie' => $plats]),
            PlatFactory::createOne(['libelle' => 'Gratin', 'categorie' => $plats]),
            PlatFactory::createOne(['libelle' => 'Soupe', 'categorie' => $entrees]),
            PlatFactory::createOne(['libelle' => 'Salade', 'categorie' => $entrees]),
            PlatFactory::createOne(['libelle' => 'Pâté', 'categorie' => $entrees]),
            PlatFactory::new()->avecAllergenes('gluten')->create(['libelle' => 'Tarte', 'categorie' => $desserts]),
            PlatFactory::createOne(['libelle' => 'Flan', 'categorie' => $desserts]),
        )->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-17'), 'periode' => $dejeuner]);
        foreach ($this->repas->getPlatsProposes() as $propose) {
            $this->proposes[$propose->getPlat()->getLibelle()] = $propose;
        }
    }

    public function testLePremierPlatChoisiCreeLeBrouillon(): void
    {
        $this->client->setEtablissement(EtablissementFactory::createOne(['libelle' => 'Nice']));
        $this->repas->ajouterEtablissement($this->client->getEtablissement() ?? self::fail());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $commande = $this->service()->choisir($this->client, $this->proposes['Soupe']);

        $commande = $this->recharger($commande);
        self::assertSame(StatutCommande::Brouillon, $commande->getStatut());
        self::assertSame('Nice', $commande->getEtablissement()->getLibelle(), 'RG-6 : l\'établissement du client à la création.');
        self::assertSame(['Soupe'], $this->libelles($commande));
        self::assertEquals(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')), $commande->getDateCreation());
    }

    public function testDansUneCategorieLimiteeAUnPlatLeChoixRemplaceLePrecedent(): void
    {
        $this->service()->choisir($this->client, $this->proposes['Daube']);
        $commande = $this->service()->choisir($this->client, $this->proposes['Gratin']);

        self::assertSame(['Gratin'], $this->libelles($this->recharger($commande)), 'Décision 3.');
    }

    public function testAuDelaDUneLimiteSuperieureLeChoixEstRefuse(): void
    {
        $this->service()->choisir($this->client, $this->proposes['Soupe']);
        $this->service()->choisir($this->client, $this->proposes['Salade']);

        try {
            $this->service()->choisir($this->client, $this->proposes['Pâté']);
            self::fail('RG-7 : la limite de deux entrées est atteinte.');
        } catch (LimiteCategorieAtteinteException $refus) {
            self::assertSame('Entrées', $refus->categorie->getLibelle());
        }

        self::assertSame(['Salade', 'Soupe'], $this->libelles($this->commande()), 'Rien n\'a changé.');
    }

    public function testChoisirUnPlatDejaChoisiNeChangeRien(): void
    {
        $this->service()->choisir($this->client, $this->proposes['Soupe']);
        $commande = $this->service()->choisir($this->client, $this->proposes['Soupe']);

        self::assertSame(['Soupe'], $this->libelles($this->recharger($commande)));
    }

    public function testRetirerLeDernierPlatDUnBrouillonLeSupprime(): void
    {
        $this->service()->choisir($this->client, $this->proposes['Soupe']);
        $this->service()->choisir($this->client, $this->proposes['Daube']);

        self::assertNotNull($this->service()->retirer($this->client, $this->proposes['Soupe']));
        self::assertSame(['Daube'], $this->libelles($this->commande()));

        self::assertNull($this->service()->retirerCategorie($this->client, $this->repas, $this->proposes['Daube']->getPlat()->getCategorie() ?? self::fail()), 'Décision 4.');
        self::assertNull($this->commandeOuNull(), 'Le brouillon vidé est supprimé.');
    }

    public function testRetirerSansCommandeEstRefuse(): void
    {
        $this->expectException(CompositionInvalideException::class);

        $this->service()->retirer($this->client, $this->proposes['Soupe']);
    }

    public function testUneCommandeValideeResteComplete(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Soupe'], $this->proposes['Daube'], $this->proposes['Flan'])->validee()->create(['utilisateur' => $this->client, 'repas' => $this->repas]);

        $commande = $this->service()->choisir($this->client, $this->proposes['Gratin']);
        self::assertSame(StatutCommande::Validee, $commande->getStatut(), 'Remplacer le seul plat d\'une catégorie obligatoire reste possible ; la commande reste validée (§8).');
        $this->service()->retirer($this->client, $this->proposes['Flan']);
        self::assertSame(['Gratin', 'Soupe'], $this->libelles($this->commande()), 'Une catégorie facultative peut être vidée.');

        foreach ([
            fn () => $this->service()->retirer($this->client, $this->proposes['Gratin']),
            fn () => $this->service()->retirerCategorie($this->client, $this->repas, $this->proposes['Soupe']->getPlat()->getCategorie() ?? self::fail()),
        ] as $changement) {
            try {
                $changement();
                self::fail('RG-8 : la catégorie obligatoire serait vide.');
            } catch (CompositionInvalideException $refus) {
                self::assertCount(1, $refus->manquements);
                self::assertStringContainsString('categorie_obligatoire', $refus->manquements[0]->getMessage());
            }
        }

        $commande = $this->commande();
        self::assertSame(['Gratin', 'Soupe'], $this->libelles($commande), 'Le refus ne modifie rien.');
        self::assertSame(StatutCommande::Validee, $commande->getStatut());
    }

    public function testChoisirDansUneCommandeAnnuleeLaReprend(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Soupe'], $this->proposes['Daube'])->annulee()->create(['utilisateur' => $this->client, 'repas' => $this->repas, 'remarque' => 'Sans sel']);

        $commande = $this->recharger($this->service()->choisir($this->client, $this->proposes['Gratin']));

        self::assertSame(StatutCommande::Brouillon, $commande->getStatut(), 'Décision 6 : transition « reprendre ».');
        self::assertSame(['Gratin'], $this->libelles($commande), 'Reprise vidée de ses plats (§8).');
        self::assertNull($commande->getDateAnnulation());
        self::assertSame('Sans sel', $commande->getRemarque());
    }

    public function testUneCommandeAnnuleeNeSeModifiePasSansEtreReprise(): void
    {
        CommandeFactory::new()->avecPlats($this->proposes['Soupe'])->annulee()->create(['utilisateur' => $this->client, 'repas' => $this->repas]);

        $this->expectException(CompositionInvalideException::class);

        $this->service()->enregistrerRemarque($this->client, $this->repas, 'Sans sel');
    }

    public function testLaSuggestionDuChefRemplaceLaSelectionSansLesAllergenesDuProfil(): void
    {
        $this->suggerer('Daube', 'Salade', 'Tarte');
        $this->service()->choisir($this->client, $this->proposes['Gratin']);
        $this->service()->choisir($this->client, $this->proposes['Flan']);

        $ecartes = $this->service()->appliquerSuggestion($this->client, $this->repas);

        self::assertSame(['Tarte'], array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $ecartes), 'RG-20 : la tarte contient du gluten.');
        self::assertSame(['Daube', 'Salade'], $this->libelles($this->commande()), 'Décision 5 : les desserts restent vides.');
    }

    public function testUneSuggestionToutEntiereEcarteeEstRefusee(): void
    {
        $this->suggerer('Tarte');

        try {
            $this->service()->appliquerSuggestion($this->client, $this->repas);
            self::fail('Aucun plat suggéré ne convient.');
        } catch (CompositionInvalideException $refus) {
            self::assertSame('composition.suggestion.inapplicable', $refus->manquements[0]->getMessage());
        }
        self::assertNull($this->commandeOuNull(), 'Aucune commande créée.');
    }

    public function testLaRemarque(): void
    {
        try {
            $this->service()->enregistrerRemarque($this->client, $this->repas, 'Sans sel');
            self::fail('Pas de remarque sans plat.');
        } catch (CompositionInvalideException $refus) {
            self::assertSame(['commande.composition.vide'], array_map(static fn (TranslatableMessage $m): string => $m->getMessage(), $refus->manquements));
        }

        $this->service()->choisir($this->client, $this->proposes['Soupe']);
        $this->service()->enregistrerRemarque($this->client, $this->repas, '  Sans sel  ');
        self::assertSame('Sans sel', $this->commande()->getRemarque());
        $this->service()->enregistrerRemarque($this->client, $this->repas, '');
        self::assertNull($this->commande()->getRemarque());
    }

    /** RG-9 : le workflow refuse aussi, en dernier recours, de modifier une commande après la date limite. */
    public function testApresLaDateLimiteLeWorkflowRefuse(): void
    {
        $this->service()->choisir($this->client, $this->proposes['Soupe']);
        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));

        $this->expectException(NotEnabledTransitionException::class);

        $this->service()->choisir($this->client, $this->proposes['Salade']);
    }

    private function service(): ReservationRepas
    {
        return self::getContainer()->get(ReservationRepas::class);
    }

    private function suggerer(string ...$libelles): void
    {
        foreach ($libelles as $libelle) {
            $this->proposes[$libelle]->setSuggestionChef(true);
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function commandeOuNull(): ?Commande
    {
        $entites = self::getContainer()->get(EntityManagerInterface::class);
        $entites->clear();
        $commande = $entites->getRepository(Commande::class)->findOneBy(['utilisateur' => $this->client->getId(), 'repas' => $this->repas->getId()]);
        $this->client = $entites->find(Utilisateur::class, $this->client->getId()) ?? self::fail();
        $this->repas = $entites->find(Repas::class, $this->repas->getId()) ?? self::fail();
        foreach ($this->repas->getPlatsProposes() as $propose) {
            $this->proposes[$propose->getPlat()->getLibelle()] = $propose;
        }

        return $commande;
    }

    private function commande(): Commande
    {
        return $this->commandeOuNull() ?? self::fail('La commande existe.');
    }

    private function recharger(Commande $commande): Commande
    {
        self::assertNotNull($commande->getId());

        return $this->commande();
    }

    /** @return list<string> les plats choisis, par ordre alphabétique */
    private function libelles(Commande $commande): array
    {
        $libelles = array_values(array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $commande->getPlatsChoisis()->toArray()));
        sort($libelles);

        return $libelles;
    }
}
