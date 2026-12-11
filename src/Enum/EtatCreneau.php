<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Commande;
use App\Entity\Repas;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * État d'un créneau (un jour, une période) pour un client, dans le bandeau « Cette semaine » de l'accueil (F4.1).
 * Libellés : accueil.etat.* dans messages.fr.yaml.
 */
enum EtatCreneau: string implements TranslatableInterface
{
    /** Aucun repas publié pour l'établissement du client (décision de F4.1, « Menu à venir » de la maquette). */
    case SansMenu = 'sans_menu';
    case ACommander = 'a_commander';
    case Brouillon = 'brouillon';
    case Commande = 'commande';
    /** Date limite atteinte sans commande validée : un brouillon non validé n'est pas servi (RG-11). */
    case Clos = 'clos';
    /** Repas commencé sans commande validée. */
    case Passe = 'passe';

    /**
     * État du créneau, pour un repas publié de l'établissement du client (null : aucun) et la commande du client pour
     * ce repas (une commande annulée compte comme aucune). Ordre : passé, commandé, clos, brouillon, à commander.
     */
    public static function determiner(?Repas $repas, ?Commande $commande, \DateTimeImmutable $maintenant): self
    {
        if (null === $repas) {
            return self::SansMenu;
        }
        $statut = $commande?->getStatut();
        $validee = StatutCommande::Validee === $statut;

        return match (true) {
            !$validee && $maintenant >= $repas->getDebut() => self::Passe,
            $validee => self::Commande,
            $repas->isDateLimiteAtteinte($maintenant) => self::Clos,
            StatutCommande::Brouillon === $statut => self::Brouillon,
            default => self::ACommander,
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('accueil.etat.'.$this->value, locale: $locale);
    }
}
