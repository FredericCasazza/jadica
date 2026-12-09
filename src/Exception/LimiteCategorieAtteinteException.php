<?php

declare(strict_types=1);

namespace App\Exception;

use App\Entity\CategoriePlat;

/**
 * RG-7 : la commande a déjà autant de plats de cette catégorie que sa limite de choix le permet.
 */
final class LimiteCategorieAtteinteException extends \DomainException
{
    public function __construct(public readonly CategoriePlat $categorie)
    {
        parent::__construct(\sprintf('La catégorie « %s » est limitée à %d plat(s) par commande.', $categorie->getLibelle(), $categorie->getLimiteChoix()));
    }
}
