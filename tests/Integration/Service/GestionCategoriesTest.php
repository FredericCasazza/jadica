<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Exception\OrdreCategoriesPerimeException;
use App\Exception\PlatParDefautRefuseException;
use App\Form\Donnees\SaisieCategorie;
use App\Service\GestionCategories;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\PlatFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Gestion des catégories de plats (F3.3) : création, modification, réordonnancement, suspension et réactivation ; plats
 * par défaut (F3.9).
 */
final class GestionCategoriesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testCreerUneCategorieActive(): void
    {
        $saisie = SaisieCategorie::nouvelle(4);
        $saisie->libelle = ' Dessert ';
        $saisie->limiteChoix = 2;
        $saisie->obligatoire = true;

        $categorie = $this->relire($this->gestion()->creer($saisie));

        self::assertSame('Dessert', $categorie->getLibelle());
        self::assertSame(2, $categorie->getLimiteChoix());
        self::assertTrue($categorie->isObligatoire());
        self::assertSame(4, $categorie->getPosition());
        self::assertTrue($categorie->isActif());
    }

    public function testModifierUneCategorie(): void
    {
        $categorie = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plat', 'position' => 2]);
        $saisie = SaisieCategorie::depuis($categorie);
        self::assertSame($categorie->getId(), $saisie->id);
        self::assertSame(1, $saisie->limiteChoix);
        self::assertTrue($saisie->obligatoire);
        $saisie->libelle = 'Plat principal';
        $saisie->limiteChoix = CategoriePlat::SANS_LIMITE;
        $saisie->obligatoire = false;
        $saisie->position = 7;

        $this->gestion()->modifier($categorie, $saisie);

        $categorie = $this->relire($categorie);
        self::assertSame('Plat principal', $categorie->getLibelle());
        self::assertSame(CategoriePlat::SANS_LIMITE, $categorie->getLimiteChoix());
        self::assertFalse($categorie->isObligatoire());
        self::assertSame(7, $categorie->getPosition());
    }

    public function testUneSaisieIncompleteEstRefusee(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $saisie = SaisieCategorie::depuis($categorie);
        $saisie->limiteChoix = null;

        $this->expectException(\LogicException::class);
        $this->gestion()->modifier($categorie, $saisie);
    }

    public function testReordonnerRenumeroteToutesLesCategories(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 5]);
        $fromage = CategoriePlatFactory::new()->inactive()->create(['libelle' => 'Fromage', 'position' => 0]);
        $plat = CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 5]);

        $this->gestion()->reordonner([(int) $plat->getId(), (int) $entree->getId(), (int) $fromage->getId()]);

        self::assertSame(1, $this->relire($plat)->getPosition());
        self::assertSame(2, $this->relire($entree)->getPosition());
        self::assertSame(3, $this->relire($fromage)->getPosition(), 'Les inactives sont rangées aussi.');
    }

    public function testUnOrdreQuiNeContientPasExactementToutesLesCategoriesEstRefuse(): void
    {
        $entree = CategoriePlatFactory::createOne(['libelle' => 'Entrée', 'position' => 1]);
        $plat = CategoriePlatFactory::createOne(['libelle' => 'Plat', 'position' => 2]);
        $e = (int) $entree->getId();
        $p = (int) $plat->getId();

        $cas = [
            'catégorie manquante (créée entre-temps)' => [$p],
            'catégorie en double' => [$p, $p, $e],
            'catégorie inconnue' => [$p, $e, 999999],
            'liste vide' => [],
        ];
        foreach ($cas as $nom => $ordre) {
            try {
                $this->gestion()->reordonner($ordre);
                self::fail('Ordre accepté : '.$nom);
            } catch (OrdreCategoriesPerimeException) {
                self::assertSame(1, $this->relire($entree)->getPosition(), $nom);
                self::assertSame(2, $this->relire($plat)->getPosition(), $nom);
            }
        }
    }

    public function testDeplacerDUnePlace(): void
    {
        self::assertSame([2, 1, 3], GestionCategories::deplacer([1, 2, 3], 2, GestionCategories::MONTER));
        self::assertSame([1, 3, 2], GestionCategories::deplacer([1, 2, 3], 2, GestionCategories::DESCENDRE));
        self::assertSame([1, 2, 3], GestionCategories::deplacer([1, 2, 3], 1, GestionCategories::MONTER), 'Déjà en tête.');
        self::assertSame([1, 2, 3], GestionCategories::deplacer([1, 2, 3], 3, GestionCategories::DESCENDRE), 'Déjà en fin.');
        self::assertSame([1, 2, 3], GestionCategories::deplacer([1, 2, 3], 9, GestionCategories::MONTER), 'Absente de la liste.');
    }

    public function testSuspendreEtReactiverUneCategorie(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $plat = PlatFactory::createOne(['categorie' => $categorie]);

        $this->gestion()->changerStatut($categorie, false);
        $categorie = $this->relire($categorie);
        self::assertFalse($categorie->isActif());
        self::assertSame($categorie->getId(), self::getContainer()->get(EntityManagerInterface::class)->find(Plat::class, $plat->getId())?->getCategorie()?->getId(), 'Le plat garde sa catégorie.');

        $this->gestion()->changerStatut($categorie, true);
        self::assertTrue($this->relire($categorie)->isActif());
    }

    /** F3.9 : ajouter puis retirer un plat par défaut, sans effet sur le reste. */
    public function testAjouterEtRetirerUnPlatParDefaut(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $plat = PlatFactory::createOne(['categorie' => $categorie]);

        $this->gestion()->ajouterPlatParDefaut($categorie, $plat);
        self::assertTrue($this->relirePlat($plat)->isParDefaut());
        $plat = $this->relirePlat($plat);
        $this->gestion()->ajouterPlatParDefaut($plat->getCategorie() ?? throw new \LogicException(), $plat);
        self::assertTrue($this->relirePlat($plat)->isParDefaut(), 'Déjà par défaut : sans effet.');

        $plat = $this->relirePlat($plat);
        $this->gestion()->retirerPlatParDefaut($plat->getCategorie() ?? throw new \LogicException(), $plat);
        $plat = $this->relirePlat($plat);
        self::assertFalse($plat->isParDefaut());
        self::assertTrue($plat->isActif(), 'Le plat reste actif.');
    }

    /** F3.9 : un plat d'une autre catégorie, ou suspendu, est refusé ; rien ne change. */
    public function testUnPlatDUneAutreCategorieOuSuspenduEstRefuse(): void
    {
        $categorie = CategoriePlatFactory::createOne();
        $autre = PlatFactory::createOne();
        $suspendu = PlatFactory::new()->inactif()->create(['categorie' => $categorie]);
        $autreParDefaut = PlatFactory::new()->parDefaut()->create();

        foreach ([
            'autre catégorie' => [fn () => $this->gestion()->ajouterPlatParDefaut($categorie, $autre), 'categorie.par_defaut.autre_categorie'],
            'suspendu' => [fn () => $this->gestion()->ajouterPlatParDefaut($categorie, $suspendu), 'categorie.par_defaut.plat_suspendu'],
            'retrait d\'une autre catégorie' => [fn () => $this->gestion()->retirerPlatParDefaut($categorie, $autreParDefaut), 'categorie.par_defaut.autre_categorie'],
        ] as $cas => [$action, $cle]) {
            try {
                $action();
                self::fail('Refus attendu : '.$cas.'.');
            } catch (PlatParDefautRefuseException $refus) {
                self::assertSame($cle, $refus->cleMessage, $cas);
            }
        }

        self::assertFalse($this->relirePlat($autre)->isParDefaut());
        self::assertFalse($this->relirePlat($suspendu)->isParDefaut());
        self::assertTrue($this->relirePlat($autreParDefaut)->isParDefaut());
    }

    private function relirePlat(Plat $plat): Plat
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Plat::class, $plat->getId()) ?? throw new \LogicException('Plat introuvable.');
    }

    private function gestion(): GestionCategories
    {
        return self::getContainer()->get(GestionCategories::class);
    }

    private function relire(CategoriePlat $categorie): CategoriePlat
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $enBase = $entityManager->find(CategoriePlat::class, $categorie->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }
}
