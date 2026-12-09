<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\DemandeClient;
use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Enum\StatutDemande;
use App\Exception\ModificationDeSoiException;
use App\Form\Donnees\FicheUtilisateur;
use App\Service\GestionUtilisateurs;
use App\Tests\Factory\CommandeFactory;
use App\Tests\Factory\DemandeClientFactory;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Gestion des utilisateurs (F2.8) : modification d'un compte ; un administrateur ne se retire pas son rôle, ne se
 * désactive pas et ne se supprime pas ; demande en attente acceptée d'office quand le compte reçoit l'accès aux menus.
 */
final class GestionUtilisateursTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Utilisateur $administrateur;

    protected function setUp(): void
    {
        $this->administrateur = UtilisateurFactory::new()->admin()->create();
    }

    public function testLaFicheEstAppliqueeAuCompte(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $compte = UtilisateurFactory::new()->client()->create(['email' => 'camille@exemple.fr']);
        $fiche = FicheUtilisateur::depuis($compte);
        $fiche->prenom = ' Dominique ';
        $fiche->nom = 'Leroy';
        $fiche->email = 'Dominique.Leroy@Exemple.fr';
        $fiche->role = RoleUtilisateur::Chef;
        $fiche->etablissement = $bellerive;
        $fiche->actif = false;

        self::assertNull($this->service()->modifier($compte, $fiche, $this->administrateur));

        $enBase = $this->relire($compte);
        self::assertSame('Dominique Leroy', $enBase->getNomComplet());
        self::assertSame('dominique.leroy@exemple.fr', $enBase->getEmail());
        self::assertSame([Utilisateur::ROLE_CHEF, Utilisateur::ROLE_UTILISATEUR], $enBase->getRoles());
        self::assertSame('CSP Bellerive', $enBase->getEtablissement()?->getLibelle());
        self::assertFalse($enBase->isActif());
    }

    /** Critère : un administrateur ne peut pas se retirer son propre rôle administrateur ni se désactiver. */
    public function testUnAdministrateurNeSeRetirePasSonRoleEtNeSeDesactivePas(): void
    {
        foreach (['role' => RoleUtilisateur::Chef, 'actif' => false] as $propriete => $valeur) {
            $fiche = FicheUtilisateur::depuis($this->administrateur);
            $fiche->{$propriete} = $valeur;
            try {
                $this->service()->modifier($this->administrateur, $fiche, $this->administrateur);
                self::fail($propriete);
            } catch (ModificationDeSoiException) {
            }
        }

        $enBase = $this->relire($this->administrateur);
        self::assertSame(RoleUtilisateur::Administrateur, $enBase->getRolePrincipal());
        self::assertTrue($enBase->isActif());

        // Le reste de sa fiche reste modifiable.
        $fiche = FicheUtilisateur::depuis($enBase);
        $fiche->nom = 'Nouveau';
        $this->service()->modifier($enBase, $fiche, $enBase);
        self::assertSame('Nouveau', $this->relire($enBase)->getNom());
    }

    public function testUnAdministrateurPeutRetirerLeRoleDUnAutre(): void
    {
        $autre = UtilisateurFactory::new()->admin()->create();
        $fiche = FicheUtilisateur::depuis($autre);
        $fiche->role = RoleUtilisateur::SansAcces;
        $fiche->actif = false;

        $this->service()->modifier($autre, $fiche, $this->administrateur);

        $enBase = $this->relire($autre);
        self::assertSame([Utilisateur::ROLE_UTILISATEUR], $enBase->getRoles());
        self::assertFalse($enBase->isActif());
    }

    /** Décision de l'analyse : la demande en attente est acceptée d'office, sans e-mail, sans changer l'établissement choisi. */
    public function testDonnerLAccesAuxMenusAccepteDOfficeLaDemandeEnAttente(): void
    {
        $choisi = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        $compte = UtilisateurFactory::createOne();
        $demande = DemandeClientFactory::createOne(['utilisateur' => $compte, 'etablissement' => EtablissementFactory::new(['libelle' => 'CS Aubière'])]);
        $fiche = FicheUtilisateur::depuis($compte);
        $fiche->role = RoleUtilisateur::Client;
        $fiche->etablissement = $choisi;

        $acceptee = $this->service()->modifier($compte, $fiche, $this->administrateur);

        self::assertSame($demande->getId(), $acceptee?->getId());
        $this->entityManager()->clear();
        $enBase = $this->entityManager()->find(DemandeClient::class, $demande->getId());
        self::assertSame(StatutDemande::Acceptee, $enBase?->getStatut());
        self::assertSame($this->administrateur->getId(), $enBase->getTraiteePar()?->getId());
        self::assertNotNull($enBase->getDateTraitement());
        self::assertSame('CSP Bellerive', $this->relire($compte)->getEtablissement()?->getLibelle(), 'L\'établissement choisi sur la fiche est gardé.');
        self::assertEmailCount(0);
    }

    public function testSansAccesAuxMenusLaDemandeResteEnAttente(): void
    {
        $compte = UtilisateurFactory::createOne();
        $demande = DemandeClientFactory::createOne(['utilisateur' => $compte]);
        $etablissement = EtablissementFactory::createOne();

        // Rôle client sans établissement : impossible par le formulaire, mais le service ne présume rien.
        $fiche = FicheUtilisateur::depuis($compte);
        $fiche->role = RoleUtilisateur::Client;
        self::assertNull($this->service()->modifier($compte, $fiche, $this->administrateur));
        self::assertSame(RoleUtilisateur::Client, $this->relire($compte)->getRolePrincipal());

        // Établissement sans rôle.
        $compte = $this->relire($compte);
        $fiche = FicheUtilisateur::depuis($compte);
        $fiche->role = RoleUtilisateur::SansAcces;
        $fiche->etablissement = $this->entityManager()->find($etablissement::class, $etablissement->getId());
        self::assertNull($this->service()->modifier($compte, $fiche, $this->administrateur));

        $this->entityManager()->clear();
        self::assertTrue($this->entityManager()->find(DemandeClient::class, $demande->getId())?->isEnAttente());
    }

    public function testUnAdministrateurNeSupprimePasSonCompteIci(): void
    {
        UtilisateurFactory::new()->admin()->create();

        $this->expectException(ModificationDeSoiException::class);
        $this->service()->supprimer($this->administrateur, $this->administrateur);
    }

    public function testSupprimerUnCompteEnleveSesCommandes(): void
    {
        $compte = UtilisateurFactory::new()->client()->create();
        CommandeFactory::new()->validee()->many(2)->create(['utilisateur' => $compte]);
        $id = $compte->getId();

        self::assertSame(2, $this->service()->supprimer($compte, $this->administrateur));

        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(Utilisateur::class, $id));
        self::assertSame(0, CommandeFactory::count());
    }

    private function relire(Utilisateur $utilisateur): Utilisateur
    {
        $this->entityManager()->clear();
        $enBase = $this->entityManager()->find(Utilisateur::class, $utilisateur->getId());
        self::assertNotNull($enBase);

        return $enBase;
    }

    private function service(): GestionUtilisateurs
    {
        return self::getContainer()->get(GestionUtilisateurs::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
