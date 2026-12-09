<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\Commande;
use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Security\Voter\CommandeVoter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** CommandeVoter : RG-9 (date limite) et RG-10 (propriétaire ; chefs et administrateurs consultent). */
final class CommandeVoterTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DecisionsTrait;

    private const array ATTRIBUTS = [CommandeVoter::VOIR, CommandeVoter::MODIFIER, CommandeVoter::VALIDER, CommandeVoter::ANNULER];

    private Etablissement $nice;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $this->nice = (new Etablissement())->setLibelle('Nice');
    }

    public function testSeulLeProprietaireAgitSurSaCommandeChefsEtAdministrateursLaConsultent(): void
    {
        $profils = self::profils($this->nice);
        $commande = $this->commande($this->repas());

        foreach ($profils as $nom => $utilisateur) {
            foreach (self::ATTRIBUTS as $attribut) {
                $attendu = CommandeVoter::VOIR === $attribut && \in_array($nom, ['chef', 'chef sans établissement', 'administrateur', 'administrateur sans établissement'], true);
                self::assertSame($attendu, $this->accorde($utilisateur, $attribut, $commande), \sprintf('%s pour le profil « %s », non propriétaire', $attribut, $nom));
            }
        }
    }

    public function testLeProprietaireAgitSurSonBrouillonAvantLaDateLimite(): void
    {
        $commande = $this->commande($this->repas());

        $this->verifier($commande, voir: true, modifier: true, valider: true, annuler: true);
    }

    public function testUneCommandeValideeSeModifieEtSAnnuleMaisNeSeValidePasDeuxFois(): void
    {
        $commande = $this->commande($this->repas(), StatutCommande::Validee);

        $this->verifier($commande, voir: true, modifier: true, valider: false, annuler: true);
    }

    public function testUneCommandeAnnuleeNeSeConsultePlusQuEnLecture(): void
    {
        // La reprise d'une commande annulée passe par REPAS_RESERVER (F4.3).
        $commande = $this->commande($this->repas(), StatutCommande::Annulee);

        $this->verifier($commande, voir: true, modifier: false, valider: false, annuler: false);
    }

    public function testUneCommandeEstFigeeDesLaDateLimite(): void
    {
        // RG-9, D-1, D-3 : la seconde d'avant, tout est permis ; à la seconde même, plus rien.
        $this->verifier($this->commande($this->repas('2026-12-09 10:00:01')), voir: true, modifier: true, valider: true, annuler: true);
        $this->verifier($this->commande($this->repas('2026-12-09 10:00:00')), voir: true, modifier: false, valider: false, annuler: false);
        $this->verifier($this->commande($this->repas('2026-12-09 10:00:00'), StatutCommande::Validee), voir: true, modifier: false, valider: false, annuler: false);
    }

    public function testUneCommandeDUnRepasDepublieSAnnuleSeulement(): void
    {
        $repas = $this->repas();
        $commande = $this->commande($repas);
        $repas->setPublie(false);

        $this->verifier($commande, voir: true, modifier: false, valider: false, annuler: true);
    }

    public function testUnClientQuiAChangeDEtablissementPeutSeulementAnnuler(): void
    {
        $commande = $this->commande($this->repas());
        $commande->getUtilisateur()->setEtablissement((new Etablissement())->setLibelle('Antibes'));

        $this->verifier($commande, voir: true, modifier: false, valider: false, annuler: true);
    }

    public function testUnProprietaireDesactiveNePeutPlusRien(): void
    {
        $commande = $this->commande($this->repas());
        $commande->getUtilisateur()->setActif(false);

        $this->verifier($commande, voir: false, modifier: false, valider: false, annuler: false);
    }

    public function testUnChefAgitSurSaPropreCommandeCommeUnClient(): void
    {
        $chef = (new Utilisateur())->setEmail('chef@exemple.fr')->setRoles([Utilisateur::ROLE_CHEF])->setEtablissement($this->nice);
        $commande = new Commande($chef, $this->repas());

        $this->verifier($commande, voir: true, modifier: true, valider: true, annuler: true);
    }

    public function testLesAttributsSansCommandeNeSontPasPrisEnCharge(): void
    {
        $client = $this->commande($this->repas())->getUtilisateur();

        self::assertFalse($this->accorde($client, CommandeVoter::VOIR));
        self::assertFalse($this->accorde($client, CommandeVoter::ANNULER, $this->repas()));
    }

    private function verifier(Commande $commande, bool $voir, bool $modifier, bool $valider, bool $annuler): void
    {
        $proprietaire = $commande->getUtilisateur();
        $attendus = [CommandeVoter::VOIR => $voir, CommandeVoter::MODIFIER => $modifier, CommandeVoter::VALIDER => $valider, CommandeVoter::ANNULER => $annuler];

        foreach ($attendus as $attribut => $attendu) {
            self::assertSame($attendu, $this->accorde($proprietaire, $attribut, $commande), $attribut.' pour le propriétaire');
        }
    }

    private function commande(Repas $repas, StatutCommande $statut = StatutCommande::Brouillon): Commande
    {
        $client = (new Utilisateur())->setEmail('client@exemple.fr')->setRoles([Utilisateur::ROLE_CLIENT])->setEtablissement($this->nice);
        $commande = new Commande($client, $repas);
        $commande->setStatut($statut);

        return $commande;
    }

    private function repas(string $dateLimite = '2026-12-10 10:00:00'): Repas
    {
        return (new Repas())
            ->setDate(new \DateTimeImmutable('2026-12-10'))
            ->setPeriode((new Periode())->setLibelle('Déjeuner'))
            ->ajouterEtablissement($this->nice)
            ->setDateLimite(new \DateTimeImmutable($dateLimite))
            ->setPublie(true);
    }
}
