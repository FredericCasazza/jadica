<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * État d'une commande, porté par le workflow « commande » (§8). Libellés : statut_commande.* dans messages.fr.yaml.
 */
enum StatutCommande: string implements TranslatableInterface
{
    case Brouillon = 'brouillon';
    case Validee = 'validee';
    case Annulee = 'annulee';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('statut_commande.'.$this->value, locale: $locale);
    }
}
