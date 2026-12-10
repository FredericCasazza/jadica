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

    /**
     * Couleurs proposées pour cette forme (principale, secondaire, accent, `#RRGGBB`), appliquées dans la fiche plat
     * quand la forme est choisie ou proposée d'après l'intitulé (demande du responsable du projet, revue de F3.5) :
     * soupe et frites plutôt jaunes, viande et boulettes plutôt rouges, volaille et crème plutôt blanc cassé.
     *
     * @return array{string, string, string}
     */
    public function couleurs(): array
    {
        return match ($this) {
            self::Soupe => ['#E8B04A', '#F7E3C6', '#6F8A3C'],
            self::Creme => ['#F4EAD2', '#E5D3A8', '#9C5A2E'],
            self::CremeBrulee => ['#E9B65A', '#F5E6B8', '#9C5A2E'],
            self::Pot => ['#F4EFE4', '#E8C66A', '#9C5A2E'],
            self::Mijote => ['#8B4A2B', '#C4623A', '#6F8A3C'],
            self::Rapee => ['#EE8A2E', '#F4A955', '#5E8C3A'],
            self::Salade => ['#7FA650', '#B5CF7A', '#C4623A'],
            self::Graine => ['#E3C88A', '#F2E2B8', '#6F8A3C'],
            self::Puree => ['#F1DFA6', '#F8EDC8', '#6F8A3C'],
            self::Pates => ['#EBCB7A', '#F5E0A8', '#B83A2E'],
            self::Frites => ['#E9B74E', '#F3CF72', '#C4623A'],
            self::LegumeLong => ['#6F9A3E', '#9DBF6B', '#C4623A'],
            self::LegumeRond => ['#C4623A', '#E58B3A', '#6F8A3C'],
            self::LegumeMix => ['#E58B3A', '#7FA650', '#C4623A'],
            self::Poisson => ['#E8DCC8', '#F5EFE4', '#E8B04A'],
            self::Viande => ['#8E2F23', '#B04A36', '#5E8C3A'],
            self::Volaille => ['#EFE3C8', '#E2C49A', '#5E7F34'],
            self::Boulettes => ['#8E2F23', '#B5432F', '#E8C66A'],
            self::Gratin => ['#E0A84A', '#F3D58A', '#8B5A2B'],
            self::Tarte => ['#D9A55A', '#C4623A', '#F3D58A'],
            self::TarteSalee => ['#E8C66A', '#D9A55A', '#6F8A3C'],
            self::Gateau => ['#5A3424', '#8B5A3C', '#F4EFE4'],
            self::Fromage => ['#F2D27A', '#F8E6B0', '#C9A25A'],
            self::FromageRond => ['#F4EFE4', '#E8DCC8', '#C9A25A'],
            self::FruitAgrume => ['#F29A2E', '#F7C25A', '#5E8C3A'],
            self::FruitPomme => ['#C9332E', '#E8584A', '#6F8A3C'],
            self::FruitPoire => ['#C9C25A', '#E3DC8A', '#8B5A2B'],
            self::SaladeFruits => ['#E8584A', '#F29A2E', '#7FA650'],
            self::Oeuf => ['#F8F4EA', '#F2C14E', '#6F8A3C'],
            self::Omelette => ['#F2D27A', '#F7E3A0', '#6F8A3C'],
            self::Terrine => ['#B5654A', '#D48A6A', '#6F8A3C'],
        };
    }

    public function estUnBol(): bool
    {
        return \in_array($this, [self::Soupe, self::Creme, self::CremeBrulee, self::Mijote, self::SaladeFruits], true);
    }
}
