<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\DemandeClient;
use App\Repository\DemandeClientRepository;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Demandes client à traiter et historique (F2.6) : tri, filtrage par statut, pagination, sans N+1. */
final class DemandeClientRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLesDemandesATraiterSontLesEnAttenteLesPlusAnciennesDAbord(): void
    {
        $recente = DemandeClientFactory::createOne(['dateCreation' => new \DateTimeImmutable('2026-12-09 10:00')]);
        $ancienne = DemandeClientFactory::createOne(['dateCreation' => new \DateTimeImmutable('2026-12-01 10:00')]);
        $this->traiter(DemandeClientFactory::createOne(['dateCreation' => new \DateTimeImmutable('2026-11-01')]), true, '2026-11-02');
        $this->traiter(DemandeClientFactory::createOne(['dateCreation' => new \DateTimeImmutable('2026-11-01')]), false, '2026-11-03');
        $this->entityManager()->clear();

        $aTraiter = $this->depot()->trouverATraiter();

        self::assertSame([$ancienne->getId(), $recente->getId()], self::ids($aTraiter));
        self::assertSame(2, $this->depot()->compterEnAttente());
        self::assertSame(2, $this->depot()->compterTraitees());
        foreach ($aTraiter as $demande) {
            self::assertFalse($this->entityManager()->isUninitializedObject($demande->getUtilisateur()), 'Pas de requête par ligne (N+1).');
            self::assertFalse($this->entityManager()->isUninitializedObject($demande->getEtablissement()));
        }
    }

    public function testLHistoriqueEstPagineDuPlusRecentAuPlusAncien(): void
    {
        DemandeClientFactory::createOne();
        $premiere = $this->traiter(DemandeClientFactory::createOne(), true, '2026-12-01 09:00');
        $troisieme = $this->traiter(DemandeClientFactory::createOne(), false, '2026-12-03 09:00');
        $deuxieme = $this->traiter(DemandeClientFactory::createOne(), true, '2026-12-02 09:00');
        $this->entityManager()->clear();

        self::assertSame([$troisieme->getId(), $deuxieme->getId()], self::ids($this->depot()->trouverTraitees(2, 0)));
        $derniere = $this->depot()->trouverTraitees(2, 2);
        self::assertSame([$premiere->getId()], self::ids($derniere));
        self::assertSame([], $this->depot()->trouverTraitees(2, 4));

        $demande = $derniere[0];
        $administrateur = $demande->getTraiteePar();
        self::assertNotNull($administrateur);
        foreach ([$demande->getUtilisateur(), $demande->getEtablissement(), $administrateur] as $associe) {
            self::assertFalse($this->entityManager()->isUninitializedObject($associe), 'Pas de requête par ligne (N+1).');
        }
    }

    private function traiter(DemandeClient $demande, bool $accepter, string $date): DemandeClient
    {
        $administrateur = UtilisateurFactory::new()->admin()->create();
        $quand = new \DateTimeImmutable($date);
        $accepter ? $demande->accepter($administrateur, $quand) : $demande->refuser($administrateur, 'Motif', $quand);
        $this->entityManager()->flush();

        return $demande;
    }

    /**
     * @param list<DemandeClient> $demandes
     *
     * @return list<int|null>
     */
    private static function ids(array $demandes): array
    {
        return array_map(static fn (DemandeClient $demande): ?int => $demande->getId(), $demandes);
    }

    private function depot(): DemandeClientRepository
    {
        return self::getContainer()->get(DemandeClientRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
