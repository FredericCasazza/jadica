<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\CategoriePlat;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Tests\Factory\EtablissementFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Contraintes de validation des établissements, périodes et catégories (§6). */
final class ValidationReferentielsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testUnEtablissementValideNePresenteAucuneErreur(): void
    {
        self::assertSame([], $this->erreurs((new Etablissement())->setLibelle(str_repeat('a', 255))));
    }

    public function testLeLibelleDUnEtablissementEstObligatoireEtLimiteA255Caracteres(): void
    {
        self::assertSame(['libelle'], array_keys($this->erreurs((new Etablissement())->setLibelle('   '))));
        self::assertSame(['libelle'], array_keys($this->erreurs((new Etablissement())->setLibelle(str_repeat('a', 256)))));
    }

    public function testLeLibelleDUnEtablissementEstUnique(): void
    {
        EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);

        $erreurs = $this->erreurs((new Etablissement())->setLibelle('Caserne de Nice'));

        self::assertSame(['libelle' => ['Un établissement porte déjà ce libellé.']], $erreurs);
    }

    public function testLUniciteDuLibelleIgnoreLaCasse(): void
    {
        EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);

        self::assertArrayHasKey('libelle', $this->erreurs((new Etablissement())->setLibelle('CASERNE DE NICE')));
    }

    public function testUnEtablissementPeutGarderSonPropreLibelle(): void
    {
        $etablissement = EtablissementFactory::createOne(['libelle' => 'Caserne de Nice']);

        self::assertSame([], $this->erreurs($etablissement));
    }

    public function testUnePeriodeValideNePresenteAucuneErreur(): void
    {
        self::assertSame([], $this->erreurs($this->periode()));
        self::assertSame([], $this->erreurs($this->periode()->setLibelle(str_repeat('a', 25))->setDelaiReservation(0)->setPosition(0)));
    }

    public function testLesChampsDUnePeriodeSontControles(): void
    {
        self::assertSame(['libelle'], array_keys($this->erreurs($this->periode()->setLibelle(''))));
        self::assertSame(['libelle'], array_keys($this->erreurs($this->periode()->setLibelle(str_repeat('a', 26)))));
        self::assertSame(['heureDebut'], array_keys($this->erreurs((new Periode())->setLibelle('Déjeuner'))));
        self::assertSame(['delaiReservation'], array_keys($this->erreurs($this->periode()->setDelaiReservation(-1))));
        self::assertSame(['position'], array_keys($this->erreurs($this->periode()->setPosition(-1))));
    }

    public function testUneCategorieValideNePresenteAucuneErreur(): void
    {
        self::assertSame([], $this->erreurs((new CategoriePlat())->setLibelle(str_repeat('a', 35))));
    }

    public function testLesChampsDUneCategorieSontControles(): void
    {
        self::assertSame(['libelle'], array_keys($this->erreurs((new CategoriePlat())->setLibelle(''))));
        self::assertSame(['libelle'], array_keys($this->erreurs((new CategoriePlat())->setLibelle(str_repeat('a', 36)))));
        self::assertSame(['position'], array_keys($this->erreurs((new CategoriePlat())->setLibelle('Plat')->setPosition(-1))));
        self::assertSame(['limiteChoix'], array_keys($this->erreurs((new CategoriePlat())->setLibelle('Plat')->setLimiteChoix(-1))));
    }

    private function periode(): Periode
    {
        return (new Periode())->setLibelle('Déjeuner')->setHeureDebut(new \DateTimeImmutable('12:00'))->setDelaiReservation(48);
    }

    /**
     * Messages d'erreur, regroupés par propriété.
     *
     * @return array<string, list<string>>
     */
    private function erreurs(object $entite): array
    {
        $erreurs = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($entite) as $violation) {
            $erreurs[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $erreurs;
    }
}
