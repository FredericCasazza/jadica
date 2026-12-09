<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Security\Voter\RepasVoter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** RepasVoter : client validé (REPAS_CONSULTER) et RG-3 (REPAS_RESERVER). */
final class RepasVoterTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DecisionsTrait;

    private const string MAINTENANT = '2026-12-09 10:00:00';

    private Etablissement $nice;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable(self::MAINTENANT));
        $this->nice = (new Etablissement())->setLibelle('Nice');
    }

    public function testSeulsLesClientsValidesConsultentEtReserventUnRepasDeLeurEtablissement(): void
    {
        $clientsValides = ['client', 'chef', 'administrateur'];
        $repas = $this->repas(publie: true, dateLimite: '2026-12-10 10:00:00', etablissement: $this->nice);

        foreach (self::profils($this->nice) as $nom => $utilisateur) {
            $attendu = \in_array($nom, $clientsValides, true);
            self::assertSame($attendu, $this->accorde($utilisateur, RepasVoter::CONSULTER), 'REPAS_CONSULTER : '.$nom);
            self::assertSame($attendu, $this->accorde($utilisateur, RepasVoter::RESERVER, $repas), 'REPAS_RESERVER : '.$nom);
        }
    }

    public function testUnRepasNonPublieNEstPasReservable(): void
    {
        // RG-2, RG-3
        self::assertFalse($this->accorde($this->client(), RepasVoter::RESERVER, $this->repas(publie: false, dateLimite: '2026-12-10 10:00:00', etablissement: $this->nice)));
    }

    public function testUnRepasNEstPlusReservableDesSaDateLimite(): void
    {
        $client = $this->client();

        // RG-3 : réservable jusqu'à la seconde qui précède la date limite.
        self::assertTrue($this->accorde($client, RepasVoter::RESERVER, $this->repas(publie: true, dateLimite: '2026-12-09 10:00:01', etablissement: $this->nice)));
        self::assertFalse($this->accorde($client, RepasVoter::RESERVER, $this->repas(publie: true, dateLimite: self::MAINTENANT, etablissement: $this->nice)));
        self::assertFalse($this->accorde($client, RepasVoter::RESERVER, $this->repas(publie: true, dateLimite: '2026-12-09 09:00:00', etablissement: $this->nice)));
    }

    public function testUnRepasDUnAutreEtablissementNEstPasReservable(): void
    {
        // D-2
        $antibes = (new Etablissement())->setLibelle('Antibes');
        $client = $this->client();

        self::assertFalse($this->accorde($client, RepasVoter::RESERVER, $this->repas(publie: true, dateLimite: '2026-12-10 10:00:00', etablissement: $antibes)));
        self::assertTrue($this->accorde($client, RepasVoter::RESERVER, $this->repas(publie: true, dateLimite: '2026-12-10 10:00:00', etablissement: $antibes)->ajouterEtablissement($this->nice)));
    }

    public function testLesAttributsSansLeBonSujetNeSontPasPrisEnCharge(): void
    {
        $client = $this->client();

        self::assertFalse($this->accorde($client, RepasVoter::RESERVER), 'REPAS_RESERVER exige un repas.');
        self::assertFalse($this->accorde($client, RepasVoter::CONSULTER, $this->repas(publie: true, dateLimite: '2026-12-10 10:00:00', etablissement: $this->nice)));
    }

    private function client(): Utilisateur
    {
        return (new Utilisateur())->setEmail('client@exemple.fr')->setRoles([Utilisateur::ROLE_CLIENT])->setEtablissement($this->nice);
    }

    private function repas(bool $publie, string $dateLimite, Etablissement $etablissement): Repas
    {
        return (new Repas())
            ->setDate(new \DateTimeImmutable('2026-12-10'))
            ->setPeriode((new Periode())->setLibelle('Déjeuner'))
            ->ajouterEtablissement($etablissement)
            ->setDateLimite(new \DateTimeImmutable($dateLimite))
            ->setPublie($publie);
    }
}
