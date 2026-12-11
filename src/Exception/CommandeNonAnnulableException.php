<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Annulation d'une commande (F4.6) : la commande n'est pas (ou plus) validée, par exemple déjà annulée par un premier
 * envoi du formulaire. Seule une commande validée s'annule ; un brouillon se retire du panier (décision de F4.6).
 */
final class CommandeNonAnnulableException extends \DomainException
{
}
