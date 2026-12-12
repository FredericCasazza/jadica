<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Form\Donnees\FiltreProduction;
use App\Kernel;
use App\Repository\CommandeRepository;
use App\Repository\DemandeClientRepository;
use App\Repository\PeriodeRepository;
use App\Repository\RepasRepository;
use Psr\Clock\ClockInterface;

/**
 * Tableau de bord de la gestion (F5.4, maquette #gestion-accueil, sans contrats ni validation par la cuisine), à
 * l'heure de Paris, une requête par bloc, sans N+1.
 *
 * Seules les commandes **validées** d'un repas publié et proposé à leur établissement comptent (RG-11, décision de F5.2
 * sur les menus retirés ; pour l'historique, une période suspendue après coup garde ses repas servis : décision 6) :
 * - titre : repas commandés cette semaine (du lundi au dimanche, repas à venir compris) ; sous-titre : repas servis la
 *   semaine dernière ;
 * - indicateurs : couverts d'aujourd'hui (synthèse de production, F5.2), brouillons dont la clôture tombe dans les
 *   CLOTURE_PROCHE heures, demandes client en attente, menus publiés et brouillons de la semaine suivante ;
 * - graphique : repas servis par semaine et par période, les SEMAINES dernières semaines, semaine en cours comprise
 *   (ses commandes validées à venir aussi) ; périodes actives, plus les suspendues qui ont des repas servis ;
 * - prochaines échéances : les ECHEANCES premières clôtures de repas publiés dans les ECHEANCES_HEURES heures, avec
 *   leurs commandes validées et brouillons ; urgentes à moins de URGENTE heures ;
 * - production du jour : couverts par période et par établissement de la commande (RG-6).
 *
 * Le gabarit choisit ce qu'il montre selon les droits (demandes et menus : administrateurs, GestionVoter).
 *
 * @phpstan-type Semaine array{lundi: \DateTimeImmutable, parPeriode: array<int, int>, total: int, enCours: bool}
 * @phpstan-type Echeance array{repas: Repas, validees: int, brouillons: int, minutes: int, urgente: bool}
 */
final readonly class TableauDeBord
{
    public const int SEMAINES = 12;
    public const int CLOTURE_PROCHE = 24;
    public const int ECHEANCES = 5;
    public const int ECHEANCES_HEURES = 48;
    public const int URGENTE = 6;

    public function __construct(
        private CommandeRepository $commandes,
        private RepasRepository $repas,
        private PeriodeRepository $periodes,
        private DemandeClientRepository $demandes,
        private SyntheseProduction $synthese,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{
     *     maintenant: \DateTimeImmutable,
     *     lundi: \DateTimeImmutable,
     *     commandesSemaine: int,
     *     servisSemaineDerniere: int,
     *     brouillons: array{nombre: int, premier: \DateTimeImmutable|null},
     *     demandes: int,
     *     menusSuivants: array{lundi: \DateTimeImmutable, publies: int, brouillons: int},
     *     graphique: array{periodes: list<Periode>, semaines: list<Semaine>, maximum: int},
     *     echeances: list<Echeance>,
     *     production: array{jour: \DateTimeImmutable, couverts: int, parPeriode: list<array{periode: Periode, couverts: int}>, parEtablissement: list<array{etablissement: Etablissement, couverts: int}>},
     * }
     */
    public function construire(): array
    {
        $maintenant = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $aujourdhui = $maintenant->setTime(0, 0);
        $lundi = $aujourdhui->modify('monday this week');
        $lundiSuivant = $lundi->modify('+7 days');

        $graphique = $this->graphique($lundi);
        $semaines = $graphique['semaines'];
        $derniere = \count($semaines) - 1;

        return [
            'maintenant' => $maintenant,
            'lundi' => $lundi,
            'commandesSemaine' => $semaines[$derniere]['total'],
            'servisSemaineDerniere' => $semaines[$derniere - 1]['total'],
            'brouillons' => $this->commandes->compterBrouillonsAvantCloture($maintenant, $maintenant->modify('+'.self::CLOTURE_PROCHE.' hours')),
            'demandes' => $this->demandes->compterEnAttente(),
            'menusSuivants' => [
                'lundi' => $lundiSuivant,
                'publies' => $this->repas->compterEntre($lundiSuivant, $lundiSuivant->modify('+6 days'), true),
                'brouillons' => $this->repas->compterEntre($lundiSuivant, $lundiSuivant->modify('+6 days'), false),
            ],
            'graphique' => $graphique,
            'echeances' => $this->echeances($maintenant),
            'production' => $this->production($aujourdhui),
        ];
    }

    /**
     * Repas servis par semaine et par période, de la plus ancienne à la semaine en cours.
     *
     * @return array{periodes: list<Periode>, semaines: non-empty-list<Semaine>, maximum: int}
     */
    private function graphique(\DateTimeImmutable $lundi): array
    {
        $premier = $lundi->modify('-'.(self::SEMAINES - 1).' weeks');
        /** @var array<string, Semaine> $semaines */
        $semaines = [];
        for ($rang = 0; $rang < self::SEMAINES; ++$rang) {
            $debut = $premier->modify('+'.$rang.' weeks');
            $semaines[$debut->format('Y-m-d')] = ['lundi' => $debut, 'parPeriode' => [], 'total' => 0, 'enCours' => $debut == $lundi];
        }

        $periodesServies = [];
        foreach ($this->commandes->compterValideesParJourEtPeriode($premier, $lundi->modify('+6 days')) as $ligne) {
            $cle = new \DateTimeImmutable($ligne['date'], $lundi->getTimezone())->modify('monday this week')->format('Y-m-d');
            if (!isset($semaines[$cle])) {
                continue;
            }
            $semaines[$cle]['parPeriode'][$ligne['periode']] = ($semaines[$cle]['parPeriode'][$ligne['periode']] ?? 0) + $ligne['nombre'];
            $semaines[$cle]['total'] += $ligne['nombre'];
            $periodesServies[$ligne['periode']] = true;
        }

        $periodes = array_values(array_filter(
            $this->periodes->trouverToutes(),
            static fn (Periode $periode): bool => $periode->isActif() || isset($periodesServies[(int) $periode->getId()]),
        ));
        $semaines = array_values($semaines);

        return ['periodes' => $periodes, 'semaines' => $semaines, 'maximum' => max(array_column($semaines, 'total'))];
    }

    /**
     * @return list<Echeance>
     */
    private function echeances(\DateTimeImmutable $maintenant): array
    {
        $repas = \array_slice($this->repas->trouverCloturesEntre($maintenant, $maintenant->modify('+'.self::ECHEANCES_HEURES.' hours')), 0, self::ECHEANCES);
        $comptes = $this->commandes->compterParRepas($repas);

        return array_map(static function (Repas $repas) use ($comptes, $maintenant): array {
            $minutes = (int) ceil(($repas->getDateLimite()?->getTimestamp() - $maintenant->getTimestamp()) / 60);

            return [
                'repas' => $repas,
                'validees' => $comptes[(int) $repas->getId()]['validees'] ?? 0,
                'brouillons' => $comptes[(int) $repas->getId()]['brouillons'] ?? 0,
                'minutes' => $minutes,
                'urgente' => $minutes < self::URGENTE * 60,
            ];
        }, $repas);
    }

    /**
     * Couverts du jour (synthèse de production, F5.2 : toutes périodes, tous établissements), par période et par
     * établissement de la commande, du plus servi au moins servi.
     *
     * @return array{jour: \DateTimeImmutable, couverts: int, parPeriode: list<array{periode: Periode, couverts: int}>, parEtablissement: list<array{etablissement: Etablissement, couverts: int}>}
     */
    private function production(\DateTimeImmutable $aujourdhui): array
    {
        $synthese = $this->synthese->construire(new FiltreProduction(), $aujourdhui);
        $parPeriode = [];
        $parEtablissement = [];
        foreach ($synthese['bons'] as $bon) {
            $parPeriode[] = ['periode' => $bon['periode'], 'couverts' => $bon['couverts']];
            foreach ($bon['etablissements'] as $etablissement) {
                $id = (int) $etablissement->getId();
                $parEtablissement[$id] ??= ['etablissement' => $etablissement, 'couverts' => 0];
                $parEtablissement[$id]['couverts'] += $bon['couvertsParEtablissement'][$id] ?? 0;
            }
        }
        $collateur = new \Collator('fr_FR');
        $parEtablissement = array_values($parEtablissement);
        usort($parEtablissement, static fn (array $a, array $b): int => $b['couverts'] <=> $a['couverts']
            ?: (int) $collateur->compare($a['etablissement']->getLibelle(), $b['etablissement']->getLibelle()));

        return ['jour' => $aujourdhui, 'couverts' => $synthese['couverts'], 'parPeriode' => $parPeriode, 'parEtablissement' => $parEtablissement];
    }
}
