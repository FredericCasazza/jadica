<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Enum\TypeNotification;
use App\Security\CheminInterne;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Une redirection ne mène jamais hors du site (retour après une action, lien d'une notification). */
final class CheminInterneTest extends TestCase
{
    /** @return iterable<string, array{?string, bool}> */
    public static function chemins(): iterable
    {
        yield 'racine' => ['/', true];
        yield 'chemin' => ['/gestion/demandes', true];
        yield 'chemin avec paramètres' => ['/notifications?page=2', true];
        yield 'absent' => [null, false];
        yield 'vide' => ['', false];
        yield 'adresse absolue' => ['https://exemple.com/gestion', false];
        yield 'adresse sans protocole' => ['//exemple.com', false];
        yield 'barre oblique inversée' => ['/\\exemple.com', false];
        yield 'chemin relatif' => ['gestion', false];
        yield 'javascript' => ['javascript:alert(1)', false];
    }

    #[DataProvider('chemins')]
    public function testSeulUnCheminDeLApplicationEstSur(?string $chemin, bool $sur): void
    {
        self::assertSame($sur, CheminInterne::estSur($chemin));
    }

    #[DataProvider('chemins')]
    public function testUneNotificationNeMeneQuADesCheminsDeLApplication(?string $lien, bool $sur): void
    {
        $notification = new Notification(new Utilisateur(), TypeNotification::NouvelleInscription, 'Message', $lien, new \DateTimeImmutable());

        self::assertSame($sur ? $lien : null, $notification->getLienInterne());
    }
}
