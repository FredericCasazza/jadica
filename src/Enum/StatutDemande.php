<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * État d'une demande client (RG-14, RG-15). Libellés : statut_demande.* dans messages.fr.yaml.
 */
enum StatutDemande: string implements TranslatableInterface
{
    case EnAttente = 'en_attente';
    case Acceptee = 'acceptee';
    case Refusee = 'refusee';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('statut_demande.'.$this->value, locale: $locale);
    }
}
