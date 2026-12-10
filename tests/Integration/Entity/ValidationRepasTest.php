<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\Repas;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Contraintes de validation d'un repas (§6, RG-21). */
final class ValidationRepasTest extends KernelTestCase
{
    public function testUnRepasCompletEstValide(): void
    {
        self::assertSame([], $this->erreurs($this->repas()));
    }

    public function testLaDateLaPeriodeEtLaDateLimiteSontObligatoires(): void
    {
        self::assertSame(['date', 'periode', 'etablissements', 'dateLimite'], array_keys($this->erreurs(new Repas())));
    }

    public function testIlFautAuMoinsUnEtablissement(): void
    {
        $erreurs = $this->erreurs($this->repas()->setEtablissements([]));

        self::assertSame(['etablissements' => ['Choisissez au moins un établissement.']], $erreurs);
    }

    public function testDeuxPlatsDuJourSontRefuses(): void
    {
        $repas = $this->repas();
        $categorie = new CategoriePlat();
        // Contournement volontaire de Repas::designerPlatDuJour(), qui l'empêche (RG-21).
        $repas->proposerPlat((new Plat())->setLibelle('Blanquette')->setCategorie($categorie))->marquerPlatDuJour(true);
        $repas->proposerPlat((new Plat())->setLibelle('Colin')->setCategorie($categorie))->marquerPlatDuJour(true);

        self::assertSame(['platsProposes' => ['Un repas ne peut avoir qu\'un seul plat du jour.']], $this->erreurs($repas));
    }

    public function testUnSeulPlatDuJourEstAccepte(): void
    {
        $repas = $this->repas();
        $categorie = new CategoriePlat();
        $repas->designerPlatDuJour($repas->proposerPlat((new Plat())->setLibelle('Blanquette')->setCategorie($categorie)));
        $repas->proposerPlat((new Plat())->setLibelle('Colin')->setCategorie($categorie));

        self::assertSame([], $this->erreurs($repas));
    }

    /** F3.5 : suggestion du chef, un plat par catégorie au plus (contrôle de dernier recours). */
    public function testDeuxSuggestionsDansUneCategorieSontRefusees(): void
    {
        $repas = $this->repas();
        $plat = new CategoriePlat();
        $dessert = new CategoriePlat();
        // Contournement volontaire de Repas::basculerSuggestion(), qui l'empêche.
        $repas->proposerPlat((new Plat())->setLibelle('Blanquette')->setCategorie($plat))->setSuggestionChef(true);
        $repas->proposerPlat((new Plat())->setLibelle('Tarte')->setCategorie($dessert))->setSuggestionChef(true);
        self::assertSame([], $this->erreurs($repas), 'Une par catégorie : accepté.');

        $repas->proposerPlat((new Plat())->setLibelle('Colin')->setCategorie($plat))->setSuggestionChef(true);
        self::assertSame(['platsProposes' => ['La suggestion du chef compte au plus un plat par catégorie.']], $this->erreurs($repas));
    }

    private function repas(): Repas
    {
        return (new Repas())
            ->setDate(new \DateTimeImmutable('2026-12-15'))
            ->setPeriode((new Periode())->setLibelle('Déjeuner')->setHeureDebut(new \DateTimeImmutable('12:00')))
            ->setEtablissements([(new Etablissement())->setLibelle('Caserne de Nice')])
            ->setDateLimite(new \DateTimeImmutable('2026-12-14 12:00'));
    }

    /** @return array<string, list<string>> messages d'erreur, par propriété */
    private function erreurs(Repas $repas): array
    {
        $erreurs = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($repas) as $violation) {
            $erreurs[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $erreurs;
    }
}
