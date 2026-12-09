<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\EventSubscriber\WorkflowCommandeSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Cycle de vie d'une commande (§8) : chaque transition et chaque garde (RG-7, RG-8, RG-9). */
final class WorkflowCommandeTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string DATE_LIMITE = '2026-12-14 12:00:00';
    private const string AVANT_LA_LIMITE = '2026-12-14 11:59:59';

    private Repas $repas;
    private PlatRepas $blanquette;
    private CategoriePlat $plat;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-13 09:30:00'));
        $this->plat = (new CategoriePlat())->setLibelle('Plat')->setObligatoire(true)->setLimiteChoix(1);
        $this->repas = (new Repas())->setDateLimite(new \DateTimeImmutable(self::DATE_LIMITE));
        $this->blanquette = $this->repas->proposerPlat((new Plat())->setLibelle('Blanquette')->setCategorie($this->plat));
    }

    /** @return iterable<string, array{StatutCommande, list<string>}> */
    public static function transitionsParEtat(): iterable
    {
        yield 'brouillon' => [StatutCommande::Brouillon, ['valider', 'modifier', 'annuler']];
        yield 'validée' => [StatutCommande::Validee, ['modifier', 'annuler']];
        yield 'annulée' => [StatutCommande::Annulee, ['reprendre']];
    }

    /** @param list<string> $attendues */
    #[DataProvider('transitionsParEtat')]
    public function testAvantLaDateLimiteChaqueEtatOffreSesTransitions(StatutCommande $statut, array $attendues): void
    {
        $commande = $this->commandeComplete($statut);

        self::assertSame($attendues, $this->transitionsPossibles($commande));
    }

    /** @return iterable<string, array{StatutCommande, string, string}> */
    public static function transitionsApresLaLimite(): iterable
    {
        foreach (['à la seconde même' => self::DATE_LIMITE, 'après' => '2026-12-15 08:00:00'] as $moment => $maintenant) {
            yield "valider, $moment" => [StatutCommande::Brouillon, 'valider', $maintenant];
            yield "modifier un brouillon, $moment" => [StatutCommande::Brouillon, 'modifier', $maintenant];
            yield "modifier une commande validée, $moment" => [StatutCommande::Validee, 'modifier', $maintenant];
            yield "annuler un brouillon, $moment" => [StatutCommande::Brouillon, 'annuler', $maintenant];
            yield "annuler une commande validée, $moment" => [StatutCommande::Validee, 'annuler', $maintenant];
            yield "reprendre, $moment" => [StatutCommande::Annulee, 'reprendre', $maintenant];
        }
    }

    #[DataProvider('transitionsApresLaLimite')]
    public function testALaDateLimiteLaCommandeEstFigee(StatutCommande $statut, string $transition, string $maintenant): void
    {
        $commande = $this->commandeComplete($statut);
        self::assertTrue($this->workflow()->can($commande, $transition), 'Possible une seconde avant la limite.');

        self::mockTime(new \DateTimeImmutable($maintenant)); // RG-9

        $blocages = $this->workflow()->buildTransitionBlockerList($commande, $transition);
        self::assertSame(
            [[WorkflowCommandeSubscriber::CODE_DATE_LIMITE_ATTEINTE, 'La date limite de ce repas est passée : la commande ne peut plus être changée.']],
            $this->blocages($blocages),
        );

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->apply($commande, $transition);
    }

    public function testValiderExigeUneCompositionComplete(): void
    {
        $dessert = (new CategoriePlat())->setLibelle('Dessert')->setPosition(2)->setObligatoire(true);
        $this->repas->proposerPlat((new Plat())->setLibelle('Tarte')->setCategorie($dessert));
        $commande = $this->commande();

        // Vide (RG-8 : rien à préparer).
        self::assertSame(
            [[WorkflowCommandeSubscriber::CODE_COMPOSITION_INCOMPLETE, 'Choisissez au moins un plat.']],
            $this->blocages($this->workflow()->buildTransitionBlockerList($commande, 'valider')),
        );

        // Une catégorie obligatoire manque (RG-8) et une limite a été abaissée depuis le choix (RG-7).
        $commande->choisirPlat($this->blanquette)->choisirPlat($this->repas->proposerPlat((new Plat())->setLibelle('Colin')->setCategorie($this->plat->setLimiteChoix(2))));
        $this->plat->setLimiteChoix(1);
        self::assertSame([
            [WorkflowCommandeSubscriber::CODE_COMPOSITION_INCOMPLETE, 'La catégorie « Plat » est limitée à un plat.'],
            [WorkflowCommandeSubscriber::CODE_COMPOSITION_INCOMPLETE, 'Choisissez au moins un plat dans la catégorie « Dessert ».'],
        ], $this->blocages($this->workflow()->buildTransitionBlockerList($commande, 'valider')));
        self::assertFalse($this->workflow()->can($commande, 'valider'));

        // La composition n'empêche ni de modifier ni d'annuler un brouillon.
        self::assertSame(['modifier', 'annuler'], $this->transitionsPossibles($commande));
    }

    public function testUneLimiteDePlusieursPlatsEstAnnonceeAuPluriel(): void
    {
        $commande = $this->commandeComplete(StatutCommande::Brouillon);
        $commande->choisirPlat($this->repas->proposerPlat((new Plat())->setLibelle('Colin')->setCategorie($this->plat->setLimiteChoix(3))));
        $commande->choisirPlat($this->repas->proposerPlat((new Plat())->setLibelle('Quiche')->setCategorie($this->plat)));
        $this->plat->setLimiteChoix(2);

        self::assertSame(
            [[WorkflowCommandeSubscriber::CODE_COMPOSITION_INCOMPLETE, 'La catégorie « Plat » est limitée à 2 plats.']],
            $this->blocages($this->workflow()->buildTransitionBlockerList($commande, 'valider')),
        );
    }

    public function testValiderUnBrouillon(): void
    {
        $commande = $this->commandeComplete(StatutCommande::Brouillon);
        self::mockTime(new \DateTimeImmutable(self::AVANT_LA_LIMITE));

        $this->workflow()->apply($commande, 'valider');

        self::assertSame(StatutCommande::Validee, $commande->getStatut());
        self::assertSame(self::AVANT_LA_LIMITE, $commande->getDateValidation()?->format('Y-m-d H:i:s'));
        self::assertSame(self::AVANT_LA_LIMITE, $commande->getDateModification()?->format('Y-m-d H:i:s'));
    }

    /** @return iterable<string, array{StatutCommande}> */
    public static function etatsModifiables(): iterable
    {
        yield 'brouillon' => [StatutCommande::Brouillon];
        yield 'validée' => [StatutCommande::Validee];
    }

    #[DataProvider('etatsModifiables')]
    public function testModifierNeChangePasLEtat(StatutCommande $statut): void
    {
        $commande = $this->commandeComplete($statut);
        $dateValidation = $commande->getDateValidation();
        self::mockTime(new \DateTimeImmutable(self::AVANT_LA_LIMITE));

        $this->workflow()->apply($commande, 'modifier');

        self::assertSame($statut, $commande->getStatut()); // §8 : une commande validée modifiée reste validée
        self::assertSame(self::AVANT_LA_LIMITE, $commande->getDateModification()?->format('Y-m-d H:i:s'));
        self::assertSame($dateValidation, $commande->getDateValidation());
        self::assertSame([$this->blanquette], $commande->getPlatsChoisis()->getValues());
    }

    #[DataProvider('etatsModifiables')]
    public function testAnnuler(StatutCommande $statut): void
    {
        $commande = $this->commandeComplete($statut);
        self::mockTime(new \DateTimeImmutable(self::AVANT_LA_LIMITE));

        $this->workflow()->apply($commande, 'annuler');

        self::assertSame(StatutCommande::Annulee, $commande->getStatut());
        self::assertSame(self::AVANT_LA_LIMITE, $commande->getDateAnnulation()?->format('Y-m-d H:i:s'));
    }

    public function testReprendreUneCommandeAnnuleeLaRemetEnBrouillonVide(): void
    {
        $commande = $this->commandeComplete(StatutCommande::Validee);
        $this->workflow()->apply($commande, 'annuler');
        self::mockTime(new \DateTimeImmutable(self::AVANT_LA_LIMITE));

        $this->workflow()->apply($commande, 'reprendre');

        self::assertSame(StatutCommande::Brouillon, $commande->getStatut());
        self::assertCount(0, $commande->getPlatsChoisis());
        self::assertNull($commande->getDateValidation());
        self::assertNull($commande->getDateAnnulation());
        self::assertSame(self::AVANT_LA_LIMITE, $commande->getDateModification()?->format('Y-m-d H:i:s'));
        self::assertFalse($this->workflow()->can($commande, 'valider'), 'Vidée, elle doit être recomposée avant d\'être validée.');
    }

    /** @return iterable<string, array{StatutCommande, string}> */
    public static function transitionsInexistantes(): iterable
    {
        yield 'valider une commande validée' => [StatutCommande::Validee, 'valider'];
        yield 'valider une commande annulée' => [StatutCommande::Annulee, 'valider'];
        yield 'modifier une commande annulée' => [StatutCommande::Annulee, 'modifier'];
        yield 'annuler une commande annulée' => [StatutCommande::Annulee, 'annuler'];
        yield 'reprendre un brouillon' => [StatutCommande::Brouillon, 'reprendre'];
        yield 'reprendre une commande validée' => [StatutCommande::Validee, 'reprendre'];
    }

    #[DataProvider('transitionsInexistantes')]
    public function testUneTransitionHorsDuCycleEstImpossible(StatutCommande $statut, string $transition): void
    {
        $commande = $this->commandeComplete($statut);

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->apply($commande, $transition);
    }

    public function testChaqueStatutALibelle(): void
    {
        $traducteur = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame(
            ['Brouillon', 'Validée', 'Annulée'],
            array_map(static fn (StatutCommande $s): string => $s->trans($traducteur), StatutCommande::cases()),
        );
    }

    private function commande(): Commande
    {
        return new Commande((new Utilisateur())->setEtablissement(new Etablissement()), $this->repas);
    }

    /** Commande avec la blanquette, mise dans cet état comme l'aurait fait le workflow. */
    private function commandeComplete(StatutCommande $statut): Commande
    {
        $commande = $this->commande()->choisirPlat($this->blanquette);
        if (StatutCommande::Brouillon !== $statut) {
            $this->workflow()->apply($commande, 'valider');
        }
        if (StatutCommande::Annulee === $statut) {
            $this->workflow()->apply($commande, 'annuler');
        }
        self::assertSame($statut, $commande->getStatut());

        return $commande;
    }

    /** @return list<string> */
    private function transitionsPossibles(Commande $commande): array
    {
        return array_values(array_unique(array_map(
            static fn ($t): string => $t->getName(),
            $this->workflow()->getEnabledTransitions($commande),
        )));
    }

    /**
     * @param iterable<TransitionBlocker> $blocages
     *
     * @return list<array{string, string}>
     */
    private function blocages(iterable $blocages): array
    {
        $liste = [];
        foreach ($blocages as $blocage) {
            $liste[] = [(string) $blocage->getCode(), $blocage->getMessage()];
        }

        return $liste;
    }

    private function workflow(): WorkflowInterface
    {
        return self::getContainer()->get('state_machine.commande');
    }
}
