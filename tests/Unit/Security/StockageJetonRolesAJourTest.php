<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Utilisateur;
use App\Security\StockageJetonRolesAJour;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/** F2.6 : un rôle gagné pendant la session est pris en compte dès la requête suivante. */
final class StockageJetonRolesAJourTest extends TestCase
{
    private StockageJetonRolesAJour $stockage;

    protected function setUp(): void
    {
        $this->stockage = new StockageJetonRolesAJour();
    }

    public function testUnJetonAuxRolesPerimesEstRecreeAvecLesRolesDuCompte(): void
    {
        $utilisateur = (new Utilisateur())->setEmail('camille@exemple.fr');
        $jeton = new UsernamePasswordToken($utilisateur, 'principal', $utilisateur->getRoles());
        $jeton->setAttribute('origine', 'session');
        $utilisateur->ajouterRole(Utilisateur::ROLE_CLIENT);

        $this->stockage->setToken($jeton);

        $aJour = $this->stockage->getToken();
        self::assertInstanceOf(UsernamePasswordToken::class, $aJour);
        self::assertNotSame($jeton, $aJour);
        self::assertSame($utilisateur, $aJour->getUser());
        self::assertSame('principal', $aJour->getFirewallName());
        self::assertEqualsCanonicalizing([Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_UTILISATEUR], $aJour->getRoleNames());
        self::assertSame('session', $aJour->getAttribute('origine'));
    }

    public function testUnJetonAJourEstGardeTelQuel(): void
    {
        $utilisateur = (new Utilisateur())->setEmail('camille@exemple.fr')->setRoles([Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF]);
        $jeton = new UsernamePasswordToken($utilisateur, 'principal', array_reverse($utilisateur->getRoles()));

        $this->stockage->setToken($jeton);

        self::assertSame($jeton, $this->stockage->getToken(), 'L\'ordre des rôles ne compte pas.');
    }

    public function testLesAutresJetonsEtLAbsenceDeJetonPassentTelsQuels(): void
    {
        $autre = new UsernamePasswordToken(new InMemoryUser('robot', null, ['ROLE_A']), 'principal', []);

        $this->stockage->setToken($autre);
        self::assertSame($autre, $this->stockage->getToken());

        $this->stockage->setToken(null);
        self::assertNull($this->stockage->getToken());

        $this->stockage->setToken($autre);
        $this->stockage->reset();
        self::assertNull($this->stockage->getToken());
    }
}
