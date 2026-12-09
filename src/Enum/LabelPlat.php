<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Label affiché sur un plat (composant Twig Etiquette). Libellés : label_plat.* dans messages.fr.yaml.
 */
enum LabelPlat: string implements TranslatableInterface
{
    case Vegetarien = 'vegetarien';
    case Bio = 'bio';
    case Local = 'local';
    case Maison = 'maison';
    case PecheDurable = 'peche_durable';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('label_plat.'.$this->value, locale: $locale);
    }
}
