<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Commande;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * État d'une commande montré au client dans « Mes commandes » (F4.5) : son statut, sauf pour un brouillon dont la date
 * limite est atteinte, qui ne sera pas servi (RG-11). Libellés : mes_commandes.etat.* dans messages.fr.yaml.
 */
enum EtatCommande: string implements TranslatableInterface
{
    case Brouillon = 'brouillon';
    case Validee = 'validee';
    case Annulee = 'annulee';
    case NonValideeATemps = 'non_validee';

    public static function de(Commande $commande, \DateTimeImmutable $maintenant): self
    {
        return match ($commande->getStatut()) {
            StatutCommande::Validee => self::Validee,
            StatutCommande::Annulee => self::Annulee,
            StatutCommande::Brouillon => $commande->getRepas()->isDateLimiteAtteinte($maintenant) ? self::NonValideeATemps : self::Brouillon,
        };
    }

    /** Ton de la puce (composant Puce). */
    public function ton(): string
    {
        return match ($this) {
            self::Brouillon => 'ochre',
            self::Validee => 'green',
            self::Annulee => 'red',
            self::NonValideeATemps => 'muted',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('mes_commandes.etat.'.$this->value, locale: $locale);
    }
}
