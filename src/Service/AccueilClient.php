<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Notification;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\EtatCreneau;
use App\Kernel;
use App\Repository\CommandeRepository;
use App\Repository\NotificationRepository;
use App\Repository\PeriodeRepository;
use App\Repository\RepasRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Accueil du client (F4.1, maquette #client-accueil), heure de Paris : salutation, « Votre prochain repas »,
 * « Prochaine clôture », bandeau « Cette semaine » (un jour par colonne, l'état de chaque période active : RG-19) et
 * dernières notifications. Seuls les repas publiés de l'établissement du client comptent (RG-2, RG-4, décision de
 * F4.1). Une requête par bloc, sans N+1. L'appelant vérifie que l'utilisateur est un client validé
 * (RepasVoter::CONSULTER).
 */
final readonly class AccueilClient
{
    /** Nombre de notifications affichées. */
    public const int NOTIFICATIONS = 3;

    /** À partir de cette heure (heure de Paris), « Bonsoir » remplace « Bonjour ». */
    public const int HEURE_BONSOIR = 18;

    public function __construct(
        private CommandeRepository $commandes,
        private RepasRepository $repas,
        private PeriodeRepository $periodes,
        private NotificationRepository $notifications,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{
     *     maintenant: \DateTimeImmutable,
     *     salutation: 'bonjour'|'bonsoir',
     *     prochaineCommande: Commande|null,
     *     platsChoisis: list<PlatRepas>,
     *     illustration: Plat|null,
     *     prochaineCloture: Repas|null,
     *     lundi: \DateTimeImmutable,
     *     semaine: list<array{date: \DateTimeImmutable, aujourdhui: bool, creneaux: list<array{periode: Periode, etat: EtatCreneau}>, cible: Periode|null}>,
     *     notifications: list<Notification>,
     * }
     */
    public function construire(Utilisateur $utilisateur): array
    {
        $etablissement = $utilisateur->getEtablissement() ?? throw new \LogicException('Le client n\'a pas d\'établissement.');
        $maintenant = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));

        $prochaineCommande = $this->commandes->trouverProchaineDe($utilisateur, $maintenant);
        $platsChoisis = [];
        if (null !== $prochaineCommande) {
            $this->commandes->chargerPlatsChoisis($prochaineCommande);
            $platsChoisis = self::ordonner($prochaineCommande->getPlatsChoisis()->toArray());
        }

        $lundi = SemaineIso::lundiDe($maintenant);

        return [
            'maintenant' => $maintenant,
            'salutation' => self::salutation($maintenant),
            'prochaineCommande' => $prochaineCommande,
            'platsChoisis' => $platsChoisis,
            'illustration' => self::illustration($platsChoisis),
            'prochaineCloture' => $this->repas->trouverProchainACommander($utilisateur, $etablissement, $maintenant),
            'lundi' => $lundi,
            'semaine' => $this->semaine($utilisateur, $lundi, $maintenant),
            'notifications' => $this->notifications->trouverDernieres($utilisateur, self::NOTIFICATIONS),
        ];
    }

    /** @return 'bonjour'|'bonsoir' */
    public static function salutation(\DateTimeImmutable $maintenant): string
    {
        return (int) $maintenant->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('G') < self::HEURE_BONSOIR ? 'bonjour' : 'bonsoir';
    }

    /**
     * Plats choisis dans l'ordre de la composition : catégories (RG-19, CategoriePlat::comparerOrdre()), puis position.
     *
     * @param array<PlatRepas> $platsChoisis
     *
     * @return list<PlatRepas>
     */
    public static function ordonner(array $platsChoisis): array
    {
        usort($platsChoisis, static function (PlatRepas $a, PlatRepas $b): int {
            $categorieA = $a->getPlat()->getCategorie();
            $categorieB = $b->getPlat()->getCategorie();
            $ordre = $categorieA instanceof CategoriePlat && $categorieB instanceof CategoriePlat ? CategoriePlat::comparerOrdre($categorieA, $categorieB) : 0;

            return 0 !== $ordre ? $ordre : [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()];
        });

        return $platsChoisis;
    }

    /**
     * Illustration du prochain repas (décision de F4.1) : le plat du jour s'il a été choisi, sinon le premier plat choisi
     * dans l'ordre de la composition.
     *
     * @param list<PlatRepas> $platsChoisis ordonnés
     */
    public static function illustration(array $platsChoisis): ?Plat
    {
        foreach ($platsChoisis as $platChoisi) {
            if ($platChoisi->isPlatDuJour()) {
                return $platChoisi->getPlat();
            }
        }

        return ([] === $platsChoisis ? null : $platsChoisis[0])?->getPlat();
    }

    /**
     * Bandeau « Cette semaine » : du lundi au dimanche, l'état de chaque période active pour le client ; « cible » :
     * la période que le jour ouvre dans la composition (F4.3), la première à commander, sinon la première qui a un menu.
     *
     * @return list<array{date: \DateTimeImmutable, aujourdhui: bool, creneaux: list<array{periode: Periode, etat: EtatCreneau}>, cible: Periode|null}>
     */
    private function semaine(Utilisateur $utilisateur, \DateTimeImmutable $lundi, \DateTimeImmutable $maintenant): array
    {
        $dimanche = $lundi->modify('+6 days');
        $repasParCase = [];
        foreach ($this->repas->trouverSemaine($lundi, $utilisateur->getEtablissement(), publies: true) as $repas) {
            $repasParCase[RepasRepository::cleCase($repas->getDate() ?? throw new \LogicException('Repas sans date.'), (int) $repas->getPeriode()?->getId())] = $repas;
        }
        $commandeParRepas = [];
        foreach ($this->commandes->trouverDeLUtilisateurEntre($utilisateur, $lundi, $dimanche) as $commande) {
            $commandeParRepas[(int) $commande->getRepas()->getId()] = $commande;
        }
        /** @var list<Periode> $periodes */
        $periodes = $this->periodes->requeteActives()->getQuery()->getResult();

        $semaine = [];
        for ($jour = $lundi; $jour <= $dimanche; $jour = $jour->modify('+1 day')) {
            $creneaux = [];
            $aCommander = null;
            $avecMenu = null;
            foreach ($periodes as $periode) {
                $repas = $repasParCase[RepasRepository::cleCase($jour, (int) $periode->getId())] ?? null;
                $commande = null === $repas ? null : ($commandeParRepas[(int) $repas->getId()] ?? null);
                $etat = EtatCreneau::determiner($repas, $commande, $maintenant);
                $creneaux[] = ['periode' => $periode, 'etat' => $etat];
                if (null !== $repas) {
                    $avecMenu ??= $periode;
                }
                if (EtatCreneau::ACommander === $etat) {
                    $aCommander ??= $periode;
                }
            }
            $semaine[] = ['date' => $jour, 'aujourdhui' => $jour->format('Y-m-d') === $maintenant->format('Y-m-d'), 'creneaux' => $creneaux, 'cible' => $aCommander ?? $avecMenu];
        }

        return $semaine;
    }
}
