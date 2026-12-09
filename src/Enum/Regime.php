<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Régime alimentaire déclaré dans le profil (F2.7). Libellés : regime.* dans messages.fr.yaml.
 */
enum Regime: string implements TranslatableInterface
{
    case Aucun = 'aucun';
    case Vegetarien = 'vegetarien';
    case SansPorc = 'sans_porc';
    case SansGluten = 'sans_gluten';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('regime.'.$this->value, locale: $locale);
    }
}
