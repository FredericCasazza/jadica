<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Forme dessinée sur l'assiette illustrée d'un plat (maquette, docs/maquette/js/ui.js).
 * Les formes « bol » sont servies dans une assiette creuse.
 */
enum FormeAssiette: string
{
    case Soupe = 'soupe';
    case Creme = 'creme';
    case CremeBrulee = 'creme_brulee';
    case Pot = 'pot';
    case Mijote = 'mijote';
    case Rapee = 'rapee';
    case Salade = 'salade';
    case Graine = 'graine';
    case Puree = 'puree';
    case Pates = 'pates';
    case Frites = 'frites';
    case LegumeLong = 'legume_long';
    case LegumeRond = 'legume_rond';
    case LegumeMix = 'legume_mix';
    case Poisson = 'poisson';
    case Viande = 'viande';
    case Volaille = 'volaille';
    case Boulettes = 'boulettes';
    case Gratin = 'gratin';
    case Tarte = 'tarte';
    case TarteSalee = 'tarte_salee';
    case Gateau = 'gateau';
    case Fromage = 'fromage';
    case FromageRond = 'fromage_rond';
    case FruitAgrume = 'fruit_agrume';
    case FruitPomme = 'fruit_pomme';
    case FruitPoire = 'fruit_poire';
    case SaladeFruits = 'salade_fruits';
    case Oeuf = 'oeuf';
    case Omelette = 'omelette';
    case Terrine = 'terrine';

    public function estUnBol(): bool
    {
        return \in_array($this, [self::Soupe, self::Creme, self::CremeBrulee, self::Mijote, self::SaladeFruits], true);
    }
}
