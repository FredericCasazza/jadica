<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Onglets de « Mes commandes » (F4.5), paramètre `?onglet=` de l'adresse. Libellés : mes_commandes.onglet.* dans
 * messages.fr.yaml.
 *
 * - À venir : commandes non annulées dont le repas n'a pas commencé (brouillons compris).
 * - Passées : commandes non annulées dont le repas a commencé.
 * - Annulées : toutes les commandes annulées.
 */
enum OngletCommandes: string implements TranslatableInterface
{
    case AVenir = 'a-venir';
    case Passees = 'passees';
    case Annulees = 'annulees';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('mes_commandes.onglet.'.$this->value, locale: $locale);
    }
}
