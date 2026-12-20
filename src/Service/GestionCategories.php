<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Exception\OrdreCategoriesPerimeException;
use App\Exception\PlatParDefautRefuseException;
use App\Form\Donnees\SaisieCategorie;
use App\Repository\CategoriePlatRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion des catégories de plats par un administrateur (F3.3) : création, modification, réordonnancement,
 * activation et désactivation. Une catégorie n'est jamais supprimée.
 *
 * Changer la limite de choix ou le caractère obligatoire vaut pour les prochaines vérifications d'une commande (RG-7,
 * RG-8) ; les commandes déjà validées ne sont pas reprises. Désactiver une catégorie la retire des formulaires et des
 * écrans clients (RG-19) ; ses plats la gardent.
 *
 * Plats par défaut (F3.9) : des plats de la catégorie, proposés d'office dans chaque nouveau repas (GestionRepas::creer()).
 */
final readonly class GestionCategories
{
    /** Sens d'un déplacement d'une place (boutons « Monter » et « Descendre »). */
    public const string MONTER = 'monter';
    public const string DESCENDRE = 'descendre';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CategoriePlatRepository $categories,
    ) {
    }

    public function creer(SaisieCategorie $saisie): CategoriePlat
    {
        $categorie = new CategoriePlat();
        $this->appliquer($categorie, $saisie);
        $this->entityManager->persist($categorie);
        $this->entityManager->flush();

        return $categorie;
    }

    public function modifier(CategoriePlat $categorie, SaisieCategorie $saisie): void
    {
        $this->appliquer($categorie, $saisie);
        $this->entityManager->flush();
    }

    public function changerStatut(CategoriePlat $categorie, bool $actif): void
    {
        $categorie->setActif($actif);
        $this->entityManager->flush();
    }

    /**
     * F3.9 : le plat sera proposé d'office dans chaque nouveau repas. Sans effet s'il est déjà un plat par défaut.
     *
     * @throws PlatParDefautRefuseException si le plat est d'une autre catégorie ou suspendu
     */
    public function ajouterPlatParDefaut(CategoriePlat $categorie, Plat $plat): void
    {
        if ($plat->getCategorie() !== $categorie) {
            throw new PlatParDefautRefuseException('categorie.par_defaut.autre_categorie');
        }
        if (!$plat->isActif()) {
            throw new PlatParDefautRefuseException('categorie.par_defaut.plat_suspendu');
        }

        $plat->setParDefaut(true);
        $this->entityManager->flush();
    }

    /**
     * F3.9 : le plat n'est plus proposé d'office ; les repas déjà créés le gardent.
     *
     * @throws PlatParDefautRefuseException si le plat est d'une autre catégorie
     */
    public function retirerPlatParDefaut(CategoriePlat $categorie, Plat $plat): void
    {
        if ($plat->getCategorie() !== $categorie) {
            throw new PlatParDefautRefuseException('categorie.par_defaut.autre_categorie');
        }

        $plat->setParDefaut(false);
        $this->entityManager->flush();
    }

    /**
     * Range les catégories dans l'ordre donné (toutes, actives ou non) et renumérote leurs positions de 1 à n, en une
     * seule écriture.
     *
     * @param list<int> $identifiants toutes les catégories, chacune une fois
     *
     * @throws OrdreCategoriesPerimeException si la liste ne contient pas exactement toutes les catégories
     */
    public function reordonner(array $identifiants): void
    {
        $parIdentifiant = [];
        foreach ($this->categories->trouverToutes() as $categorie) {
            $parIdentifiant[(int) $categorie->getId()] = $categorie;
        }

        $attendus = array_keys($parIdentifiant);
        $recus = $identifiants;
        sort($attendus);
        sort($recus);
        if ($attendus !== $recus) {
            throw new OrdreCategoriesPerimeException();
        }

        foreach ($identifiants as $rang => $identifiant) {
            $parIdentifiant[$identifiant]->setPosition($rang + 1);
        }
        $this->entityManager->flush();
    }

    /**
     * Déplace une catégorie d'une place dans l'ordre donné ; sans effet en tête (monter) ou en fin de liste
     * (descendre), ou si la catégorie n'y figure pas (reordonner() refusera alors la liste).
     *
     * @param list<int> $identifiants
     *
     * @return list<int>
     */
    public static function deplacer(array $identifiants, int $identifiant, string $sens): array
    {
        $rang = array_search($identifiant, $identifiants, true);
        $voisin = false === $rang ? null : $rang + (self::MONTER === $sens ? -1 : 1);
        if (false === $rang || !isset($identifiants[$voisin])) {
            return $identifiants;
        }

        [$identifiants[$rang], $identifiants[$voisin]] = [$identifiants[$voisin], $identifiants[$rang]];

        return array_values($identifiants);
    }

    private function appliquer(CategoriePlat $categorie, SaisieCategorie $saisie): void
    {
        if (null === $saisie->limiteChoix || null === $saisie->position) {
            throw new \LogicException('Saisie de catégorie incomplète : elle doit être validée avant d\'être appliquée.');
        }

        $categorie
            ->setLibelle($saisie->libelle)
            ->setLimiteChoix($saisie->limiteChoix)
            ->setObligatoire($saisie->obligatoire)
            ->setPosition($saisie->position);
    }
}
