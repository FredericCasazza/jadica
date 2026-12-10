<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Periode;
use PHPUnit\Framework\TestCase;

/** Valeurs par défaut et normalisation des établissements, périodes et catégories (§6). */
final class ReferentielsTest extends TestCase
{
    public function testUnEtablissementEstActifParDefaut(): void
    {
        $etablissement = new Etablissement();

        self::assertNull($etablissement->getId());
        self::assertSame('', $etablissement->getLibelle());
        self::assertTrue($etablissement->isActif());
    }

    public function testUnePeriodeEstActiveParDefautSansHeureNiDelai(): void
    {
        $periode = new Periode();

        self::assertNull($periode->getHeureDebut());
        self::assertSame(0, $periode->getDelaiReservation());
        self::assertSame(0, $periode->getPosition());
        self::assertTrue($periode->isActif());
    }

    public function testUneCategorieEstActiveFacultativeEtSansLimiteParDefaut(): void
    {
        $categorie = new CategoriePlat();

        self::assertSame(0, $categorie->getPosition());
        self::assertSame(CategoriePlat::SANS_LIMITE, $categorie->getLimiteChoix());
        self::assertSame(0, CategoriePlat::SANS_LIMITE);
        self::assertFalse($categorie->isObligatoire());
        self::assertTrue($categorie->isActif());
    }

    public function testLesLibellesSontDebarrassesDesEspacesAutour(): void
    {
        self::assertSame('Caserne de Nice', (new Etablissement())->setLibelle('  Caserne de Nice ')->getLibelle());
        self::assertSame('Dîner', (new Periode())->setLibelle("\tDîner ")->getLibelle());
        self::assertSame('Dessert', (new CategoriePlat())->setLibelle(' Dessert  ')->getLibelle());
    }

    public function testLesProprietesSontModifiables(): void
    {
        $heure = new \DateTimeImmutable('19:30');
        $periode = (new Periode())->setHeureDebut($heure)->setDelaiReservation(24)->setPosition(2)->setActif(false);
        $categorie = (new CategoriePlat())->setPosition(3)->setLimiteChoix(2)->setObligatoire(true)->setActif(false);

        self::assertSame($heure, $periode->getHeureDebut());
        self::assertSame(24, $periode->getDelaiReservation());
        self::assertSame(2, $periode->getPosition());
        self::assertFalse($periode->isActif());
        self::assertSame(3, $categorie->getPosition());
        self::assertSame(2, $categorie->getLimiteChoix());
        self::assertTrue($categorie->isObligatoire());
        self::assertFalse($categorie->isActif());
        self::assertFalse((new Etablissement())->setActif(false)->isActif());
    }

    /** RG-19 (F3.3) : l'ordre de la composition suit la position, puis l'ordre de création à position égale. */
    public function testLOrdreDesCategoriesSuitLaPositionPuisLaCreation(): void
    {
        $dessert = $this->categorie(1, 'Dessert', 3);
        $entree = $this->categorie(2, 'Entrée', 1);
        $plat = $this->categorie(3, 'Plat', 2);
        $fromage = $this->categorie(4, 'Fromage', 2);
        $categories = [$fromage, $dessert, $plat, $entree];

        usort($categories, CategoriePlat::comparerOrdre(...));

        self::assertSame(['Entrée', 'Plat', 'Fromage', 'Dessert'], array_map(static fn (CategoriePlat $c): string => $c->getLibelle(), $categories));
    }

    private function categorie(int $id, string $libelle, int $position): CategoriePlat
    {
        $categorie = (new CategoriePlat())->setLibelle($libelle)->setPosition($position);
        new \ReflectionProperty(CategoriePlat::class, 'id')->setValue($categorie, $id);

        return $categorie;
    }
}
