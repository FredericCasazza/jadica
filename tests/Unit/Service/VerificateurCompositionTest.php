<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Service\VerificateurComposition;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

/** RG-7, RG-8 : ce qui empêche de valider une commande. */
final class VerificateurCompositionTest extends TestCase
{
    private Repas $repas;
    private CategoriePlat $entree;
    private CategoriePlat $plat;
    private CategoriePlat $dessert;

    protected function setUp(): void
    {
        $this->repas = new Repas();
        $this->entree = (new CategoriePlat())->setLibelle('Entrée')->setPosition(1)->setLimiteChoix(1);
        $this->plat = (new CategoriePlat())->setLibelle('Plat')->setPosition(2)->setObligatoire(true)->setLimiteChoix(1);
        $this->dessert = (new CategoriePlat())->setLibelle('Dessert')->setPosition(3)->setObligatoire(true);
    }

    public function testUneCommandeCompleteNAAucunManquement(): void
    {
        $commande = $this->commande($this->proposer($this->plat), $this->proposer($this->dessert));
        $this->proposer($this->entree); // facultative : peut rester vide

        self::assertSame([], $this->cles($commande));
    }

    public function testUneCommandeVideEstRefusee(): void
    {
        $this->proposer($this->entree);

        self::assertSame([['commande.composition.vide', []]], $this->cles($this->commande()));
    }

    public function testChaqueCategorieObligatoireSansPlatEstSignaleeDansLOrdre(): void
    {
        // Proposés dans le désordre : les manquements suivent la position des catégories.
        $this->proposer($this->dessert);
        $this->proposer($this->plat);

        self::assertSame([
            ['commande.composition.categorie_obligatoire', ['%categorie%' => 'Plat']],
            ['commande.composition.categorie_obligatoire', ['%categorie%' => 'Dessert']],
        ], $this->cles($this->commande($this->proposer($this->entree))));
    }

    public function testUneCategorieObligatoireAbsenteDuRepasOuInactiveEstIgnoree(): void
    {
        $fromage = (new CategoriePlat())->setLibelle('Fromage')->setObligatoire(true)->setActif(false);
        $this->proposer($fromage);
        // La catégorie « Dessert », obligatoire, n'a aucun plat dans ce repas.

        self::assertSame([], $this->cles($this->commande($this->proposer($this->plat))));
    }

    public function testUneLimiteAbaisseeApresLeChoixEstSignalee(): void
    {
        $this->plat->setLimiteChoix(2);
        $commande = $this->commande($this->proposer($this->plat), $this->proposer($this->plat), $this->proposer($this->dessert));
        self::assertSame([], $this->cles($commande));

        $this->plat->setLimiteChoix(1);

        self::assertSame([['commande.composition.limite_depassee', ['%categorie%' => 'Plat', '%count%' => 1]]], $this->cles($commande));
    }

    private function proposer(CategoriePlat $categorie): PlatRepas
    {
        return $this->repas->proposerPlat((new Plat())->setLibelle('Plat')->setCategorie($categorie));
    }

    private function commande(PlatRepas ...$platsChoisis): Commande
    {
        $commande = new Commande((new Utilisateur())->setEtablissement(new Etablissement()), $this->repas);
        foreach ($platsChoisis as $platPropose) {
            $commande->choisirPlat($platPropose);
        }

        return $commande;
    }

    /** @return list<array{string, array<string, mixed>}> */
    private function cles(Commande $commande): array
    {
        return array_map(
            static fn (TranslatableMessage $m): array => [$m->getMessage(), $m->getParameters()],
            new VerificateurComposition()->verifier($commande),
        );
    }
}
