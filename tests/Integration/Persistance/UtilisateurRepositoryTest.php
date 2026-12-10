<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistance;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Form\Donnees\FiltreUtilisateurs;
use App\Repository\UtilisateurRepository;
use App\Tests\Factory\EtablissementFactory;
use App\Tests\Factory\UtilisateurFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Liste de la gestion des utilisateurs (F2.8) : filtres, tri, pagination, compteurs par rôle, sans N+1. */
final class UtilisateurRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaListeEstTrieeEtPagineeSansRequeteParLigne(): void
    {
        UtilisateurFactory::new()->client()->create(['prenom' => 'Lou', 'nom' => 'Bernard']);
        UtilisateurFactory::new()->client()->create(['prenom' => 'Camille', 'nom' => 'Martin']);
        UtilisateurFactory::new()->client()->create(['prenom' => 'Alex', 'nom' => 'Martin']);
        UtilisateurFactory::createOne(['prenom' => 'Zoé', 'nom' => 'Albert']);
        $this->entityManager()->clear();

        $premiere = $this->depot()->rechercher(new FiltreUtilisateurs(), 3);
        $seconde = $this->depot()->rechercher(new FiltreUtilisateurs(), 3, 3);

        self::assertSame(['Zoé Albert', 'Lou Bernard', 'Alex Martin'], $this->noms($premiere));
        self::assertSame(['Camille Martin'], $this->noms($seconde));
        self::assertSame(4, $this->depot()->compterRecherche(new FiltreUtilisateurs()));
        foreach ($premiere as $utilisateur) {
            $etablissement = $utilisateur->getEtablissement();
            if (null !== $etablissement) {
                self::assertFalse($this->entityManager()->isUninitializedObject($etablissement), 'Pas de requête par ligne (N+1).');
            }
        }
    }

    public function testLaRechercheParNomOuEmailIgnoreLaCasseEtLesJokers(): void
    {
        UtilisateurFactory::createOne(['prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'c.martin@exemple.fr']);
        UtilisateurFactory::createOne(['prenom' => 'Lou', 'nom' => 'Bernard', 'email' => 'lou_b@caserne.fr']);
        UtilisateurFactory::createOne(['prenom' => 'Loubna', 'nom' => 'Dupont', 'email' => 'loubna@exemple.fr']);

        self::assertSame(['Camille Martin'], $this->noms($this->chercher(['recherche' => '  camille MARTIN '])));
        self::assertSame(['Camille Martin'], $this->noms($this->chercher(['recherche' => 'martin camille'])), 'Nom puis prénom.');
        self::assertSame(['Lou Bernard', 'Loubna Dupont'], $this->noms($this->chercher(['recherche' => 'lou'])));
        self::assertSame(['Lou Bernard'], $this->noms($this->chercher(['recherche' => 'u_b'])), '« _ » cherché tel quel.');
        self::assertSame([], $this->chercher(['recherche' => '%']), '« % » cherché tel quel.');
        self::assertSame(['Lou Bernard'], $this->noms($this->chercher(['recherche' => 'caserne'])), 'Par e-mail.');
        self::assertCount(3, $this->chercher(['recherche' => '   ']), 'Recherche vide = pas de filtre.');
    }

    public function testLeFiltreDeRolePrendLeRoleLePlusEleve(): void
    {
        UtilisateurFactory::createOne(['prenom' => 'Sans', 'nom' => 'Accès']);
        UtilisateurFactory::new()->client()->create(['prenom' => 'Un', 'nom' => 'Client']);
        UtilisateurFactory::new()->chef()->create(['prenom' => 'Un', 'nom' => 'Chef']);
        UtilisateurFactory::createOne(['prenom' => 'Chef', 'nom' => 'Client', 'roles' => [Utilisateur::ROLE_CLIENT, Utilisateur::ROLE_CHEF]]);
        UtilisateurFactory::createOne(['prenom' => 'Admin', 'nom' => 'Client', 'roles' => [Utilisateur::ROLE_ADMIN, Utilisateur::ROLE_CLIENT]]);

        self::assertSame(['Sans Accès'], $this->noms($this->chercher(['role' => RoleUtilisateur::SansAcces])));
        self::assertSame(['Un Client'], $this->noms($this->chercher(['role' => RoleUtilisateur::Client])));
        self::assertSame(['Un Chef', 'Chef Client'], $this->noms($this->chercher(['role' => RoleUtilisateur::Chef])));
        self::assertSame(['Admin Client'], $this->noms($this->chercher(['role' => RoleUtilisateur::Administrateur])));
        self::assertSame(
            ['ROLE_UTILISATEUR' => 1, 'ROLE_CLIENT' => 1, 'ROLE_CHEF' => 2, 'ROLE_ADMIN' => 1],
            $this->depot()->compterParRole(),
        );
    }

    public function testLesFiltresDEtablissementEtDeStatut(): void
    {
        $bellerive = EtablissementFactory::createOne(['libelle' => 'CSP Bellerive']);
        UtilisateurFactory::new()->client($bellerive)->create(['prenom' => 'Actif', 'nom' => 'Bellerive']);
        UtilisateurFactory::new()->client($bellerive)->inactif()->create(['prenom' => 'Inactif', 'nom' => 'Bellerive']);
        UtilisateurFactory::new()->client()->create(['prenom' => 'Actif', 'nom' => 'Ailleurs']);
        UtilisateurFactory::new()->chef()->create(['prenom' => 'Sans', 'nom' => 'Établissement']);

        $deBellerive = ['etablissement' => (string) $bellerive->getId()];
        self::assertSame(['Actif Bellerive', 'Inactif Bellerive'], $this->noms($this->chercher($deBellerive)));
        self::assertSame(['Sans Établissement'], $this->noms($this->chercher(['etablissement' => FiltreUtilisateurs::SANS_ETABLISSEMENT])));
        self::assertSame(['Inactif Bellerive'], $this->noms($this->chercher(['statut' => FiltreUtilisateurs::DESACTIVES])));
        self::assertSame(['Actif Bellerive'], $this->noms($this->chercher([...$deBellerive, 'statut' => FiltreUtilisateurs::ACTIFS])));
        self::assertSame(1, $this->depot()->compterRecherche($this->filtre([...$deBellerive, 'statut' => FiltreUtilisateurs::ACTIFS])));
    }

    /** En-tête des établissements (F3.1) : comptes actifs avec accès aux menus (rôle client ou plus, établissement actif). */
    public function testLesConvivesSontLesComptesQuiOntAccesAuxMenus(): void
    {
        $ouvert = EtablissementFactory::createOne();
        $ferme = EtablissementFactory::new()->inactif()->create();
        UtilisateurFactory::new()->client($ouvert)->many(2)->create();
        UtilisateurFactory::new()->admin()->create(['etablissement' => $ouvert]);
        UtilisateurFactory::new()->client($ouvert)->inactif()->create();
        UtilisateurFactory::new()->client($ferme)->create();
        UtilisateurFactory::createOne(['etablissement' => $ouvert]);
        UtilisateurFactory::new()->chef()->create();

        self::assertSame(3, $this->depot()->compterConvives());
    }

    /**
     * @param array<string, mixed> $valeurs
     *
     * @return list<Utilisateur>
     */
    private function chercher(array $valeurs): array
    {
        return $this->depot()->rechercher($this->filtre($valeurs), 50);
    }

    /** @param array<string, mixed> $valeurs */
    private function filtre(array $valeurs): FiltreUtilisateurs
    {
        $filtre = new FiltreUtilisateurs();
        foreach ($valeurs as $propriete => $valeur) {
            $filtre->{$propriete} = $valeur;
        }

        return $filtre;
    }

    /**
     * @param list<Utilisateur> $utilisateurs
     *
     * @return list<string>
     */
    private function noms(array $utilisateurs): array
    {
        return array_map(static fn (Utilisateur $utilisateur): string => $utilisateur->getNomComplet(), $utilisateurs);
    }

    private function depot(): UtilisateurRepository
    {
        return self::getContainer()->get(UtilisateurRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
