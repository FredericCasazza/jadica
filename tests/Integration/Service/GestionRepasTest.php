<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\CategoriePlat;
use App\Entity\Repas;
use App\Exception\DepublicationNonConfirmeeException;
use App\Exception\PlatNonProposableException;
use App\Exception\RepasNonPubliableException;
use App\Form\Donnees\SaisieRepas;
use App\Service\GestionRepas;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Création et composition d'un repas (F3.5) : RG-1 (date limite calculée, saisie à la main, recalculée), RG-2 (créé
 * non publié), RG-21 (un plat du jour), RG-19 (catégories et plats actifs), suggestion du chef, ordre.
 */
final class GestionRepasTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    /** RG-1, RG-2. */
    public function testCreerUnRepasNonPublieAvecSaDateLimiteCalculee(): void
    {
        $saisie = new SaisieRepas();
        $saisie->date = new \DateTimeImmutable('2026-12-15 17:45');
        $saisie->periode = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $saisie->etablissements = [EtablissementFactory::createOne(), EtablissementFactory::createOne()];

        $repas = $this->service()->creer($saisie);
        $this->entityManager()->clear();
        $enBase = $this->entityManager()->find(Repas::class, $repas->getId());

        self::assertNotNull($enBase);
        self::assertFalse($enBase->isPublie(), 'RG-2.');
        self::assertSame('2026-12-15', $enBase->getDate()?->format('Y-m-d'));
        self::assertSame('2026-12-14 12:00', $enBase->getDateLimite()?->format('Y-m-d H:i'), 'RG-1 : veille à midi.');
        self::assertCount(2, $enBase->getEtablissements());
        self::assertCount(0, $enBase->getPlatsProposes());
    }

    public function testUneSaisieIncompleteEstUneErreurDeProgrammation(): void
    {
        $this->expectException(\LogicException::class);
        $this->service()->creer(new SaisieRepas());
    }

    public function testProposerUnPlatLeRangeApresCeuxDeSaCategorie(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['categorie' => $categorie]))->create();
        $colin = PlatFactory::createOne(['categorie' => $categorie]);

        $propose = $this->service()->proposer($repas, $colin);

        self::assertNotNull($propose->getId(), 'Enregistré.');
        self::assertSame(1, $propose->getPosition());
        self::assertFalse($propose->isPlatDuJour());
    }

    /** RG-19 et unicité (repas, plat) : refusés sans rien enregistrer. */
    public function testUnPlatSuspenduDUneCategorieSuspendueOuDejaProposeEstRefuse(): void
    {
        $deja = PlatFactory::createOne();
        $repas = RepasFactory::new()->avecPlats($deja)->create();
        $cas = [
            'plat suspendu' => [PlatFactory::new()->inactif()->create(), 'repas.composition.plat_non_proposable'],
            'catégorie suspendue' => [PlatFactory::createOne(['categorie' => CategoriePlatFactory::new()->inactive()->create()]), 'repas.composition.plat_non_proposable'],
            'déjà proposé' => [$deja, 'repas.composition.plat_deja_propose'],
        ];

        foreach ($cas as $nom => [$plat, $cle]) {
            try {
                $this->service()->proposer($repas, $plat);
                self::fail($nom.' : refusé.');
            } catch (PlatNonProposableException $refus) {
                self::assertSame($cle, $refus->cleMessage, $nom);
            }
        }
        $this->entityManager()->clear();
        self::assertCount(1, $this->relire($repas)->getPlatsProposes());
    }

    public function testRetirerDeplacerEtDesignerLesPlats(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette', 'categorie' => $categorie]), PlatFactory::createOne(['libelle' => 'Colin', 'categorie' => $categorie]), PlatFactory::createOne(['libelle' => 'Tarte']))->create();
        [$blanquette, $colin] = $repas->getPlatsProposes()->toArray();

        $this->service()->deplacer($repas, $colin, true);
        $this->service()->basculerPlatDuJour($repas, $colin);
        $this->service()->basculerSuggestion($repas, $blanquette);
        $this->entityManager()->clear();
        $relu = $this->relire($repas);

        self::assertSame(['Colin', 'Blanquette'], array_map(static fn ($p): string => $p->getPlat()->getLibelle(), $relu->getPlatsProposesDeCategorie($this->entityManager()->find(CategoriePlat::class, $categorie->getId()))));
        self::assertSame('Colin', $relu->getPlatDuJour()?->getPlat()->getLibelle(), 'RG-21 : la blanquette ne l\'est plus.');
        self::assertCount(1, $relu->getPlatsProposes()->filter(static fn ($p): bool => $p->isPlatDuJour()));
        $suggere = $relu->getPlatsProposes()->filter(static fn ($p): bool => $p->isSuggestionChef());
        self::assertSame(['Blanquette'], array_values(array_map(static fn ($p): string => $p->getPlat()->getLibelle(), $suggere->toArray())));

        $this->service()->basculerPlatDuJour($relu, $relu->getPlatDuJour());
        $this->service()->retirer($relu, $relu->getPlatsProposes()->filter(static fn ($p): bool => 'Tarte' === $p->getPlat()->getLibelle())->first() ?: throw new \LogicException());
        $this->entityManager()->clear();
        $relu = $this->relire($repas);
        self::assertNull($relu->getPlatDuJour(), 'Second clic : plus de plat du jour.');
        self::assertCount(2, $relu->getPlatsProposes(), 'Tarte retirée.');
        self::assertSame(1, PlatFactory::count(['libelle' => 'Tarte']), 'La fiche plat reste.');
    }

    /** RG-1 : date limite saisie à la main, puis remise à sa valeur calculée. */
    public function testModifierPuisRecalculerLaDateLimite(): void
    {
        $repas = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-15'), 'periode' => PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 12])]);

        $this->service()->modifierDateLimite($repas, new \DateTimeImmutable('2026-12-14 09:00:00', new \DateTimeZone('UTC')));
        $this->entityManager()->clear();
        self::assertSame('2026-12-14 10:00', $this->relire($repas)->getDateLimite()?->format('Y-m-d H:i'), 'Ramenée à l\'heure de Paris.');

        $relu = $this->relire($repas);
        self::assertSame('2026-12-15 00:00', $this->service()->dateLimiteCalculee($relu)->format('Y-m-d H:i'));
        $this->service()->recalculerDateLimite($relu);
        $this->entityManager()->clear();
        self::assertSame('2026-12-15 00:00', $this->relire($repas)->getDateLimite()?->format('Y-m-d H:i'));
    }

    /** RG-19 : catégories actives dans l'ordre de la composition, plus les suspendues qui ont encore des plats. */
    public function testLaCompositionSuitLOrdreDesCategories(): void
    {
        $dessert = CategoriePlatFactory::createOne(['libelle' => 'Dessert', 'position' => 3]);
        CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $gouter = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Goûter', 'position' => 2]);
        CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 2]);
        $repas = RepasFactory::new()->avecPlats(
            PlatFactory::createOne(['libelle' => 'Tarte', 'categorie' => $dessert]),
            PlatFactory::createOne(['libelle' => 'Brioche', 'categorie' => $gouter]),
        )->create();
        $this->entityManager()->clear();

        $composition = $this->service()->composition($this->relire($repas));

        self::assertSame(['Entrée', 'Goûter', 'Dessert'], array_map(static fn (array $g): string => $g['categorie']->getLibelle(), $composition), 'Fromage, suspendu et vide, n\'y est pas.');
        self::assertSame([0, 1, 1], array_map(static fn (array $g): int => \count($g['plats']), $composition));
    }

    /** F3.6 : publier un repas ; sans plat, il reste en brouillon. */
    public function testPublierUnRepas(): void
    {
        $vide = RepasFactory::createOne();
        $complet = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();

        $this->service()->publier($complet);
        try {
            $this->service()->publier($vide);
            self::fail('Un repas sans plat ne se publie pas.');
        } catch (RepasNonPubliableException) {
        }
        $this->entityManager()->clear();

        self::assertTrue($this->relire($complet)->isPublie());
        self::assertFalse($this->relire($vide)->isPublie());
    }

    /**
     * F3.6 : dépublier un repas sans commande en cours se fait d'emblée ; avec des commandes (brouillon ou validée),
     * il faut confirmer. Les commandes annulées ne comptent pas ; les commandes sont conservées.
     */
    public function testDepublierUnRepasAvecDesCommandesDemandeUneConfirmation(): void
    {
        $sansCommande = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->create();
        $avecAnnulee = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->create();
        CommandeFactory::new()->annulee()->create(['repas' => $avecAnnulee]);
        $commande = RepasFactory::new()->publie()->avecPlats(PlatFactory::createOne())->create();
        CommandeFactory::new()->validee()->create(['repas' => $commande]);
        CommandeFactory::new()->validee()->create(['repas' => $commande]);
        CommandeFactory::createOne(['repas' => $commande]);
        CommandeFactory::new()->annulee()->create(['repas' => $commande]);

        self::assertSame(['validees' => 2, 'brouillons' => 1], $this->service()->compterCommandesEnCours($commande));
        self::assertSame(['validees' => 0, 'brouillons' => 0], $this->service()->compterCommandesEnCours($sansCommande));

        $this->service()->depublier($sansCommande, false);
        $this->service()->depublier($avecAnnulee, false);
        try {
            $this->service()->depublier($commande, false);
            self::fail('Confirmation exigée.');
        } catch (DepublicationNonConfirmeeException $refus) {
            self::assertSame(3, $refus->commandes);
        }
        $this->entityManager()->clear();
        self::assertFalse($this->relire($sansCommande)->isPublie());
        self::assertFalse($this->relire($avecAnnulee)->isPublie());
        self::assertTrue($this->relire($commande)->isPublie(), 'Non confirmé : toujours publié.');

        $this->service()->depublier($this->relire($commande), true);
        $this->entityManager()->clear();
        self::assertFalse($this->relire($commande)->isPublie());
        self::assertSame(4, CommandeFactory::count(['repas' => $commande->getId()]), 'Commandes conservées.');
    }

    /**
     * F3.6 : « Publier la semaine » publie les repas non publiés du lundi au dimanche qui ont des plats, y compris ceux
     * dont la date limite est passée ; ceux sans plat restent en brouillon et sont signalés.
     */
    public function testPublierUneSemaine(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-10 09:00', new \DateTimeZone('Europe/Paris')));
        $plat = PlatFactory::createOne();
        $lundi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-14')]);
        $dimanche = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-20')]);
        $sansPlat = RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-16')]);
        $dejaPublie = RepasFactory::new()->publie()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-17')]);
        $semaineAvant = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-13')]);
        $semaineApres = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-21')]);
        $clos = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-15'), 'dateLimite' => new \DateTimeImmutable('2020-01-01 10:00')]);
        $this->entityManager()->clear();

        $bilan = $this->service()->publierSemaine(new \DateTimeImmutable('2026-12-14'));

        self::assertEqualsCanonicalizing([$lundi->getId(), $clos->getId(), $dimanche->getId()], array_map(static fn (Repas $r): ?int => $r->getId(), $bilan->publies));
        self::assertSame([$sansPlat->getId()], array_map(static fn (Repas $r): ?int => $r->getId(), $bilan->sansPlat));
        $this->entityManager()->clear();
        foreach ([$lundi, $dimanche, $clos, $dejaPublie] as $publie) {
            self::assertTrue($this->relire($publie)->isPublie());
        }
        foreach ([$sansPlat, $semaineAvant, $semaineApres] as $brouillon) {
            self::assertFalse($this->relire($brouillon)->isPublie());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->service()->publierSemaine(new \DateTimeImmutable('2026-12-15'));
    }

    /**
     * Revue de F3.6 : dans la semaine en cours, les repas des jours déjà passés (absents de la liste) ne sont pas
     * publiés ; ceux d'aujourd'hui le sont, même si leur date limite est passée. Une semaine passée ne publie rien.
     */
    public function testPublierLaSemaineEnCoursLaisseLesJoursPasses(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 23:30', new \DateTimeZone('Europe/Paris')));
        $plat = PlatFactory::createOne();
        $lundi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-14')]);
        $mardi = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-15')]);
        $aujourdhui = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-16'), 'dateLimite' => new \DateTimeImmutable('2026-12-16 00:00')]);
        $dimanche = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-20')]);
        $semainePassee = RepasFactory::new()->avecPlats($plat)->create(['date' => new \DateTimeImmutable('2026-12-08')]);
        $this->entityManager()->clear();

        $bilan = $this->service()->publierSemaine(new \DateTimeImmutable('2026-12-14'));

        self::assertEqualsCanonicalizing([$aujourdhui->getId(), $dimanche->getId()], array_map(static fn (Repas $r): ?int => $r->getId(), $bilan->publies));
        self::assertSame([], $bilan->sansPlat);
        self::assertSame([], $this->service()->publierSemaine(new \DateTimeImmutable('2026-12-07'))->publies);
        $this->entityManager()->clear();
        foreach ([$lundi, $mardi, $semainePassee] as $brouillon) {
            self::assertFalse($this->relire($brouillon)->isPublie());
        }
    }

    private function relire(Repas $repas): Repas
    {
        return $this->entityManager()->find(Repas::class, $repas->getId()) ?? throw new \LogicException('Repas introuvable.');
    }

    private function service(): GestionRepas
    {
        return self::getContainer()->get(GestionRepas::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
