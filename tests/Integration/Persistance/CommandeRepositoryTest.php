<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Commande;
use App\Repository\CommandeRepository;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Comptages et suppressions de commandes d'un repas (F3.6, F3.7) : par statut, commandes validées par établissement
 * et par plat proposé (RG-13), brouillons d'un établissement retiré, commandes d'un repas supprimé.
 */
final class CommandeRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLesCommandesDUnRepasSontCompteesParStatut(): void
    {
        $repas = RepasFactory::createOne();
        CommandeFactory::new()->validee()->many(2)->create(['repas' => $repas]);
        CommandeFactory::createOne(['repas' => $repas]);
        CommandeFactory::new()->annulee()->many(3)->create(['repas' => $repas]);
        CommandeFactory::new()->validee()->create(['repas' => RepasFactory::createOne()]);

        self::assertSame(['validees' => 2, 'brouillons' => 1, 'annulees' => 3], $this->depot()->compterDuRepasParStatut($repas));
        self::assertSame(['validees' => 0, 'brouillons' => 0, 'annulees' => 0], $this->depot()->compterDuRepasParStatut(RepasFactory::createOne()));
    }

    /** F3.7 : seules les commandes validées comptent, rangées par l'établissement de la commande (RG-6). */
    public function testLesCommandesValideesSontCompteesParEtablissement(): void
    {
        $magnan = EtablissementFactory::createOne();
        $nice = EtablissementFactory::createOne();
        $cannes = EtablissementFactory::createOne();
        $repas = RepasFactory::new()->pour($magnan, $nice, $cannes)->create();
        CommandeFactory::new()->validee()->many(2)->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($magnan)]);
        CommandeFactory::new()->validee()->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($nice)]);
        CommandeFactory::createOne(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($cannes)]);
        CommandeFactory::new()->annulee()->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($cannes)]);
        CommandeFactory::new()->validee()->create(['utilisateur' => UtilisateurFactory::new()->client($cannes)]);

        $compte = $this->depot()->compterValideesParEtablissement($repas);
        ksort($compte);

        self::assertSame([(int) $magnan->getId() => 2, (int) $nice->getId() => 1], $compte);
        self::assertSame([], $this->depot()->compterValideesParEtablissement(RepasFactory::createOne()));
    }

    /** RG-13 (F3.7) : un plat proposé compte les commandes validées qui l'ont choisi ; brouillons et annulées non. */
    public function testLesCommandesValideesSontCompteesParPlatPropose(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne(), PlatFactory::createOne(), PlatFactory::createOne())->create();
        [$entree, $plat, $dessert] = $repas->getPlatsProposes()->toArray();
        CommandeFactory::new()->validee()->avecPlats($entree, $plat)->create(['repas' => $repas]);
        CommandeFactory::new()->validee()->avecPlats($plat)->create(['repas' => $repas]);
        CommandeFactory::new()->avecPlats($dessert)->create(['repas' => $repas]);
        CommandeFactory::new()->avecPlats($dessert)->annulee()->create(['repas' => $repas]);

        $compte = $this->depot()->compterValideesParPlatPropose($repas);
        ksort($compte);

        self::assertSame([(int) $entree->getId() => 1, (int) $plat->getId() => 2], $compte);
    }

    /** F3.7 : seuls les brouillons du repas passés par ces établissements sont supprimés, avec leurs plats choisis. */
    public function testLesBrouillonsDesEtablissementsRetiresSontSupprimes(): void
    {
        $magnan = EtablissementFactory::createOne();
        $nice = EtablissementFactory::createOne();
        $repas = RepasFactory::new()->pour($magnan, $nice)->avecPlats(PlatFactory::createOne())->create();
        $propose = $repas->getPlatsProposes()->first() ?: throw new \LogicException('Plat attendu.');
        $retire = CommandeFactory::new()->avecPlats($propose)->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($magnan)]);
        $valideeMagnan = CommandeFactory::new()->validee()->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($magnan)]);
        $annuleeMagnan = CommandeFactory::new()->annulee()->create(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($magnan)]);
        $brouillonNice = CommandeFactory::createOne(['repas' => $repas, 'utilisateur' => UtilisateurFactory::new()->client($nice)]);
        $autreRepas = CommandeFactory::createOne(['utilisateur' => UtilisateurFactory::new()->client($magnan)]);

        self::assertSame(1, $this->depot()->supprimerBrouillonsDesEtablissements($repas, [$magnan]));
        self::assertSame(0, $this->depot()->supprimerBrouillonsDesEtablissements($repas, []));

        self::assertSame([$valideeMagnan->getId(), $annuleeMagnan->getId(), $brouillonNice->getId(), $autreRepas->getId()], $this->identifiantsRestants());
        self::assertSame(0, $this->platsChoisisDe((int) $retire->getId()), 'Plats choisis supprimés avec le brouillon.');
    }

    /**
     * F3.7 : les commandes non validées du repas sont supprimées, avec leurs plats choisis ; ses commandes validées
     * (revue de F3.7 : jamais supprimées ici) et celles des autres repas restent.
     */
    public function testLesCommandesNonValideesDUnRepasSontSupprimees(): void
    {
        $repas = RepasFactory::new()->avecPlats(PlatFactory::createOne())->create();
        $propose = $repas->getPlatsProposes()->first() ?: throw new \LogicException('Plat attendu.');
        $brouillon = CommandeFactory::new()->avecPlats($propose)->create(['repas' => $repas]);
        CommandeFactory::new()->annulee()->create(['repas' => $repas]);
        $validee = CommandeFactory::new()->validee()->create(['repas' => $repas]);
        $autre = CommandeFactory::createOne();

        self::assertSame(2, $this->depot()->supprimerNonValideesDuRepas($repas));
        self::assertSame([$validee->getId(), $autre->getId()], $this->identifiantsRestants());
        self::assertSame(0, $this->platsChoisisDe((int) $brouillon->getId()));
    }

    /** @return list<int|null> */
    private function identifiantsRestants(): array
    {
        self::getContainer()->get('doctrine')->getManager()->clear();

        return array_map(static fn (Commande $commande): ?int => $commande->getId(), $this->depot()->findBy([], ['id' => 'ASC']));
    }

    private function platsChoisisDe(int $commande): int
    {
        return (int) self::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM commande_plat_repas WHERE commande_id = ?', [$commande]);
    }

    private function depot(): CommandeRepository
    {
        return self::getContainer()->get(CommandeRepository::class);
    }
}
