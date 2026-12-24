<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Exception\DuplicationImpossibleException;
use App\Service\BilanDuplication;
use App\Service\DuplicationRepas;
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
 * Duplication d'un repas et d'une semaine (F3.8) : RG-12 (plats proposés avec plat du jour et suggestion, établissements,
 * non publié, date limite recalculée, aucune commande : D-5), RG-19 (plats suspendus et établissements désactivés
 * écartés et signalés : décision de F3.8).
 * Critères : jamais de doublon date + période + établissement (cases déjà remplies signalées et ignorées, établissement
 * par établissement : décision de F3.8) ; aucune commande copiée.
 */
final class DuplicationRepasTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-10 09:00', new \DateTimeZone('Europe/Paris')));
    }

    /** RG-12, D-5 : la copie d'un repas publié, avec des commandes, est un brouillon sans commande, à sa date limite. */
    public function testDupliquerUnRepas(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $diner = PeriodeFactory::new()->diner()->create(['delaiReservation' => 4]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $source = RepasFactory::new()->publie()
            ->avecPlats(PlatFactory::createOne(['libelle' => 'Blanquette']), PlatFactory::createOne(['libelle' => 'Riz']))
            ->pour($magnan)
            ->create(['date' => new \DateTimeImmutable('2026-12-15'), 'periode' => $dejeuner]);
        $riz = $source->getPlatsProposes()->last() ?: throw new \LogicException('Plat attendu.');
        $source->basculerSuggestion($riz);
        $this->entityManager()->flush();
        CommandeFactory::new()->validee()->avecPlats($riz)->create(['repas' => $source]);

        $bilan = $this->service()->dupliquer($source, new \DateTimeImmutable('2026-12-16'), $diner);
        $this->entityManager()->clear();
        $copie = $this->relire($bilan->copies[0]);

        self::assertNotSame($source->getId(), $copie->getId());
        self::assertSame('2026-12-16', $copie->getDate()?->format('Y-m-d'));
        self::assertSame($diner->getId(), $copie->getPeriode()?->getId());
        self::assertFalse($copie->isPublie(), 'RG-12 : non publiée.');
        self::assertSame('2026-12-16 15:00', $copie->getDateLimite()?->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'), 'RG-1 : 19 h − 4 h.');
        self::assertSame(['Blanquette', 'Riz'], array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $copie->getPlatsProposes()->toArray()));
        self::assertSame('Blanquette', $copie->getPlatDuJour()?->getPlat()->getLibelle(), 'Plat du jour copié.');
        self::assertTrue($copie->getPlatsProposes()->last() instanceof PlatRepas && $copie->getPlatsProposes()->last()->isSuggestionChef(), 'Suggestion copiée.');
        self::assertSame(['Magnan'], $copie->getEtablissements()->map(static fn ($e): string => $e->getLibelle())->getValues());
        self::assertSame(0, CommandeFactory::count(['repas' => $copie->getId()]), 'D-5 : aucune commande copiée.');
        self::assertSame(1, CommandeFactory::count(['repas' => $source->getId()]), 'Le repas source garde sa commande.');
        self::assertTrue($this->relire($source)->isPublie());
        self::assertSame([], $bilan->ignorees);
        self::assertSame([], $bilan->platsEcartes);
        self::assertSame([], $bilan->etablissementsEcartes);
    }

    /** RG-19 (décision de F3.8) : plats suspendus, de catégorie suspendue, et établissements désactivés écartés et signalés. */
    public function testLesPlatsSuspendusEtLesEtablissementsDesactivesNeSontPasCopies(): void
    {
        $actif = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $ferme = EtablissementFactory::new()->inactif()->create(['libelle' => 'Fermé']);
        $source = RepasFactory::new()
            ->avecPlats(
                PlatFactory::new()->inactif()->create(['libelle' => 'Hachis']),
                PlatFactory::createOne(['libelle' => 'Colin']),
                PlatFactory::createOne(['libelle' => 'Flan', 'categorie' => CategoriePlatFactory::new()->inactive()]),
            )
            ->pour($actif, $ferme)
            ->create(['date' => new \DateTimeImmutable('2026-12-15')]);

        $bilan = $this->service()->dupliquer($source, new \DateTimeImmutable('2026-12-22'), $source->getPeriode() ?? throw new \LogicException());
        $this->entityManager()->clear();
        $copie = $this->relire($bilan->copies[0]);

        self::assertSame(['Colin'], array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $copie->getPlatsProposes()->toArray()));
        self::assertNull($copie->getPlatDuJour(), 'Le plat du jour (Hachis) était suspendu.');
        self::assertSame(['Magnan'], $copie->getEtablissements()->map(static fn ($e): string => $e->getLibelle())->getValues());
        self::assertSame(['Hachis', 'Flan'], $bilan->platsEcartes);
        self::assertSame(['Fermé'], $bilan->etablissementsEcartes);
    }

    /** F3.9 (décision) : la copie reprend les plats du repas source, sans y ajouter les plats par défaut. */
    public function testLaCopieNAjoutePasLesPlatsParDefaut(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        PlatFactory::new()->parDefaut()->create(['libelle' => 'Fruit', 'categorie' => $categorie]);
        $source = RepasFactory::new()
            ->avecPlats(PlatFactory::createOne(['libelle' => 'Colin', 'categorie' => $categorie]))
            ->create(['date' => new \DateTimeImmutable('2026-12-15')]);

        $bilan = $this->service()->dupliquer($source, new \DateTimeImmutable('2026-12-22'), $source->getPeriode() ?? throw new \LogicException());
        $this->entityManager()->clear();

        self::assertSame(['Colin'], array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $this->relire($bilan->copies[0])->getPlatsProposes()->toArray()));
    }

    /** Unicité, date passée, période suspendue, aucun établissement actif : refus, rien n'est créé. */
    public function testUneDuplicationImpossibleEstRefusee(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $source = RepasFactory::new()->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2026-12-15'), 'periode' => $dejeuner]);
        RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-22'), 'periode' => $dejeuner]);
        $sansActif = RepasFactory::new()->pour(EtablissementFactory::new()->inactif()->create())->create(['date' => new \DateTimeImmutable('2026-12-15'), 'periode' => PeriodeFactory::new()->diner()]);

        $cas = [
            'repas.duplication.doublon' => [$source, '2026-12-22', $dejeuner, ['%etablissements%' => 'Nice', '%count%' => 1]],
            'repas.duplication.date_passee' => [$source, '2026-12-09', $dejeuner, []],
            'repas.duplication.periode_suspendue' => [$source, '2026-12-23', PeriodeFactory::new()->inactive()->create(), []],
            'repas.duplication.aucun_etablissement' => [$sansActif, '2026-12-23', $dejeuner, []],
        ];
        foreach ($cas as $cle => [$repas, $date, $periode, $parametres]) {
            try {
                $this->service()->dupliquer($repas, new \DateTimeImmutable($date), $periode);
                self::fail('Refus attendu : '.$cle);
            } catch (DuplicationImpossibleException $refus) {
                self::assertSame($cle, $refus->cleMessage);
                self::assertSame($parametres, $refus->parametres);
            }
        }
        self::assertSame(3, RepasFactory::count(), 'Rien n\'est créé.');

        $bilan = $this->service()->dupliquer($source, new \DateTimeImmutable('2026-12-10'), $dejeuner);
        self::assertSame('2026-12-10', $bilan->copies[0]->getDate()?->format('Y-m-d'), 'Aujourd\'hui est permis.');
    }

    /**
     * Critères de F3.8 : la semaine est copiée au même jour et pour la même période ; les cases déjà servies sont
     * signalées et ignorées (établissement par établissement), les jours passés aussi ; aucune commande copiée.
     */
    public function testDupliquerUneSemaine(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $diner = PeriodeFactory::new()->diner()->create();
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $plat = PlatFactory::createOne(['libelle' => 'Blanquette']);
        // Semaine source : du lundi 7 au dimanche 13 décembre 2026 (aujourd'hui : jeudi 10).
        $lundi = RepasFactory::new()->publie()->avecPlats($plat)->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2026-12-07'), 'periode' => $dejeuner]);
        CommandeFactory::new()->validee()->create(['repas' => $lundi]);
        RepasFactory::new()->avecPlats($plat)->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable('2026-12-08'), 'periode' => $diner]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-09'), 'periode' => $dejeuner]);
        // Semaine cible : déjà un repas pour Nice le lundi midi, et pour Magnan le mercredi midi.
        RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2026-12-14'), 'periode' => $dejeuner]);
        RepasFactory::new()->pour($magnan)->create(['date' => new \DateTimeImmutable('2026-12-16'), 'periode' => $dejeuner]);
        $avant = RepasFactory::count();

        $bilan = $this->service()->dupliquerSemaine(new \DateTimeImmutable('2026-12-07'), new \DateTimeImmutable('2026-12-14'));
        $this->entityManager()->clear();

        self::assertCount(2, $bilan->copies, 'Lundi midi pour Magnan, mardi soir pour les deux ; mercredi midi entièrement occupé.');
        self::assertSame($avant + 2, RepasFactory::count());
        [$copieLundi, $copieMardi] = array_map(fn (Repas $r): Repas => $this->relire($r), $bilan->copies);
        self::assertSame('2026-12-14', $copieLundi->getDate()?->format('Y-m-d'));
        self::assertSame(['Magnan'], $copieLundi->getEtablissements()->map(static fn ($e): string => $e->getLibelle())->getValues(), 'Nice, déjà servi, est ignoré.');
        self::assertFalse($copieLundi->isPublie(), 'RG-12.');
        self::assertSame('2026-12-13 12:00', $copieLundi->getDateLimite()?->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'), 'RG-1.');
        self::assertSame('Blanquette', $copieLundi->getPlatDuJour()?->getPlat()->getLibelle());
        self::assertSame(0, CommandeFactory::count(['repas' => $copieLundi->getId()]), 'D-5.');
        self::assertSame('2026-12-15', $copieMardi->getDate()?->format('Y-m-d'));
        self::assertSame($diner->getId(), $copieMardi->getPeriode()?->getId());
        self::assertCount(2, $copieMardi->getEtablissements());

        self::assertSame([
            ['2026-12-14', BilanDuplication::DEJA_SERVI, ['Nice']],
            ['2026-12-16', BilanDuplication::DEJA_SERVI, ['Magnan']],
        ], array_map(static fn (array $c): array => [$c['date']->format('Y-m-d'), $c['raison'], $c['etablissements']], $bilan->ignorees));
        self::assertSame(0, $this->entityManager()->getRepository(Commande::class)->count(['repas' => array_map(static fn (Repas $r): ?int => $r->getId(), $bilan->copies)]));
    }

    /** Jours passés de la semaine cible et périodes suspendues : ignorés et signalés ; semaine vide : rien. */
    public function testLesJoursPassesEtLesPeriodesSuspenduesSontIgnores(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create();
        $suspendue = PeriodeFactory::new()->inactive()->create(['libelle' => 'Goûter']);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-11-30'), 'periode' => $dejeuner]);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-04'), 'periode' => $dejeuner]);
        RepasFactory::createOne(['date' => new \DateTimeImmutable('2026-12-05'), 'periode' => $suspendue]);

        // Vers la semaine en cours (lundi 7 décembre ; aujourd'hui : jeudi 10).
        $bilan = $this->service()->dupliquerSemaine(new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-12-07'));

        self::assertCount(1, $bilan->copies, 'Seul le vendredi est copié.');
        self::assertSame('2026-12-11', $bilan->copies[0]->getDate()?->format('Y-m-d'));
        self::assertSame([
            ['2026-12-07', BilanDuplication::JOUR_PASSE],
            ['2026-12-12', BilanDuplication::PERIODE_SUSPENDUE],
        ], array_map(static fn (array $c): array => [$c['date']->format('Y-m-d'), $c['raison']], $bilan->ignorees));

        $vide = $this->service()->dupliquerSemaine(new \DateTimeImmutable('2027-01-04'), new \DateTimeImmutable('2027-01-11'));
        self::assertSame([[], []], [$vide->copies, $vide->ignorees]);
    }

    public function testLesSemainesDoiventEtreDesLundisDifferents(): void
    {
        foreach ([['2026-12-08', '2026-12-14'], ['2026-12-07', '2026-12-15'], ['2026-12-14', '2026-12-14']] as [$source, $cible]) {
            try {
                $this->service()->dupliquerSemaine(new \DateTimeImmutable($source), new \DateTimeImmutable($cible));
                self::fail('Refus attendu : '.$source.' → '.$cible);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * F3.10 : une plage est copiée jour pour jour, bornes incluses, même vers un autre jour de la semaine et par-dessus
     * un changement d'heure ; les cases déjà servies sont signalées et ignorées ; aucune commande copiée (RG-12, D-5).
     */
    public function testDupliquerUnePlage(): void
    {
        $dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne(['libelle' => 'Magnan']);
        $nice = EtablissementFactory::createOne(['libelle' => 'Nice']);
        $plat = PlatFactory::createOne(['libelle' => 'Blanquette']);
        foreach (['2027-02-28', '2027-03-01', '2027-03-15', '2027-03-20', '2027-03-21'] as $date) {
            $repas = RepasFactory::new()->publie()->avecPlats($plat)->pour($magnan, $nice)->create(['date' => new \DateTimeImmutable($date), 'periode' => $dejeuner]);
            CommandeFactory::new()->validee()->create(['repas' => $repas]);
        }
        // Cible, du 25 mars au 13 avril 2027 (heure d'été le 28 mars) : Nice déjà servi le 8 avril.
        RepasFactory::new()->pour($nice)->create(['date' => new \DateTimeImmutable('2027-04-08'), 'periode' => $dejeuner]);
        $commandes = CommandeFactory::count();

        $bilan = $this->service()->dupliquerPlage(new \DateTimeImmutable('2027-03-01'), new \DateTimeImmutable('2027-03-20'), new \DateTimeImmutable('2027-03-25'));
        $this->entityManager()->clear();
        $copies = array_map(fn (Repas $r): Repas => $this->relire($r), $bilan->copies);

        self::assertSame(['2027-03-25', '2027-04-08', '2027-04-13'], array_map(static fn (Repas $r): ?string => $r->getDate()?->format('Y-m-d'), $copies), 'Ni la veille ni le lendemain de la plage.');
        self::assertSame([2, 1, 2], array_map(static fn (Repas $r): int => $r->getEtablissements()->count(), $copies), 'Nice, déjà servi le 8 avril, est ignoré.');
        self::assertSame([['2027-04-08', BilanDuplication::DEJA_SERVI, ['Nice']]], array_map(static fn (array $c): array => [$c['date']->format('Y-m-d'), $c['raison'], $c['etablissements']], $bilan->ignorees));
        foreach ($copies as $copie) {
            self::assertFalse($copie->isPublie(), 'RG-12.');
            self::assertSame('Blanquette', $copie->getPlatDuJour()?->getPlat()->getLibelle());
        }
        self::assertSame('2027-04-12 12:00', $copies[2]->getDateLimite()?->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'), 'RG-1.');
        self::assertSame($commandes, CommandeFactory::count(), 'D-5.');
    }

    /** F3.10 : plage inversée ou qui chevauche la cible, refusée ; deux plages qui se touchent sont permises. */
    public function testLesPlagesDoiventEtreOrdonneesEtDisjointes(): void
    {
        foreach ([['2027-01-10', '2027-01-04', '2027-02-01'], ['2027-01-04', '2027-01-10', '2027-01-10'], ['2027-01-11', '2027-01-17', '2027-01-05']] as [$du, $au, $cible]) {
            try {
                $this->service()->dupliquerPlage(new \DateTimeImmutable($du), new \DateTimeImmutable($au), new \DateTimeImmutable($cible));
                self::fail('Refus attendu : '.$du.' - '.$au.' → '.$cible);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['2027-01-18', '2027-01-04'] as $cible) {
            self::assertSame([], $this->service()->dupliquerPlage(new \DateTimeImmutable('2027-01-11'), new \DateTimeImmutable('2027-01-17'), new \DateTimeImmutable($cible))->copies);
        }
    }

    private function relire(Repas $repas): Repas
    {
        return $this->entityManager()->find(Repas::class, $repas->getId()) ?? throw new \LogicException('Repas introuvable.');
    }

    private function service(): DuplicationRepas
    {
        return self::getContainer()->get(DuplicationRepas::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
