<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Invitation;
use App\Repository\InvitationRepository;
use App\Tests\Factory\InvitationFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Invitations en attente (F2.5) : la plus récente de chaque adresse, ni utilisée ni déjà inscrite, sans N+1. */
final class InvitationRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLesInvitationsEnAttenteSontLesPlusRecentesDeChaqueAdresse(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-11-01 10:00:00'));
        $expiree = InvitationFactory::createOne(['email' => 'expiree@exemple.fr']);
        InvitationFactory::createOne(['email' => 'renvoyee@exemple.fr']);
        self::mockTime(new \DateTimeImmutable('2026-12-08 10:00:00'));
        $renvoyee = InvitationFactory::createOne(['email' => 'renvoyee@exemple.fr']);
        $utilisee = InvitationFactory::createOne(['email' => 'utilisee@exemple.fr']);
        $utilisee->marquerUtilisee(new \DateTimeImmutable('2026-12-08 11:00:00'));
        InvitationFactory::createOne(['email' => 'inscrite@exemple.fr']);
        UtilisateurFactory::createOne(['email' => 'inscrite@exemple.fr']);
        self::mockTime(new \DateTimeImmutable('2026-12-09 10:00:00'));
        $recente = InvitationFactory::createOne(['email' => 'recente@exemple.fr']);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $enAttente = self::getContainer()->get(InvitationRepository::class)->trouverEnAttente();

        self::assertSame(
            [$recente->getId(), $renvoyee->getId(), $expiree->getId()],
            array_map(static fn (Invitation $invitation): ?int => $invitation->getId(), $enAttente),
            'Plus récentes d\'abord ; expirées comprises ; ni utilisées, ni remplacées, ni d\'une adresse inscrite.',
        );
    }

    public function testLEtablissementEstChargeDansLaMemeRequete(): void
    {
        InvitationFactory::createMany(3);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $enAttente = self::getContainer()->get(InvitationRepository::class)->trouverEnAttente();

        self::assertCount(3, $enAttente);
        foreach ($enAttente as $invitation) {
            $etablissement = $invitation->getEtablissement();
            self::assertNotNull($etablissement);
            self::assertFalse($entityManager->isUninitializedObject($etablissement), 'Pas de requête par ligne (N+1).');
        }
    }
}
