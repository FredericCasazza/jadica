<?php

declare(strict_types=1);

namespace App\Service;

use App\Kernel;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Messages du bilan d'une duplication (F3.8) : cases ignorées (critère : « signalées et ignorées »), plats et
 * établissements non copiés. Au-delà de CASES_DETAILLEES cases ignorées (F3.10), les suivantes sont seulement
 * comptées. Le message de réussite, propre à chaque écran, n'en fait pas partie.
 */
final readonly class MessagesDuplication
{
    /** Chaque case nomme ses établissements (une dizaine en production) : au-delà, le message remplirait l'écran. */
    private const int CASES_DETAILLEES = 5;

    public function __construct(private TranslatorInterface $traducteur)
    {
    }

    /** @return list<string> */
    public function avertissements(BilanDuplication $bilan): array
    {
        $messages = [];
        if ([] !== $bilan->ignorees) {
            $format = new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'EEEE d MMMM');
            $cases = array_map(fn (array $case): string => $this->traducteur->trans('repas.duplication.case', [
                '%date%' => $format->format($case['date']),
                '%periode%' => $case['periode']->getLibelle(),
                '%raison%' => $this->traducteur->trans('repas.duplication.raison.'.$case['raison'], ['%etablissements%' => implode(', ', $case['etablissements'])]),
            ]), \array_slice($bilan->ignorees, 0, self::CASES_DETAILLEES));
            $autres = \count($bilan->ignorees) - \count($cases);
            if ($autres > 0) {
                $cases[] = $this->traducteur->trans('repas.duplication.autres_cases', ['%count%' => $autres]);
            }
            $messages[] = $this->traducteur->trans('repas.duplication.ignorees', ['%cases%' => implode(' ; ', $cases), '%count%' => \count($bilan->ignorees)]);
        }
        if ([] !== $bilan->platsEcartes) {
            $messages[] = $this->traducteur->trans('repas.duplication.plats_ecartes', ['%plats%' => implode(', ', $bilan->platsEcartes), '%count%' => \count($bilan->platsEcartes)]);
        }
        if ([] !== $bilan->etablissementsEcartes) {
            $messages[] = $this->traducteur->trans('repas.duplication.etablissements_ecartes', ['%etablissements%' => implode(', ', $bilan->etablissementsEcartes), '%count%' => \count($bilan->etablissementsEcartes)]);
        }

        return $messages;
    }
}
