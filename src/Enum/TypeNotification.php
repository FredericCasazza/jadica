<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Type de notification interne (§9) ; chaque chef et administrateur choisit ceux qu'il reçoit. Libellés : type_notification.* dans messages.fr.yaml.
 */
enum TypeNotification: string implements TranslatableInterface
{
    case NouvelleInscription = 'nouvelle_inscription';
    case NouvelleDemande = 'nouvelle_demande';
    case CommandeValidee = 'commande_validee';
    case CommandeAnnulee = 'commande_annulee';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('type_notification.'.$this->value, locale: $locale);
    }
}
