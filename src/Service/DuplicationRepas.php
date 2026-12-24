<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Exception\DuplicationImpossibleException;
use App\Kernel;
use App\Repository\RepasRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Duplication d'un repas vers une date et une période, d'une semaine entière vers une autre semaine (F3.8, RG-12), ou
 * d'une plage de dates vers une autre (F3.10).
 *
 * La copie reprend les plats proposés (ordre, plat du jour, suggestion du chef) et les établissements ; elle n'est pas
 * publiée (RG-2), sa date limite est recalculée (RG-1) et elle n'a aucune commande (D-5). Les plats suspendus (ou de
 * catégorie suspendue) et les établissements désactivés ne sont pas copiés (RG-19, décision de F3.8) ; jamais de
 * doublon date + période + établissement.
 */
final readonly class DuplicationRepas
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RepasRepository $repas,
        private CalculateurDateLimite $calculateur,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Copie un repas vers une date et une période. Refusée si un des établissements actifs du repas est déjà servi à
     * cette date et pour cette période.
     *
     * @throws DuplicationImpossibleException
     */
    public function dupliquer(Repas $source, \DateTimeImmutable $date, Periode $periode): BilanDuplication
    {
        if ($date->format('Y-m-d') < $this->aujourdhui()) {
            throw new DuplicationImpossibleException('repas.duplication.date_passee');
        }
        if (!$periode->isActif()) {
            throw new DuplicationImpossibleException('repas.duplication.periode_suspendue');
        }

        [$actifs, $desactives] = $this->trierEtablissements($source);
        if ([] === $actifs) {
            throw new DuplicationImpossibleException('repas.duplication.aucun_etablissement');
        }
        $enConflit = $this->repas->trouverEtablissementsEnConflit($date, $periode, $actifs);
        if ([] !== $enConflit) {
            throw new DuplicationImpossibleException('repas.duplication.doublon', ['%etablissements%' => implode(', ', array_map(static fn (Etablissement $e): string => (string) $e->getLibelle(), $enConflit)), '%count%' => \count($enConflit)]);
        }

        $ecartes = [];
        $copie = $this->copier($source, $date, $periode, $actifs, $ecartes);
        $this->entityManager->persist($copie);
        $this->entityManager->flush();

        return new BilanDuplication([$copie], [], $ecartes, $desactives);
    }

    /**
     * Copie les repas d'une semaine (du lundi au dimanche) vers une autre, au même jour (dupliquerPlage()).
     *
     * @throws \InvalidArgumentException si les deux dates ne sont pas des lundis ou désignent la même semaine
     */
    public function dupliquerSemaine(\DateTimeImmutable $source, \DateTimeImmutable $cible): BilanDuplication
    {
        if ('1' !== $source->format('N') || '1' !== $cible->format('N')) {
            throw new \InvalidArgumentException('Une semaine commence un lundi.');
        }
        if ($source->format('Y-m-d') === $cible->format('Y-m-d')) {
            throw new \InvalidArgumentException('La semaine cible doit être différente de la semaine source.');
        }

        return $this->dupliquerPlage($source, $source->modify('+6 days'), $cible);
    }

    /**
     * F3.10 : copie les repas d'une plage de dates (premier et dernier jours inclus) vers la plage de même durée qui
     * commence au jour cible, pour la même période, en une transaction : le premier jour va au premier jour, et ainsi de
     * suite. Les jours passés de la plage cible, les périodes suspendues et les établissements déjà servis sont ignorés
     * et signalés (critère de F3.8) ; un repas dont aucun établissement n'est libre n'est pas copié.
     *
     * @throws \InvalidArgumentException si la plage est inversée ou si les deux plages se chevauchent
     */
    public function dupliquerPlage(\DateTimeImmutable $du, \DateTimeImmutable $au, \DateTimeImmutable $cible): BilanDuplication
    {
        if ($au->format('Y-m-d') < $du->format('Y-m-d')) {
            throw new \InvalidArgumentException('La plage source finit avant de commencer.');
        }
        $finCible = $cible->modify(\sprintf('+%d days', (int) $du->diff($au)->days));
        if ($cible->format('Y-m-d') <= $au->format('Y-m-d') && $finCible->format('Y-m-d') >= $du->format('Y-m-d')) {
            throw new \InvalidArgumentException('Les plages source et cible se chevauchent.');
        }

        $aujourdhui = $this->aujourdhui();
        $decalage = (int) $du->diff($cible)->format('%r%a');
        $occupations = $this->repas->trouverOccupationsEntre($cible, $finCible);

        $copies = [];
        $ignorees = [];
        $platsEcartes = [];
        $etablissementsEcartes = [];
        foreach ($this->repas->trouverEntre($du, $au) as $repas) {
            $periode = $repas->getPeriode() ?? throw new \LogicException('Repas sans période.');
            $date = ($repas->getDate() ?? throw new \LogicException('Repas sans date.'))->modify(\sprintf('%+d days', $decalage));
            if ($date->format('Y-m-d') < $aujourdhui) {
                $ignorees[] = ['date' => $date, 'periode' => $periode, 'raison' => BilanDuplication::JOUR_PASSE, 'etablissements' => []];
                continue;
            }
            if (!$periode->isActif()) {
                $ignorees[] = ['date' => $date, 'periode' => $periode, 'raison' => BilanDuplication::PERIODE_SUSPENDUE, 'etablissements' => []];
                continue;
            }

            [$actifs, $desactives] = $this->trierEtablissements($repas);
            $etablissementsEcartes = [...$etablissementsEcartes, ...$desactives];
            $occupes = $occupations[RepasRepository::cleCase($date, (int) $periode->getId())] ?? [];
            $libres = array_values(array_filter($actifs, static fn (Etablissement $e): bool => !\in_array($e->getId(), $occupes, true)));
            $dejaServis = array_values(array_filter($actifs, static fn (Etablissement $e): bool => \in_array($e->getId(), $occupes, true)));
            if ([] !== $dejaServis) {
                $ignorees[] = [
                    'date' => $date,
                    'periode' => $periode,
                    'raison' => BilanDuplication::DEJA_SERVI,
                    'etablissements' => array_map(static fn (Etablissement $e): string => (string) $e->getLibelle(), $dejaServis),
                ];
            }
            if ([] === $libres) {
                continue;
            }

            $copies[] = $this->copier($repas, $date, $periode, $libres, $platsEcartes);
        }

        $this->entityManager->wrapInTransaction(function () use ($copies): void {
            foreach ($copies as $copie) {
                $this->entityManager->persist($copie);
            }
            $this->entityManager->flush();
        });

        return new BilanDuplication($copies, $ignorees, array_values(array_unique($platsEcartes)), array_values(array_unique($etablissementsEcartes)));
    }

    /**
     * @param list<Etablissement> $etablissements
     * @param list<string>        $platsEcartes   complétée des libellés des plats non copiés
     */
    private function copier(Repas $source, \DateTimeImmutable $date, Periode $periode, array $etablissements, array &$platsEcartes): Repas
    {
        $copie = $source->copier($date, $periode, $etablissements, static function (Plat $plat) use (&$platsEcartes): bool {
            $proposable = $plat->isActif() && true === $plat->getCategorie()?->isActif();
            if (!$proposable) {
                $platsEcartes[] = (string) $plat->getLibelle();
            }

            return $proposable;
        });
        $copie->setDateLimite($this->calculateur->calculer($date, $periode));
        $platsEcartes = array_values(array_unique($platsEcartes));

        return $copie;
    }

    /**
     * Établissements du repas : actifs (copiés), et libellés des désactivés (écartés, RG-19).
     *
     * @return array{0: list<Etablissement>, 1: list<string>}
     */
    private function trierEtablissements(Repas $repas): array
    {
        $actifs = [];
        $desactives = [];
        foreach ($repas->getEtablissements() as $etablissement) {
            if ($etablissement->isActif()) {
                $actifs[] = $etablissement;
            } else {
                $desactives[] = (string) $etablissement->getLibelle();
            }
        }

        return [$actifs, $desactives];
    }

    private function aujourdhui(): string
    {
        return $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->format('Y-m-d');
    }
}
