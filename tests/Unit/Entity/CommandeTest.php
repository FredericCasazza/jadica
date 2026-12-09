<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Exception\LimiteCategorieAtteinteException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CommandeTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testUneCommandeNaitEnBrouillonAvecLEtablissementDeLUtilisateur(): void
    {
        $nice = new Etablissement();
        $utilisateur = (new Utilisateur())->setEtablissement($nice);
        $repas = new Repas();

        $commande = new Commande($utilisateur, $repas);
        $utilisateur->setEtablissement(new Etablissement()); // RG-6 : copié à la création, puis indépendant

        self::assertSame(StatutCommande::Brouillon, $commande->getStatut());
        self::assertSame($nice, $commande->getEtablissement());
        self::assertSame($utilisateur, $commande->getUtilisateur());
        self::assertSame($repas, $commande->getRepas());
        self::assertNull($commande->getId());
        self::assertCount(0, $commande->getPlatsChoisis());
        self::assertNull($commande->getRemarque());
        self::assertNull($commande->getDateCreation());
        self::assertNull($commande->getDateValidation());
        self::assertNull($commande->getDateAnnulation());
    }

    public function testUnUtilisateurSansEtablissementNePeutPasCommander(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Commande(new Utilisateur(), new Repas());
    }

    public function testUnPlatChoisiEstAjouteUneSeuleFois(): void
    {
        $repas = new Repas();
        $blanquette = $repas->proposerPlat($this->plat(new CategoriePlat()));
        $commande = $this->commande($repas);

        $commande->choisirPlat($blanquette)->choisirPlat($blanquette);

        self::assertSame([$blanquette], $commande->getPlatsChoisis()->getValues());
    }

    public function testUnPlatDUnAutreRepasEstRefuse(): void
    {
        $autreRepas = new Repas();
        $platDUnAutreRepas = $autreRepas->proposerPlat($this->plat(new CategoriePlat()));

        $this->expectException(\InvalidArgumentException::class); // D-2
        $this->commande(new Repas())->choisirPlat($platDUnAutreRepas);
    }

    public function testLaLimiteDUneCategorieNePeutPasEtreDepassee(): void
    {
        $entree = (new CategoriePlat())->setLibelle('Entrée')->setLimiteChoix(2);
        $repas = new Repas();
        [$salade, $soupe, $terrine] = [$repas->proposerPlat($this->plat($entree)), $repas->proposerPlat($this->plat($entree)), $repas->proposerPlat($this->plat($entree))];
        $tarte = $repas->proposerPlat($this->plat(new CategoriePlat()));
        $commande = $this->commande($repas)->choisirPlat($salade)->choisirPlat($tarte)->choisirPlat($soupe);

        self::assertSame(2, $commande->compterPlatsDeCategorie($entree));

        try {
            $commande->choisirPlat($terrine); // RG-7, D-1
            self::fail('La limite de la catégorie devait être refusée.');
        } catch (LimiteCategorieAtteinteException $exception) {
            self::assertSame($entree, $exception->categorie);
            self::assertSame('La catégorie « Entrée » est limitée à 2 plat(s) par commande.', $exception->getMessage());
        }
        self::assertCount(3, $commande->getPlatsChoisis());

        // Un plat retiré libère une place.
        $commande->retirerPlat($salade)->choisirPlat($terrine);
        self::assertSame([$tarte, $soupe, $terrine], $commande->getPlatsChoisis()->getValues());
    }

    public function testUneCategorieSansLimiteAccepteTousSesPlats(): void
    {
        $dessert = (new CategoriePlat())->setLimiteChoix(CategoriePlat::SANS_LIMITE);
        $repas = new Repas();
        $commande = $this->commande($repas);

        for ($i = 0; $i < 5; ++$i) {
            $commande->choisirPlat($repas->proposerPlat($this->plat($dessert)));
        }

        self::assertSame(5, $commande->compterPlatsDeCategorie($dessert));
    }

    public function testUneCommandeAnnuleeDoitEtreRepriseAvantDeChoisirDesPlats(): void
    {
        $repas = new Repas();
        $commande = $this->commande($repas);
        $commande->setStatut(StatutCommande::Annulee);

        $this->expectException(\LogicException::class);
        $commande->choisirPlat($repas->proposerPlat($this->plat(new CategoriePlat())));
    }

    public function testLaRemarqueVideEstNulle(): void
    {
        $commande = $this->commande(new Repas());

        self::assertSame('Sans sel', $commande->setRemarque('  Sans sel ')->getRemarque());
        self::assertNull($commande->setRemarque('   ')->getRemarque());
        self::assertNull($commande->setRemarque(null)->getRemarque());
    }

    public function testChaqueEtapeEstDatee(): void
    {
        $repas = new Repas();
        $platPropose = $repas->proposerPlat($this->plat(new CategoriePlat()));
        $commande = $this->commande($repas)->choisirPlat($platPropose);
        $lundi = new \DateTimeImmutable('2026-12-14 10:00');
        $mardi = new \DateTimeImmutable('2026-12-15 10:00');
        $mercredi = new \DateTimeImmutable('2026-12-16 10:00');

        $commande->enregistrerValidation($lundi);
        self::assertSame($lundi, $commande->getDateValidation());
        self::assertSame($lundi, $commande->getDateModification());

        $commande->enregistrerModification($mardi);
        self::assertSame($mardi, $commande->getDateModification());
        self::assertSame($lundi, $commande->getDateValidation());

        $commande->enregistrerAnnulation($mercredi);
        self::assertSame($mercredi, $commande->getDateAnnulation());
        self::assertSame($mercredi, $commande->getDateModification());
    }

    public function testUneRepriseVideLaCommandeDeSesPlatsEtDeSesDates(): void
    {
        $repas = new Repas();
        $commande = $this->commande($repas)->choisirPlat($repas->proposerPlat($this->plat(new CategoriePlat())))->setRemarque('Sans sel');
        $commande->enregistrerValidation(new \DateTimeImmutable('2026-12-14 10:00'));
        $commande->enregistrerAnnulation(new \DateTimeImmutable('2026-12-15 10:00'));

        $commande->enregistrerReprise(new \DateTimeImmutable('2026-12-16 10:00'));

        self::assertCount(0, $commande->getPlatsChoisis());
        self::assertNull($commande->getDateValidation());
        self::assertNull($commande->getDateAnnulation());
        self::assertSame('2026-12-16 10:00', $commande->getDateModification()?->format('Y-m-d H:i'));
        self::assertSame('Sans sel', $commande->getRemarque());
    }

    public function testLesDatesDeCreationEtDeModificationSuiventLHorloge(): void
    {
        $horloge = self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        \assert($horloge instanceof MockClock);
        $commande = $this->commande(new Repas());

        $commande->horodaterCreation();
        $horloge->sleep(60);
        $commande->horodaterModification();

        self::assertSame('2026-12-09 10:00:00', $commande->getDateCreation()?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-09 10:01:00', $commande->getDateModification()?->format('Y-m-d H:i:s'));
    }

    private function commande(Repas $repas): Commande
    {
        return new Commande((new Utilisateur())->setEtablissement(new Etablissement()), $repas);
    }

    private function plat(CategoriePlat $categorie): Plat
    {
        return (new Plat())->setLibelle('Plat')->setCategorie($categorie);
    }
}
