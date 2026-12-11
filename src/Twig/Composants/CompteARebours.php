<?php

declare(strict_types=1);

namespace App\Twig\Composants;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Compte à rebours jusqu'à une date (F4.1, « Prochaine clôture ») : « dans 2 j 4 h », « dans 3 h 12 min »,
 * « dans 8 min 30 s », puis « Clos ». Le texte est calculé ici (affiché sans JavaScript), puis mis à jour chaque seconde
 * par le contrôleur Stimulus « compte-a-rebours », avec les mêmes formats (compte_a_rebours.* dans messages.fr.yaml).
 * <twig:CompteARebours :fin="repas.dateLimite" />.
 */
#[AsTwigComponent('CompteARebours')]
final class CompteARebours
{
    public \DateTimeImmutable $fin;

    public function __construct(
        private readonly TranslatorInterface $traducteur,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * Formats traduits, avec les marqueurs %j%, %h%, %m% et %s%, passés au contrôleur Stimulus.
     *
     * @return array{jours: string, heures: string, minutes: string, clos: string}
     */
    public function getFormats(): array
    {
        return [
            'jours' => $this->traducteur->trans('compte_a_rebours.jours'),
            'heures' => $this->traducteur->trans('compte_a_rebours.heures'),
            'minutes' => $this->traducteur->trans('compte_a_rebours.minutes'),
            'clos' => $this->traducteur->trans('compte_a_rebours.clos'),
        ];
    }

    public function getTexte(): string
    {
        return self::formater($this->fin->getTimestamp() - $this->horloge->now()->getTimestamp(), $this->getFormats());
    }

    /**
     * Même calcul que assets/controllers/compte_a_rebours_controller.js : moins d'une heure, minutes et secondes ; moins
     * d'un jour, heures et minutes ; au-delà, jours et heures ; zéro ou moins, « clos ».
     *
     * @param array{jours: string, heures: string, minutes: string, clos: string} $formats
     */
    public static function formater(int $secondes, array $formats): string
    {
        if ($secondes <= 0) {
            return $formats['clos'];
        }
        $format = match (true) {
            $secondes < 3600 => $formats['minutes'],
            $secondes < 86400 => $formats['heures'],
            default => $formats['jours'],
        };
        $jours = intdiv($secondes, 86400);
        $heures = intdiv($secondes, 3600);

        return strtr($format, [
            '%j%' => (string) $jours,
            '%h%' => (string) ($secondes < 86400 ? $heures : $heures % 24),
            '%m%' => (string) intdiv($secondes % 3600, 60),
            '%s%' => (string) ($secondes % 60),
        ]);
    }
}
