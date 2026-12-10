<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Repas;
use App\Kernel;
use App\Repository\EtablissementRepository;
use App\Repository\PeriodeRepository;
use App\Repository\RepasRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Planning des menus (F3.8) : grille d'une semaine, jours (lundi à dimanche) en colonnes, périodes en lignes.
 *
 * Lignes : les périodes actives (RG-19), plus les périodes suspendues qui ont un repas dans la semaine, dans l'ordre
 * d'affichage. Une case peut contenir plusieurs repas (l'unicité porte sur l'établissement) ; elle est « créable » si
 * elle n'est pas passée et qu'un établissement actif n'y est pas encore servi (filtré : cet établissement).
 * Quatre requêtes : repas de la semaine, périodes actives, établissements actifs, brouillons de la semaine.
 */
final readonly class PlanningSemaine
{
    public function __construct(
        private RepasRepository $repas,
        private PeriodeRepository $periodes,
        private EtablissementRepository $etablissements,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{
     *     jours: list<\DateTimeImmutable>,
     *     lignes: list<array{periode: Periode, cases: list<array{date: \DateTimeImmutable, repas: list<Repas>, creable: bool, passe: bool}>}>,
     *     repas: list<Repas>,
     *     brouillons: int,
     * } brouillons : repas non publiés d'aujourd'hui au dimanche, de tous les établissements quel que soit le filtre,
     *   comme « Publier la semaine » (revue de F3.8)
     */
    public function construire(\DateTimeImmutable $lundi, ?Etablissement $filtre = null): array
    {
        if ('1' !== $lundi->format('N')) {
            throw new \InvalidArgumentException('La semaine commence un lundi.');
        }

        $aujourdhui = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
        $repas = $this->repas->trouverSemaine($lundi, $filtre);
        $jours = array_map(static fn (int $n): \DateTimeImmutable => $lundi->modify(\sprintf('+%d days', $n)), range(0, 6));

        $parCase = [];
        $periodes = [];
        foreach ($repas as $unRepas) {
            $periode = $unRepas->getPeriode() ?? throw new \LogicException('Repas sans période.');
            $periodes[(int) $periode->getId()] = $periode;
            $parCase[RepasRepository::cleCase($unRepas->getDate() ?? throw new \LogicException('Repas sans date.'), (int) $periode->getId())][] = $unRepas;
        }
        /** @var list<Periode> $actives */
        $actives = $this->periodes->requeteActives()->getQuery()->getResult();
        foreach ($actives as $periode) {
            $periodes[(int) $periode->getId()] = $periode;
        }
        uasort($periodes, static fn (Periode $a, Periode $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);

        $actifs = null === $filtre
            ? array_map(static fn (Etablissement $e): int => (int) $e->getId(), $this->etablissements->requeteActifs()->getQuery()->getResult())
            : ($filtre->isActif() ? [(int) $filtre->getId()] : []);

        $lignes = [];
        foreach ($periodes as $identifiant => $periode) {
            $cases = [];
            foreach ($jours as $jour) {
                $contenu = $parCase[RepasRepository::cleCase($jour, $identifiant)] ?? [];
                $servis = [];
                foreach ($contenu as $unRepas) {
                    foreach ($unRepas->getEtablissements() as $etablissement) {
                        $servis[] = (int) $etablissement->getId();
                    }
                }
                $passe = $jour->format('Y-m-d') < $aujourdhui;
                $cases[] = [
                    'date' => $jour,
                    'repas' => $contenu,
                    'passe' => $passe,
                    'creable' => !$passe && $periode->isActif() && [] !== array_diff($actifs, $servis),
                ];
            }
            $lignes[] = ['periode' => $periode, 'cases' => $cases];
        }

        return [
            'jours' => $jours,
            'lignes' => $lignes,
            'repas' => $repas,
            // Brouillons que « Publier la semaine » publiera : d'aujourd'hui (revue de F3.6) au dimanche, pour tous les
            // établissements, même filtré (revue de F3.8).
            'brouillons' => $this->repas->compterEntre(new \DateTimeImmutable(max($lundi->format('Y-m-d'), $aujourdhui)), $lundi->modify('+6 days'), false),
        ];
    }
}
