<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Exception\RepasNonPubliableException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class RepasTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testUnRepasEstCreeNonPublie(): void
    {
        $repas = new Repas();

        self::assertFalse($repas->isPublie()); // RG-2
        self::assertNull($repas->getId());
        self::assertNull($repas->getDate());
        self::assertNull($repas->getPeriode());
        self::assertNull($repas->getDateLimite());
        self::assertCount(0, $repas->getEtablissements());
        self::assertCount(0, $repas->getPlatsProposes());
        self::assertNull($repas->getPlatDuJour());
        self::assertTrue($repas->setPublie(true)->isPublie());
    }

    public function testLaDateDuRepasNeGardeQueLeJour(): void
    {
        $repas = (new Repas())->setDate(new \DateTimeImmutable('2026-12-15 14:32:10'));

        self::assertSame('2026-12-15 00:00:00', $repas->getDate()?->format('Y-m-d H:i:s'));
    }

    public function testLaDateLimiteEstRameneeALHeureDeParis(): void
    {
        $repas = (new Repas())->setDateLimite(new \DateTimeImmutable('2026-07-13 10:00:00', new \DateTimeZone('UTC')));

        self::assertSame('2026-07-13 12:00:00 Europe/Paris', $repas->getDateLimite()?->format('Y-m-d H:i:s e'));
    }

    public function testLaDateLimiteEstAtteinteDesLInstantOuElleTombe(): void
    {
        $repas = (new Repas())->setDateLimite(new \DateTimeImmutable('2026-12-14 12:00:00'));

        self::assertFalse($repas->isDateLimiteAtteinte(new \DateTimeImmutable('2026-12-14 11:59:59'))); // RG-9
        self::assertTrue($repas->isDateLimiteAtteinte(new \DateTimeImmutable('2026-12-14 12:00:00')));
        self::assertTrue($repas->isDateLimiteAtteinte(new \DateTimeImmutable('2026-12-14 12:00:01')));
    }

    public function testUnRepasSansDateLimiteNePeutPasDireSiElleEstAtteinte(): void
    {
        $this->expectException(\LogicException::class);

        (new Repas())->isDateLimiteAtteinte(new \DateTimeImmutable());
    }

    public function testLesEtablissementsNeSontPasDoubles(): void
    {
        $nice = new Etablissement();
        $cannes = new Etablissement();

        $repas = (new Repas())->setEtablissements([$nice, $cannes, $nice]);

        self::assertSame([$nice, $cannes], $repas->getEtablissements()->getValues());
        self::assertSame([$cannes], $repas->setEtablissements([$cannes])->getEtablissements()->getValues());
    }

    public function testUnPlatProposeSeRangeApresLesPlatsDeSaCategorie(): void
    {
        $entree = new CategoriePlat();
        $dessert = new CategoriePlat();
        $repas = new Repas();

        $salade = $repas->proposerPlat($this->plat($entree));
        $tarte = $repas->proposerPlat($this->plat($dessert));
        $soupe = $repas->proposerPlat($this->plat($entree));
        $terrine = $repas->proposerPlat($this->plat($entree), 7);
        $oeufs = $repas->proposerPlat($this->plat($entree));

        self::assertSame([0, 0, 1, 7, 8], [$salade->getPosition(), $tarte->getPosition(), $soupe->getPosition(), $terrine->getPosition(), $oeufs->getPosition()]);
        self::assertSame($repas, $salade->getRepas());
        self::assertFalse($salade->isPlatDuJour());
        self::assertFalse($salade->isSuggestionChef());
        self::assertCount(5, $repas->getPlatsProposes());
    }

    public function testUnMemePlatNePeutEtreProposeDeuxFois(): void
    {
        $repas = new Repas();
        $plat = $this->plat(new CategoriePlat());
        $repas->proposerPlat($plat);

        $this->expectException(\InvalidArgumentException::class);
        $repas->proposerPlat($plat);
    }

    public function testUnPlatProposePeutEtreRetire(): void
    {
        $repas = new Repas();
        $platPropose = $repas->proposerPlat($this->plat(new CategoriePlat()));

        $repas->retirerPlatPropose($platPropose);

        self::assertCount(0, $repas->getPlatsProposes());
    }

    public function testDesignerUnPlatDuJourRetireLAncien(): void
    {
        $repas = new Repas();
        $categorie = new CategoriePlat();
        $premier = $repas->proposerPlat($this->plat($categorie));
        $second = $repas->proposerPlat($this->plat($categorie));

        $repas->designerPlatDuJour($premier);
        self::assertSame($premier, $repas->getPlatDuJour());

        $repas->designerPlatDuJour($second); // RG-21
        self::assertSame($second, $repas->getPlatDuJour());
        self::assertFalse($premier->isPlatDuJour());
        self::assertTrue($second->isPlatDuJour());

        $repas->designerPlatDuJour(null);
        self::assertNull($repas->getPlatDuJour());
        self::assertFalse($second->isPlatDuJour());
    }

    public function testLePlatDuJourDoitEtreProposeDansLeRepas(): void
    {
        $autreRepas = new Repas();
        $platDUnAutreRepas = $autreRepas->proposerPlat($this->plat(new CategoriePlat()));

        $this->expectException(\InvalidArgumentException::class);
        (new Repas())->designerPlatDuJour($platDUnAutreRepas);
    }

    public function testLesDatesDeCreationEtDeModificationSuiventLHorloge(): void
    {
        $horloge = self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        \assert($horloge instanceof MockClock);
        $repas = new Repas();

        $repas->horodaterCreation();
        $horloge->sleep(3600);
        $repas->horodaterModification();

        self::assertSame('2026-12-09 10:00:00', $repas->getDateCreation()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-09 11:00:00', $repas->getDateModification()?->format('Y-m-d H:i:s'));
    }

    public function testUnPlatProposeGardeSesProprietes(): void
    {
        $plat = $this->plat(new CategoriePlat());
        $platPropose = (new PlatRepas(new Repas(), $plat, 2))->setPosition(4)->setSuggestionChef(true);

        self::assertNull($platPropose->getId());
        self::assertSame($plat, $platPropose->getPlat());
        self::assertSame(4, $platPropose->getPosition());
        self::assertTrue($platPropose->isSuggestionChef());
    }

    /** F3.5 : monter et descendre un plat dans sa catégorie, sans toucher aux autres catégories ; bornes sans effet. */
    public function testUnPlatProposeSeDeplaceDansSaCategorie(): void
    {
        $entree = new CategoriePlat();
        $dessert = new CategoriePlat();
        $repas = new Repas();
        $salade = $repas->proposerPlat($this->plat($entree));
        $tarte = $repas->proposerPlat($this->plat($dessert));
        $soupe = $repas->proposerPlat($this->plat($entree), 5);
        $terrine = $repas->proposerPlat($this->plat($entree), 9);

        $repas->deplacerPlatPropose($terrine, true);
        self::assertSame([$salade, $terrine, $soupe], $repas->getPlatsProposesDeCategorie($entree));
        self::assertSame([0, 1, 2], [$salade->getPosition(), $terrine->getPosition(), $soupe->getPosition()], 'Catégorie renumérotée.');
        self::assertSame(0, $tarte->getPosition(), 'Autre catégorie intacte.');

        $repas->deplacerPlatPropose($salade, false);
        self::assertSame([$terrine, $salade, $soupe], $repas->getPlatsProposesDeCategorie($entree));

        $repas->deplacerPlatPropose($terrine, true);
        $repas->deplacerPlatPropose($soupe, false);
        self::assertSame([$terrine, $salade, $soupe], $repas->getPlatsProposesDeCategorie($entree), 'Sans effet en tête et en fin.');
        self::assertSame([$tarte], $repas->getPlatsProposesDeCategorie($dessert));
    }

    /** F3.5 : suggestion du chef, un plat par catégorie au plus ; un second clic la retire. */
    public function testLaSuggestionDuChefCompteUnPlatParCategorie(): void
    {
        $entree = new CategoriePlat();
        $dessert = new CategoriePlat();
        $repas = new Repas();
        $salade = $repas->proposerPlat($this->plat($entree));
        $soupe = $repas->proposerPlat($this->plat($entree));
        $tarte = $repas->proposerPlat($this->plat($dessert));

        $repas->basculerSuggestion($salade)->basculerSuggestion($tarte);
        self::assertSame([true, false, true], [$salade->isSuggestionChef(), $soupe->isSuggestionChef(), $tarte->isSuggestionChef()]);

        $repas->basculerSuggestion($soupe);
        self::assertSame([false, true, true], [$salade->isSuggestionChef(), $soupe->isSuggestionChef(), $tarte->isSuggestionChef()], 'La soupe remplace la salade ; le dessert reste.');

        $repas->basculerSuggestion($soupe);
        self::assertFalse($soupe->isSuggestionChef(), 'Second clic : plus de suggestion dans la catégorie.');
        self::assertTrue($tarte->isSuggestionChef());
    }

    /** @return iterable<string, array{string}> */
    public static function actionsSurUnPlatEtranger(): iterable
    {
        yield 'déplacer' => ['deplacer'];
        yield 'suggérer' => ['suggerer'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actionsSurUnPlatEtranger')]
    public function testUnPlatDUnAutreRepasEstRefuse(string $action): void
    {
        $autre = (new Repas())->proposerPlat($this->plat(new CategoriePlat()));

        $this->expectException(\InvalidArgumentException::class);
        'deplacer' === $action ? (new Repas())->deplacerPlatPropose($autre, true) : (new Repas())->basculerSuggestion($autre);
    }

    /** Critère de F3.5 : un repas sans plat ne peut pas être publié. */
    public function testUnRepasSansPlatNEstPasPubliable(): void
    {
        $repas = new Repas();
        self::assertFalse($repas->isPubliable());

        $salade = $repas->proposerPlat($this->plat(new CategoriePlat()));
        self::assertTrue($repas->isPubliable());

        $repas->retirerPlatPropose($salade);
        self::assertFalse($repas->isPubliable());
    }

    /** F3.6 : publier puis dépublier ; un repas sans plat n'est pas publié (critère de F3.5). */
    public function testPublierEtDepublier(): void
    {
        $repas = new Repas();
        try {
            $repas->publier();
            self::fail('Un repas sans plat ne se publie pas.');
        } catch (RepasNonPubliableException) {
            self::assertFalse($repas->isPublie());
        }

        $repas->proposerPlat($this->plat(new CategoriePlat()));
        self::assertTrue($repas->publier()->isPublie());
        self::assertTrue($repas->publier()->isPublie(), 'Publier deux fois ne change rien.');
        self::assertFalse($repas->depublier()->isPublie());
        self::assertFalse($repas->depublier()->isPublie());
    }

    /** Début du repas : sa date à l'heure de début de la période, heure de Paris (borne de la date limite, F3.5). */
    public function testLeDebutDuRepasEstSaDateALHeureDeLaPeriode(): void
    {
        $periode = (new Periode())->setHeureDebut(new \DateTimeImmutable('1970-01-01 19:30', new \DateTimeZone('UTC')));
        $repas = (new Repas())->setDate(new \DateTimeImmutable('2026-07-14 08:00'))->setPeriode($periode);

        self::assertSame('2026-07-14 19:30 Europe/Paris', $repas->getDebut()->format('Y-m-d H:i e'));
    }

    public function testUnRepasIncompletNAPasDeDebut(): void
    {
        $this->expectException(\LogicException::class);
        (new Repas())->setDate(new \DateTimeImmutable('2026-07-14'))->getDebut();
    }

    /** F3.7 : un repas est passé dès le lendemain de sa date, à l'heure de Paris ; le jour même, il ne l'est pas. */
    public function testUnRepasEstPasseDesLeLendemainALHeureDeParis(): void
    {
        $repas = (new Repas())->setDate(new \DateTimeImmutable('2026-12-10'));

        self::assertFalse($repas->isPasse(new \DateTimeImmutable('2026-12-09 23:59', new \DateTimeZone('Europe/Paris'))));
        self::assertFalse($repas->isPasse(new \DateTimeImmutable('2026-12-10 23:59', new \DateTimeZone('Europe/Paris'))));
        self::assertTrue($repas->isPasse(new \DateTimeImmutable('2026-12-11 00:00', new \DateTimeZone('Europe/Paris'))));
        self::assertTrue($repas->isPasse(new \DateTimeImmutable('2026-12-10 23:30', new \DateTimeZone('UTC'))), '0 h 30 le 11 à Paris.');
        self::assertFalse($repas->isPasse(new \DateTimeImmutable('2026-12-10 22:30', new \DateTimeZone('UTC'))), '23 h 30 le 10 à Paris.');

        $this->expectException(\LogicException::class);
        (new Repas())->isPasse(new \DateTimeImmutable());
    }

    /**
     * RG-12 (F3.8) : la copie reprend les plats proposés (ordre, plat du jour, suggestion du chef) et les établissements
     * donnés, vers une autre date et une autre période ; elle n'est pas publiée, sans date limite ni commande ; le
     * repas source est intact. Les plats que le filtre écarte ne sont pas copiés.
     */
    public function testUnRepasSeCopieVersUneAutreDate(): void
    {
        $entree = new CategoriePlat();
        $plat = new CategoriePlat();
        $source = (new Repas())->setDate(new \DateTimeImmutable('2026-12-15'))->setPeriode(new Periode())->setPublie(true);
        $salade = $source->proposerPlat($this->plat($entree)->setLibelle('Salade'));
        $soupe = $source->proposerPlat($this->plat($entree)->setLibelle('Soupe'));
        $blanquette = $source->proposerPlat($this->plat($plat)->setLibelle('Blanquette'));
        $source->deplacerPlatPropose($soupe, true)->designerPlatDuJour($blanquette)->basculerSuggestion($salade);
        $diner = new Periode();
        $magnan = new Etablissement();

        $copie = $source->copier(new \DateTimeImmutable('2026-12-22'), $diner, [$magnan]);

        self::assertNotSame($source, $copie);
        self::assertSame('2026-12-22', $copie->getDate()?->format('Y-m-d'));
        self::assertSame($diner, $copie->getPeriode());
        self::assertSame([$magnan], $copie->getEtablissements()->toArray());
        self::assertFalse($copie->isPublie(), 'RG-2, RG-12 : non publiée.');
        self::assertNull($copie->getDateLimite(), 'À calculer par le service (RG-1).');
        self::assertSame(['Soupe', 'Salade'], array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $copie->getPlatsProposesDeCategorie($entree)), 'Ordre conservé.');
        self::assertSame('Blanquette', $copie->getPlatDuJour()?->getPlat()->getLibelle());
        $suggeres = $copie->getPlatsProposes()->filter(static fn (PlatRepas $p): bool => $p->isSuggestionChef());
        self::assertSame(['Salade'], array_values($suggeres->map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle())->toArray()));
        foreach ($copie->getPlatsProposes() as $propose) {
            self::assertSame($copie, $propose->getRepas(), 'Nouveaux plats proposés, liés à la copie.');
            self::assertFalse($source->getPlatsProposes()->contains($propose));
        }
        self::assertCount(3, $source->getPlatsProposes());
        self::assertSame($blanquette, $source->getPlatDuJour());

        $filtree = $source->copier(new \DateTimeImmutable('2026-12-29'), $diner, [$magnan], static fn (Plat $p): bool => 'Blanquette' !== $p->getLibelle());
        self::assertCount(2, $filtree->getPlatsProposes());
        self::assertNull($filtree->getPlatDuJour(), 'Plat du jour écarté : la copie n\'en a pas.');
    }

    private function plat(CategoriePlat $categorie): Plat
    {
        return (new Plat())->setLibelle('Plat')->setCategorie($categorie);
    }
}
