<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\EtatCommande;
use App\Enum\OngletCommandes;
use App\Service\MesCommandes;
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
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * « Mes commandes » (F4.5), un mercredi 16 décembre 2026 à 9 h (heure de Paris), déjeuners à 12 h avec 24 h de délai :
 * répartition par onglet, compteurs, repas servis, regroupement par semaine, état (RG-11), menu retiré, pagination,
 * commandes d'autrui exclues (RG-10), détail et historique.
 */
final class MesCommandesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private Utilisateur $client;
    private Etablissement $magnan;
    private Periode $dejeuner;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));
        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $this->magnan = EtablissementFactory::createOne(['libelle' => 'Caserne Magnan']);
        $this->client = UtilisateurFactory::new()->client($this->magnan)->create();
    }

    public function testLesCommandesSontRangeesParOngletEtParSemaine(): void
    {
        $jeudi = $this->commande('2026-12-17', 'validee');
        $aujourdhui = $this->commande('2026-12-16', 'brouillon');
        $depublie = $this->commande('2026-12-18', 'validee', publie: false);
        $hier = $this->commande('2026-12-15', 'validee');
        $lundi = $this->commande('2026-12-14', 'brouillon');
        $novembre = $this->commande('2026-11-10', 'validee');
        $annulee = $this->commande('2026-12-21', 'annulee');
        CommandeFactory::new()->validee()->create(['utilisateur' => UtilisateurFactory::new()->client($this->magnan), 'repas' => $jeudi->getRepas()]);

        $aVenir = $this->service()->construire($this->client, OngletCommandes::AVenir);

        self::assertSame(['a-venir' => 3, 'passees' => 3, 'annulees' => 1], $aVenir['compteurs'], 'RG-10 : la commande d\'un autre client ne compte pas.');
        self::assertSame(1, $aVenir['servis'], 'Validées et commencées depuis trois semaines : ni le brouillon de lundi, ni novembre.');
        self::assertCount(1, $aVenir['semaines']);
        self::assertSame('2026-12-14', $aVenir['semaines'][0]['lundi']->format('Y-m-d'));
        $lignes = $aVenir['semaines'][0]['commandes'];
        self::assertSame([$aujourdhui->getId(), $jeudi->getId(), $depublie->getId()], array_map(static fn (array $l): ?int => $l['commande']->getId(), $lignes), 'Dans l\'ordre des repas.');
        self::assertSame(EtatCommande::NonValideeATemps, $lignes[0]['etat'], 'RG-11 : date limite atteinte, repas pas encore commencé.');
        self::assertSame(EtatCommande::Validee, $lignes[1]['etat']);
        self::assertFalse($lignes[1]['menuRetire']);
        self::assertTrue($lignes[2]['menuRetire'], 'Repas dépublié (décision de F4.5).');
        self::assertSame(['Daube 17', 'Flan 17'], array_map(static fn ($p): string => $p->getPlat()->getLibelle(), $lignes[1]['plats']), 'Plats dans l\'ordre des catégories.');

        $passees = $this->service()->construire($this->client, OngletCommandes::Passees);
        self::assertSame(['2026-12-14', '2026-11-09'], array_map(static fn (array $s): string => $s['lundi']->format('Y-m-d'), $passees['semaines']), 'Du plus récent au plus ancien.');
        self::assertSame([$hier->getId(), $lundi->getId()], array_map(static fn (array $l): ?int => $l['commande']->getId(), $passees['semaines'][0]['commandes']));
        self::assertSame(EtatCommande::NonValideeATemps, $passees['semaines'][0]['commandes'][1]['etat'], 'Brouillon jamais validé : pas servi.');
        self::assertSame($novembre->getId(), $passees['semaines'][1]['commandes'][0]['commande']->getId());

        $annulees = $this->service()->construire($this->client, OngletCommandes::Annulees);
        self::assertSame($annulee->getId(), $annulees['semaines'][0]['commandes'][0]['commande']->getId());
        self::assertSame(EtatCommande::Annulee, $annulees['semaines'][0]['commandes'][0]['etat']);
    }

    /** Un repas commence à l'heure de début de sa période : à 12 h pile, il passe dans « Passées ». */
    public function testUnRepasQuiCommencePasseDansLesCommandesPassees(): void
    {
        $this->commande('2026-12-16', 'validee');
        self::mockTime(new \DateTimeImmutable('2026-12-16 11:59', new \DateTimeZone('Europe/Paris')));
        self::assertSame(['a-venir' => 1, 'passees' => 0, 'annulees' => 0], $this->service()->construire($this->client, OngletCommandes::AVenir)['compteurs']);

        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));
        $passees = $this->service()->construire($this->client, OngletCommandes::Passees);

        self::assertSame(['a-venir' => 0, 'passees' => 1, 'annulees' => 0], $passees['compteurs']);
        self::assertSame(1, $passees['servis']);
        self::assertCount(1, $passees['semaines']);
    }

    public function testLesCommandesRetireesALEtablissementOuDUnePeriodeSuspendueSontSignalees(): void
    {
        $retire = $this->commande('2026-12-17', 'validee', etablissement: EtablissementFactory::createOne());
        $suspendue = $this->commande('2026-12-18', 'validee', periode: PeriodeFactory::new()->diner()->inactive()->create());

        $lignes = $this->service()->construire($this->client, OngletCommandes::AVenir)['semaines'][0]['commandes'];

        self::assertSame([$retire->getId(), $suspendue->getId()], array_map(static fn (array $l): ?int => $l['commande']->getId(), $lignes));
        self::assertTrue($lignes[0]['menuRetire'], 'Repas retiré à l\'établissement de la commande.');
        self::assertTrue($lignes[1]['menuRetire'], 'Période suspendue (RG-19).');
    }

    /** Critère : pagination des commandes passées (20 par page), sans requête N+1. */
    public function testLesCommandesPasseesSontPaginees(): void
    {
        $date = new \DateTimeImmutable('2026-12-15');
        for ($i = 0; $i < MesCommandes::PAR_PAGE + 2; ++$i) {
            $this->commande($date->modify("-$i days")->format('Y-m-d'), 'validee');
        }

        $entites = self::getContainer()->get(EntityManagerInterface::class);
        $entites->clear();
        $premiere = $this->service()->construire($this->client, OngletCommandes::Passees);
        foreach (array_merge(...array_column($premiere['semaines'], 'commandes')) as $ligne) {
            $repas = $ligne['commande']->getRepas();
            self::assertFalse($entites->isUninitializedObject($repas->getPeriode()));
            foreach ([$repas->getEtablissements(), $ligne['commande']->getPlatsChoisis()] as $collection) {
                self::assertInstanceOf(PersistentCollection::class, $collection);
                self::assertTrue($collection->isInitialized(), 'Établissements du repas et plats choisis chargés avec la page.');
            }
            foreach ($ligne['plats'] as $propose) {
                self::assertFalse($entites->isUninitializedObject($propose->getPlat()->getCategorie()));
            }
        }
        $seconde = $this->service()->construire($this->client, OngletCommandes::Passees, 2);
        $auDela = $this->service()->construire($this->client, OngletCommandes::Passees, 9);
        $avant = $this->service()->construire($this->client, OngletCommandes::Passees, -3);

        self::assertSame(2, $premiere['pages']);
        self::assertCount(MesCommandes::PAR_PAGE, array_merge(...array_column($premiere['semaines'], 'commandes')));
        $dernieres = array_merge(...array_column($seconde['semaines'], 'commandes'));
        self::assertSame(['2026-11-25', '2026-11-24'], array_map(static fn (array $l): string => $l['commande']->getRepas()->getDate()?->format('Y-m-d') ?? '', $dernieres), 'Les deux plus anciennes.');
        self::assertSame(2, $auDela['page'], 'Au-delà de la dernière page : la dernière.');
        self::assertSame(1, $avant['page']);
    }

    public function testLeDetailDUneCommande(): void
    {
        $commande = $this->commande('2026-12-17', 'validee', ['remarque' => 'Sans sel']);

        $detail = $this->service()->detail($this->client, (int) $commande->getId()) ?? self::fail('Détail introuvable.');

        self::assertSame(EtatCommande::Validee, $detail['etat']);
        self::assertSame(['Plats', 'Desserts'], array_map(static fn (array $g): ?string => $g['categorie']?->getLibelle(), $detail['categories']));
        self::assertSame('Daube 17', $detail['categories'][0]['plats'][0]->getPlat()->getLibelle());
        self::assertSame('2026-12-16 12:00', $detail['modifiableJusquau']?->format('Y-m-d H:i'), 'RG-9 : jusqu\'à la date limite.');
        self::assertSame(['creation', 'validation'], array_column($detail['historique'], 'evenement'));

        self::assertNull($this->service()->detail(UtilisateurFactory::new()->client($this->magnan)->create(), (int) $commande->getId()), 'RG-10 : la commande d\'un autre.');
        self::assertNull($this->service()->detail($this->client, 999999), 'Commande inexistante.');
        $close = $this->commande('2026-12-16', 'validee');
        $detailClos = $this->service()->detail($this->client, (int) $close->getId()) ?? self::fail('Détail introuvable.');
        self::assertNull($detailClos['modifiableJusquau'], 'Date limite atteinte : plus modifiable.');
    }

    /** La dernière modification n'est montrée que si elle suit les autres dates d'au moins une minute (précision affichée). */
    public function testLHistoriqueDesDates(): void
    {
        $repas = RepasFactory::new()->create(['date' => new \DateTimeImmutable('2026-12-20'), 'periode' => $this->dejeuner]);
        self::mockTime(new \DateTimeImmutable('2026-12-10 08:00:10', new \DateTimeZone('Europe/Paris')));
        $commande = new Commande($this->client, $repas);
        $commande->horodaterCreation();
        self::assertSame(['creation'], array_column(MesCommandes::historique($commande), 'evenement'), 'Commande créée : rien d\'autre.');

        $commande->enregistrerValidation(new \DateTimeImmutable('2026-12-10 08:00:40', new \DateTimeZone('Europe/Paris')));
        self::assertSame(['creation', 'validation'], array_column(MesCommandes::historique($commande), 'evenement'), 'Validée dans la même minute.');

        $commande->enregistrerModification(new \DateTimeImmutable('2026-12-11 10:15', new \DateTimeZone('Europe/Paris')));
        $historique = MesCommandes::historique($commande);
        self::assertSame(['creation', 'validation', 'modification'], array_column($historique, 'evenement'));
        self::assertSame('2026-12-11 10:15', $historique[2]['date']->format('Y-m-d H:i'));

        $commande->enregistrerAnnulation(new \DateTimeImmutable('2026-12-12 09:00', new \DateTimeZone('Europe/Paris')));
        self::assertSame(['creation', 'validation', 'annulation'], array_column(MesCommandes::historique($commande), 'evenement'), 'L\'annulation date aussi la modification.');
    }

    /**
     * Commande du client pour un nouveau repas de ce jour (publié pour Magnan, sauf indication), avec un plat et un dessert.
     *
     * @param 'brouillon'|'validee'|'annulee' $statut
     * @param array<string, mixed>            $attributs
     */
    private function commande(string $date, string $statut, array $attributs = [], bool $publie = true, ?Etablissement $etablissement = null, ?Periode $periode = null): Commande
    {
        $plats = CategoriePlatFactory::findOrCreate(['libelle' => 'Plats', 'position' => 1]);
        $desserts = CategoriePlatFactory::findOrCreate(['libelle' => 'Desserts', 'position' => 2]);
        $jour = (new \DateTimeImmutable($date))->format('j');
        $repas = RepasFactory::new()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Flan '.$jour, 'categorie' => $desserts]),
            PlatFactory::createOne(['libelle' => 'Daube '.$jour, 'categorie' => $plats]),
        )->pour($etablissement ?? $this->magnan)->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode ?? $this->dejeuner, 'publie' => $publie]);
        $fabrique = CommandeFactory::new()->avecPlats(...$repas->getPlatsProposes()->toArray());
        $fabrique = match ($statut) {
            'validee' => $fabrique->validee(),
            'annulee' => $fabrique->annulee(),
            'brouillon' => $fabrique,
        };

        return $fabrique->create(['utilisateur' => $this->client, 'repas' => $repas] + $attributs);
    }

    private function service(): MesCommandes
    {
        return self::getContainer()->get(MesCommandes::class);
    }
}
