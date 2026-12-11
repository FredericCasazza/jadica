<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Commande;
use App\Entity\Notification;
use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Enum\TypeNotification;
use App\Exception\PanierInvalideException;
use App\Repository\CommandeRepository;
use App\Service\Panier;
use App\Service\ValidationPanier;
use App\Tests\Factory\CategoriePlatFactory;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\PeriodeFactory;
use App\Tests\Factory\PlatFactory;
use App\Tests\Factory\RepasFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Translation\TranslatableMessage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Panier et validation (F4.4), un mercredi 16 décembre 2026 à 9 h (heure de Paris), déjeuners à 12 h avec 24 h de
 * délai : contenu du panier (brouillons validables, ce qu'il reste à compléter, brouillons non validés à temps), puis
 * validation tout ou rien (critère), un seul e-mail (critère), une notification par commande (§9).
 */
final class ValidationPanierTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private Utilisateur $client;
    private Periode $dejeuner;
    /** @var array<string, PlatRepas> */
    private array $jeudi = [];
    /** @var array<string, PlatRepas> */
    private array $vendredi = [];

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')));

        $this->dejeuner = PeriodeFactory::new()->dejeuner()->create(['delaiReservation' => 24]);
        $magnan = EtablissementFactory::createOne();
        $this->client = UtilisateurFactory::new()->client($magnan)->create(['prenom' => 'Camille', 'nom' => 'Martin']);
        UtilisateurFactory::new()->chef()->create();
        UtilisateurFactory::new()->admin()->create();
        $entrees = CategoriePlatFactory::new()->limiteeA(2)->create(['libelle' => 'Entrées', 'position' => 1]);
        $plats = CategoriePlatFactory::new()->obligatoire()->limiteeA(1)->create(['libelle' => 'Plats', 'position' => 2]);
        $this->jeudi = $this->repas('2026-12-17', [
            PlatFactory::createOne(['libelle' => 'Daube', 'categorie' => $plats]),
            PlatFactory::createOne(['libelle' => 'Soupe', 'categorie' => $entrees]),
        ]);
        $this->vendredi = $this->repas('2026-12-18', [
            PlatFactory::createOne(['libelle' => 'Gratin', 'categorie' => $plats]),
            PlatFactory::createOne(['libelle' => 'Salade', 'categorie' => $entrees]),
        ]);
        self::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($this->client, 'principal', $this->client->getRoles()));
    }

    public function testLePanierListeLesBrouillonsValidablesEtCeQuIlResteACompleter(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'], $this->jeudi['Soupe'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Salade'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);
        $mardi = $this->repas('2026-12-15', [PlatFactory::createOne()]);
        CommandeFactory::new()->avecPlats(...array_values($mardi))->create(['utilisateur' => $this->client, 'repas' => (current($mardi) ?: self::fail())->getRepas()]);
        $samedi = $this->repas('2026-12-19', [PlatFactory::createOne()]);
        CommandeFactory::new()->avecPlats(...array_values($samedi))->validee()->create(['utilisateur' => $this->client, 'repas' => (current($samedi) ?: self::fail())->getRepas()]);
        $dimanche = $this->repas('2026-12-20', [PlatFactory::createOne()]);
        CommandeFactory::new()->avecPlats(...array_values($dimanche))->annulee()->create(['utilisateur' => $this->client, 'repas' => (current($dimanche) ?: self::fail())->getRepas()]);
        CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => UtilisateurFactory::new()->client($this->client->getEtablissement()), 'repas' => $this->jeudi['Daube']->getRepas()]);

        $panier = $this->panier()->construire($this->client);

        self::assertSame([$jeudi->getId(), $vendredi->getId()], array_map(static fn (array $l): ?int => $l['commande']->getId(), $panier['commandes']), 'Ni le repas passé, ni la commande validée ou annulée, ni celle d\'un autre client.');
        self::assertSame(['Soupe', 'Daube'], array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $panier['commandes'][0]['plats']), 'Plats dans l\'ordre des catégories.');
        self::assertSame([], $panier['commandes'][0]['manquements']);
        self::assertSame(['Choisissez au moins un plat dans la catégorie « Plats ».'], $this->traduire($panier['commandes'][1]['manquements']), 'RG-8.');
        self::assertTrue($panier['commandes'][0]['clotureProche'], 'Clôture du jeudi : mercredi à 12 h.');
        self::assertFalse($panier['commandes'][1]['clotureProche']);
        self::assertFalse($panier['complet']);
        self::assertSame([], $panier['nonValidees']);
        self::assertSame(2, $this->commandes()->compterBrouillonsValidablesDe($this->client, Clock::get()->now()));
    }

    /** Décision de F4.4 : un brouillon qui ne peut plus être validé est montré à part, et ne compte pas. */
    public function testUnBrouillonQuiNePeutPlusEtreValideEstMisAPart(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);
        $samedi = $this->repas('2026-12-19', [PlatFactory::createOne()], PeriodeFactory::new()->inactive()->create(['heureDebut' => new \DateTimeImmutable('19:00')]));
        $suspendue = CommandeFactory::new()->avecPlats(...array_values($samedi))->create(['utilisateur' => $this->client, 'repas' => (current($samedi) ?: self::fail())->getRepas()]);
        $vendredi->getRepas()->depublier();
        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $panier = $this->panier()->construire($this->client);

        self::assertSame([], $panier['commandes']);
        self::assertSame([$jeudi->getId(), $vendredi->getId(), $suspendue->getId()], array_map(static fn (array $l): ?int => $l['commande']->getId(), $panier['nonValidees']), 'Date limite atteinte (RG-9), repas dépublié (RG-3), période suspendue (RG-19).');
        self::assertFalse($panier['complet']);
        self::assertSame(0, $this->commandes()->compterBrouillonsValidablesDe($this->client, Clock::get()->now()));
    }

    /** Critères : tous les brouillons validés ensemble ; un seul e-mail récapitulatif ; notifications (§9). */
    public function testLaValidationValideToutEnvoieUnSeulEMailEtNotifie(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'], $this->jeudi['Soupe'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas(), 'remarque' => 'Sans sel']);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);

        $resultat = $this->validation()->valider($this->client, [(int) $jeudi->getId(), (int) $vendredi->getId()]);

        self::assertTrue($resultat['courriel']);
        self::assertCount(2, $resultat['commandes']);
        foreach ([$jeudi, $vendredi] as $commande) {
            $relue = $this->relire($commande);
            self::assertSame(StatutCommande::Validee, $relue->getStatut());
            self::assertEquals(new \DateTimeImmutable('2026-12-16 09:00', new \DateTimeZone('Europe/Paris')), $relue->getDateValidation());
        }

        self::assertEmailCount(1);
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertEmailAddressContains($courriel, 'To', $this->client->getEmail());
        self::assertEmailSubjectContains($courriel, '[2CA] Votre commande est validée');
        foreach (['Vos 2 commandes sont validées', 'Jeudi 17 décembre 2026 · Déjeuner', 'Soupe, Daube', 'Remarque pour la cuisine : « Sans sel »', 'Modifiable ou annulable jusqu\'au mercredi 16 décembre à 12 h 00.', 'Vendredi 18 décembre 2026 · Déjeuner', 'Gratin'] as $texte) {
            self::assertEmailTextBodyContains($courriel, $texte);
            self::assertEmailHtmlBodyContains($courriel, htmlspecialchars($texte, \ENT_QUOTES));
        }

        $notifications = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Notification::class)->findBy([], ['message' => 'ASC']);
        self::assertCount(4, $notifications, 'Une par commande, pour le chef et pour l\'administrateur.');
        self::assertSame(TypeNotification::CommandeValidee, $notifications[0]->getType());
        self::assertSame('Camille Martin a validé sa commande du jeudi 17 décembre Déjeuner', $notifications[0]->getMessage());
        self::assertSame('Camille Martin a validé sa commande du vendredi 18 décembre Déjeuner', $notifications[3]->getMessage());
        self::assertSame('/gestion/commandes/'.$jeudi->getId(), $notifications[0]->getLien(), 'Détail de la commande dans la gestion (F5.1).');
    }

    /** Critère : tout ou rien. Une commande incomplète (RG-8) empêche de valider les autres. */
    public function testUneCommandeIncompleteNeValideRien(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Salade'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);

        $refus = $this->refus([(int) $jeudi->getId(), (int) $vendredi->getId()]);

        self::assertSame(['« vendredi 18 décembre · Déjeuner » : Choisissez au moins un plat dans la catégorie « Plats ». Rien n\'a été validé.'], $refus);
        $this->assertRienNEstValide($jeudi, $vendredi);
    }

    /** Critère : un brouillon dont la date limite est passée ne peut pas être validé ; s'il a été vérifié, rien ne l'est. */
    public function testUnBrouillonDevenuCloPendantLaSaisieNeValideRien(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);
        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));

        $refus = $this->refus([(int) $jeudi->getId(), (int) $vendredi->getId()]);

        self::assertSame(['« jeudi 17 décembre · Déjeuner » ne peut plus être commandé (date limite atteinte ou menu retiré). Rien n\'a été validé.'], $refus);
        $this->assertRienNEstValide($jeudi, $vendredi);
    }

    /** Décision de F4.4 : un brouillon non validé à temps, que le client n'a pas vérifié, n'empêche pas de valider les autres. */
    public function testUnBrouillonNonValideATempsNEmpechePasLesAutres(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);
        self::mockTime(new \DateTimeImmutable('2026-12-16 12:00', new \DateTimeZone('Europe/Paris')));

        $resultat = $this->validation()->valider($this->client, [(int) $vendredi->getId()]);

        self::assertSame([$vendredi->getId()], array_map(static fn (Commande $c): ?int => $c->getId(), $resultat['commandes']));
        self::assertSame(StatutCommande::Brouillon, $this->relire($jeudi)->getStatut(), 'RG-11 : il ne sera pas servi.');
        self::assertSame(StatutCommande::Validee, $this->relire($vendredi)->getStatut());
    }

    /** Le client valide ce qu'il a vérifié : un panier changé depuis (repas ajouté, retiré, commande d'autrui) ne valide rien. */
    public function testUnPanierChangeDepuisLaVerificationNeValideRien(): void
    {
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);
        $vendredi = CommandeFactory::new()->avecPlats($this->vendredi['Gratin'])->create(['utilisateur' => $this->client, 'repas' => $this->vendredi['Gratin']->getRepas()]);
        $autrui = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => UtilisateurFactory::new()->client($this->client->getEtablissement()), 'repas' => $this->jeudi['Daube']->getRepas()]);
        $changement = 'Votre commande a changé depuis sa vérification : vérifiez-la de nouveau. Rien n\'a été validé.';

        self::assertSame([$changement], $this->refus([(int) $jeudi->getId()]), 'Repas ajouté depuis.');
        self::assertSame([$changement], $this->refus([(int) $jeudi->getId(), (int) $vendredi->getId(), 999999]), 'Repas retiré depuis.');
        self::assertSame([$changement], $this->refus([(int) $jeudi->getId(), (int) $vendredi->getId(), (int) $autrui->getId()]), 'RG-10.');
        $this->assertRienNEstValide($jeudi, $vendredi, $autrui);
    }

    public function testUnPanierVideNeValideRien(): void
    {
        self::assertSame(['Votre commande ne contient aucun repas à valider.'], $this->refus([]));
        self::assertEmailCount(0);
    }

    /** Décision de F4.4 : si le récapitulatif ne part pas, les commandes restent validées. */
    public function testUnEMailQuiNePartPasLaisseLesCommandesValidees(): void
    {
        self::getContainer()->set(MailerInterface::class, new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new TransportException('Serveur SMTP indisponible.');
            }
        });
        $jeudi = CommandeFactory::new()->avecPlats($this->jeudi['Daube'])->create(['utilisateur' => $this->client, 'repas' => $this->jeudi['Daube']->getRepas()]);

        $resultat = $this->validation()->valider($this->client, [(int) $jeudi->getId()]);

        self::assertFalse($resultat['courriel']);
        self::assertSame(StatutCommande::Validee, $this->relire($jeudi)->getStatut());
    }

    /**
     * @param list<\App\Entity\Plat> $plats
     *
     * @return array<string, PlatRepas>
     */
    private function repas(string $date, array $plats, ?Periode $periode = null): array
    {
        $repas = RepasFactory::new()->publie()->avecPlats(...$plats)->pour($this->client->getEtablissement() ?? EtablissementFactory::createOne())
            ->create(['date' => new \DateTimeImmutable($date), 'periode' => $periode ?? $this->dejeuner]);
        $proposes = [];
        foreach ($repas->getPlatsProposes() as $propose) {
            $proposes[$propose->getPlat()->getLibelle()] = $propose;
        }

        return $proposes;
    }

    /**
     * @param list<int> $verifiees
     *
     * @return list<string>
     */
    private function refus(array $verifiees): array
    {
        try {
            $this->validation()->valider($this->client, $verifiees);
        } catch (PanierInvalideException $refus) {
            return $this->traduire($refus->raisons);
        }
        self::fail('La validation devait être refusée.');
    }

    private function assertRienNEstValide(Commande ...$commandes): void
    {
        foreach ($commandes as $commande) {
            self::assertSame(StatutCommande::Brouillon, $this->relire($commande)->getStatut());
        }
        self::assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(Notification::class)->count([]));
        self::assertEmailCount(0);
    }

    /**
     * @param list<TranslatableMessage> $messages
     *
     * @return list<string>
     */
    private function traduire(array $messages): array
    {
        $traducteur = self::getContainer()->get('translator');

        return array_map(static fn (TranslatableMessage $m): string => $m->trans($traducteur), $messages);
    }

    private function relire(Commande $commande): Commande
    {
        $entites = self::getContainer()->get(EntityManagerInterface::class);
        $entites->clear();

        return $entites->find(Commande::class, $commande->getId()) ?? self::fail();
    }

    private function panier(): Panier
    {
        return self::getContainer()->get(Panier::class);
    }

    private function validation(): ValidationPanier
    {
        return self::getContainer()->get(ValidationPanier::class);
    }

    private function commandes(): CommandeRepository
    {
        return self::getContainer()->get(CommandeRepository::class);
    }
}
