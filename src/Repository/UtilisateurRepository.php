<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Utilisateur;
use App\Enum\RoleUtilisateur;
use App\Enum\TypeNotification;
use App\Form\Donnees\FiltreUtilisateurs;
use App\Security\EmpreinteJeton;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Utilisateur::class);
    }

    public function trouverParEmail(string $email): ?Utilisateur
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    /** RG-16 : le compte dont le jeton de réinitialisation a cette empreinte (seule l'empreinte est en base). */
    public function trouverParJetonReinitialisation(string $jeton): ?Utilisateur
    {
        return $this->findOneBy(['jetonReinitialisation' => EmpreinteJeton::calculer($jeton)]);
    }

    /**
     * Destinataires d'une notification de ce type (§9) : comptes actifs qui ont l'un des rôles du type et qui
     * reçoivent ce type (Utilisateur::notificationsActivees). Rôles et préférences sont des listes JSON de chaînes.
     *
     * @return list<Utilisateur>
     */
    public function trouverDestinatairesNotification(TypeNotification $type): array
    {
        $requete = $this->createQueryBuilder('utilisateur')
            ->where('utilisateur.actif = true')
            ->andWhere('utilisateur.notificationsActivees LIKE :type')
            ->setParameter('type', '%'.json_encode($type->value).'%', Types::STRING)
            ->orderBy('utilisateur.id');

        $roles = $requete->expr()->orX();
        foreach ($type->rolesDestinataires() as $indice => $role) {
            $roles->add('utilisateur.roles LIKE :role'.$indice);
            $requete->setParameter('role'.$indice, '%'.json_encode($role).'%', Types::STRING);
        }

        return $requete->andWhere($roles)->getQuery()->getResult();
    }

    /**
     * Comptes actifs à avertir de leur suppression prochaine (F6.4) : pas encore avertis, sans connexion (ou, jamais
     * connectés, créés) depuis cet instant au plus tard. Les comptes désactivés ne sont pas concernés (décision de F6.4).
     *
     * @return list<Utilisateur>
     */
    public function trouverInactifsAAvertir(\DateTimeImmutable $derniereActiviteAuPlusTard): array
    {
        return $this->createQueryBuilder('utilisateur')
            ->where('utilisateur.actif = true')
            ->andWhere('utilisateur.dateAvertissementInactivite IS NULL')
            ->andWhere('COALESCE(utilisateur.derniereConnexion, utilisateur.dateCreation) <= :instant')
            ->setParameter('instant', $derniereActiviteAuPlusTard, Types::DATETIME_IMMUTABLE)
            ->orderBy('utilisateur.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Comptes actifs avertis à cet instant au plus tard et qui ne se sont pas reconnectés depuis (une connexion vide la
     * date d'avertissement), à supprimer (F6.4). Les moins récemment actifs d'abord : si le dernier administrateur
     * actif est épargné, c'est le plus récemment connecté.
     *
     * @return list<Utilisateur>
     */
    public function trouverInactifsASupprimer(\DateTimeImmutable $avertisAuPlusTard): array
    {
        return $this->createQueryBuilder('utilisateur')
            ->addSelect('COALESCE(utilisateur.derniereConnexion, utilisateur.dateCreation) AS HIDDEN derniereActivite')
            ->where('utilisateur.actif = true')
            ->andWhere('utilisateur.dateAvertissementInactivite <= :instant')
            ->setParameter('instant', $avertisAuPlusTard, Types::DATETIME_IMMUTABLE)
            ->orderBy('derniereActivite')
            ->addOrderBy('utilisateur.id')
            ->getQuery()
            ->getResult();
    }

    /** Nombre de comptes actifs qui ont le rôle administrateur (le dernier ne peut pas supprimer son compte, F2.7). */
    public function compterAdministrateursActifs(): int
    {
        return (int) $this->createQueryBuilder('utilisateur')
            ->select('COUNT(utilisateur.id)')
            ->where('utilisateur.actif = true')
            ->andWhere('utilisateur.roles LIKE :role')
            ->setParameter('role', '%'.json_encode(Utilisateur::ROLE_ADMIN).'%', Types::STRING)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Nombre de convives inscrits (en-tête des établissements, F3.1) : comptes actifs qui ont accès aux menus, c'est-à-dire
     * un rôle client ou plus et un établissement actif (RG-3).
     */
    public function compterConvives(): int
    {
        $requete = $this->createQueryBuilder('utilisateur')
            ->select('COUNT(utilisateur.id)')
            ->innerJoin('utilisateur.etablissement', 'etablissement')
            ->where('utilisateur.actif = true')
            ->andWhere('etablissement.actif = true');

        return (int) $requete
            ->andWhere($requete->expr()->not($this->conditionRole($requete, RoleUtilisateur::SansAcces, 'convive_')))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Liste de la gestion des utilisateurs (F2.8), par nom puis prénom ; l'établissement est chargé avec chaque compte
     * (pas de requête par ligne).
     *
     * @return list<Utilisateur>
     */
    public function rechercher(FiltreUtilisateurs $filtre, int $limite, int $decalage = 0): array
    {
        return $this->requeteFiltree($filtre)
            ->leftJoin('utilisateur.etablissement', 'etablissement')
            ->addSelect('etablissement')
            ->orderBy('utilisateur.nom')
            ->addOrderBy('utilisateur.prenom')
            ->addOrderBy('utilisateur.id')
            ->setMaxResults($limite)
            ->setFirstResult($decalage)
            ->getQuery()
            ->getResult();
    }

    public function compterRecherche(FiltreUtilisateurs $filtre): int
    {
        return (int) $this->requeteFiltree($filtre)
            ->select('COUNT(utilisateur.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Nombre de comptes par rôle le plus élevé, en une requête (en-tête de la liste des utilisateurs, F2.8).
     *
     * @return array<string, int> valeur de RoleUtilisateur => nombre de comptes, tous les rôles présents
     */
    public function compterParRole(): array
    {
        $requete = $this->createQueryBuilder('utilisateur');
        $sommes = [];
        foreach (RoleUtilisateur::cases() as $indice => $role) {
            $condition = $this->conditionRole($requete, $role, 'r'.$indice.'_');
            $sommes[] = \sprintf('SUM(CASE WHEN %s THEN 1 ELSE 0 END) AS role%d', $condition, $indice);
        }
        /** @var array<string, int|string|null> $ligne */
        $ligne = $requete->select($sommes)->getQuery()->getSingleResult();

        $comptes = [];
        foreach (RoleUtilisateur::cases() as $indice => $role) {
            $comptes[$role->value] = (int) ($ligne['role'.$indice] ?? 0);
        }

        return $comptes;
    }

    private function requeteFiltree(FiltreUtilisateurs $filtre): QueryBuilder
    {
        $requete = $this->createQueryBuilder('utilisateur');

        $texte = $filtre->getTexteRecherche();
        if (null !== $texte) {
            $requete->andWhere(
                "CONCAT(utilisateur.prenom, ' ', utilisateur.nom) LIKE :texte"
                ." OR CONCAT(utilisateur.nom, ' ', utilisateur.prenom) LIKE :texte"
                .' OR utilisateur.email LIKE :texte',
            )->setParameter('texte', '%'.addcslashes($texte, '%_\\').'%');
        }
        if (null !== $filtre->role) {
            $requete->andWhere($this->conditionRole($requete, $filtre->role, 'role_'));
        }
        if (FiltreUtilisateurs::SANS_ETABLISSEMENT === $filtre->etablissement) {
            $requete->andWhere('utilisateur.etablissement IS NULL');
        } elseif (null !== $filtre->etablissement) {
            $requete->andWhere('utilisateur.etablissement = :etablissement')->setParameter('etablissement', (int) $filtre->etablissement);
        }
        if (null !== $filtre->statut) {
            $requete->andWhere('utilisateur.actif = :actif')->setParameter('actif', FiltreUtilisateurs::ACTIFS === $filtre->statut);
        }

        return $requete;
    }

    /**
     * Condition DQL « ce rôle est le plus élevé du compte » : le compte l'a (sauf « sans accès ») et n'en a aucun plus
     * élevé. Les rôles sont une liste JSON de chaînes. Les paramètres sont préfixés pour cohabiter dans une requête.
     */
    private function conditionRole(QueryBuilder $requete, RoleUtilisateur $role, string $prefixe): string
    {
        $conditions = [];
        if (RoleUtilisateur::SansAcces !== $role) {
            $conditions[] = 'utilisateur.roles LIKE :'.$prefixe.'a';
            $requete->setParameter($prefixe.'a', '%'.json_encode($role->value).'%', Types::STRING);
        }
        foreach ($role->rolesSuperieurs() as $indice => $superieur) {
            $conditions[] = 'utilisateur.roles NOT LIKE :'.$prefixe.'s'.$indice;
            $requete->setParameter($prefixe.'s'.$indice, '%'.json_encode($superieur).'%', Types::STRING);
        }

        return '('.implode(' AND ', $conditions).')';
    }

    public function enregistrer(Utilisateur $utilisateur): void
    {
        $this->getEntityManager()->persist($utilisateur);
        $this->getEntityManager()->flush();
    }

    /**
     * Appelée par Symfony à la connexion quand l'algorithme de hash a changé :
     * les mots de passe repris de l'ancienne application sont ainsi re-hashés au fil des connexions.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $utilisateur, string $nouveauHash): void
    {
        if (!$utilisateur instanceof Utilisateur) {
            throw new UnsupportedUserException(\sprintf('Type d\'utilisateur non pris en charge : "%s".', $utilisateur::class));
        }

        $utilisateur->setMotDePasse($nouveauHash);
        $this->getEntityManager()->flush();
    }
}
