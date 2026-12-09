<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Utilisateur;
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

    /**
     * Rôles enregistrés des destinataires (§9). Un administrateur n'a souvent que ROLE_ADMIN en base : la hiérarchie
     * des rôles n'est pas appliquée par une requête, d'où ROLE_ADMIN répété pour les types destinés aux chefs.
     *
     * @return non-empty-list<string>
     */
    public function rolesDestinataires(): array
    {
        return match ($this) {
            self::NouvelleInscription, self::NouvelleDemande => [Utilisateur::ROLE_ADMIN],
            self::CommandeValidee, self::CommandeAnnulee => [Utilisateur::ROLE_CHEF, Utilisateur::ROLE_ADMIN],
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('type_notification.'.$this->value, locale: $locale);
    }
}
