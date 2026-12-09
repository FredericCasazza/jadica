<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\Etablissement;
use App\Security\Voter\GestionVoter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** GestionVoter : chaque attribut pour chaque profil (§5). */
final class GestionVoterTest extends KernelTestCase
{
    use DecisionsTrait;

    public function testChaqueAttributPourChaqueProfil(): void
    {
        $profils = self::profils((new Etablissement())->setLibelle('Nice'));
        $accesGestion = ['chef', 'chef sans établissement', 'administrateur', 'administrateur sans établissement'];
        $administration = ['administrateur', 'administrateur sans établissement'];
        $attendus = [
            GestionVoter::ACCES => $accesGestion,
            GestionVoter::CATALOGUE => $administration,
            GestionVoter::UTILISATEURS => $administration,
            GestionVoter::PARAMETRES => $administration,
        ];

        foreach ($attendus as $attribut => $autorises) {
            foreach ($profils as $nom => $utilisateur) {
                self::assertSame(
                    \in_array($nom, $autorises, true),
                    $this->accorde($utilisateur, $attribut),
                    \sprintf('%s pour le profil « %s »', $attribut, $nom),
                );
            }
        }
    }
}
