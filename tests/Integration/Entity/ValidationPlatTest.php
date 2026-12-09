<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Contraintes de validation d'un plat (§6). */
final class ValidationPlatTest extends KernelTestCase
{
    public function testUnPlatCompletEstValide(): void
    {
        $plat = $this->plat()->setLibelle(str_repeat('a', 255))->setCalories(0)->setProteines(0)->setGlucides(0)
            ->setLipides(0)->setSel('99.99')->setCouleurs(['#E58B3A', '#f7e3c6', '#6F8A3C']);

        self::assertSame([], $this->erreurs($plat));
        self::assertSame([], $this->erreurs($this->plat()->setSel('0')));
    }

    public function testLeLibelleEtLaCategorieSontObligatoires(): void
    {
        self::assertSame(['libelle', 'categorie'], array_keys($this->erreurs(new Plat())));
        self::assertSame(['libelle'], array_keys($this->erreurs($this->plat()->setLibelle(str_repeat('a', 256)))));
    }

    public function testLesValeursNutritionnellesNePeuventEtreNegatives(): void
    {
        $plat = $this->plat()->setCalories(-1)->setProteines(-1)->setGlucides(-1)->setLipides(-1)->setSel('-0.01');

        self::assertSame(['calories', 'proteines', 'glucides', 'lipides', 'sel'], array_keys($this->erreurs($plat)));
    }

    public function testLeSelEstUnNombreInferieurA100Grammes(): void
    {
        self::assertSame(['sel'], array_keys($this->erreurs($this->plat()->setSel('100'))));
        self::assertSame(['sel'], array_keys($this->erreurs($this->plat()->setSel('beaucoup'))));
    }

    public function testLesCouleursSontTroisCodesHexadecimaux(): void
    {
        self::assertSame(['couleurs'], array_keys($this->erreurs($this->plat()->setCouleurs(['#E58B3A', '#F7E3C6'])))); // @phpstan-ignore argument.type
        self::assertSame(['couleurs[1]'], array_keys($this->erreurs($this->plat()->setCouleurs(['#E58B3A', 'orange', '#6F8A3C']))));
        self::assertSame(['couleurs[2]'], array_keys($this->erreurs($this->plat()->setCouleurs(['#E58B3A', '#F7E3C6', '#6F8A3']))));
    }

    private function plat(): Plat
    {
        return (new Plat())->setLibelle('Blanquette de veau')->setCategorie((new CategoriePlat())->setLibelle('Plat'));
    }

    /** @return array<string, list<string>> messages d'erreur, par propriété */
    private function erreurs(Plat $plat): array
    {
        $erreurs = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($plat) as $violation) {
            $erreurs[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $erreurs;
    }
}
