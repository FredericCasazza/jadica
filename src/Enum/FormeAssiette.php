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
    case Charcuterie = 'charcuterie';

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
            self::Soupe => ['#F5981E', '#FBEACB', '#5E9A2E'],
            self::Creme => ['#FBE6AE', '#F0D38C', '#9A5A2B'],
            self::CremeBrulee => ['#F8C843', '#EC8A1F', '#A3380F'],
            self::Pot => ['#FBE9BE', '#F5C51E', '#8A4A1F'],
            self::Mijote => ['#8A3F24', '#B5441C', '#4E9A2E'],
            self::Rapee => ['#EE8A2E', '#F4A955', '#5E8C3A'],
            self::Salade => ['#6BAA2E', '#B9DC5A', '#F0623A'],
            self::Graine => ['#F3CF48', '#F8F3E6', '#9A5A30'],
            self::Puree => ['#F4D57E', '#FDEDB2', '#5BA03A'],
            self::Pates => ['#FFF88F', '#FFFB7A', '#F7EFBB'],
            self::Frites => ['#F8B823', '#FDD34B', '#D9840F'],
            self::LegumeLong => ['#5E982C', '#9CC75A', '#E8622A'],
            self::LegumeRond => ['#74AE30', '#8DC23E', '#4C8A1E'],
            self::LegumeMix => ['#F27B1F', '#3F7E2B', '#F7EAC4'],
            self::Poisson => ['#FBF6EA', '#F2C25A', '#F8D21C'],
            self::Viande => ['#8E2F23', '#B04A36', '#5E8C3A'],
            self::Volaille => ['#EFE3C8', '#EE8E2A', '#5E8C3A'],
            self::Boulettes => ['#B4532C', '#DC4A2C', '#5E9A3A'],
            self::Gratin => ['#F8C536', '#E3862B', '#FCE5A0'],
            self::Tarte => ['#D9A55A', '#C4623A', '#F3D58A'],
            self::TarteSalee => ['#F8DC4A', '#EBA43A', '#6DB33A'],
            self::Gateau => ['#B0532D', '#87391D', '#F6E2C2'],
            self::Fromage => ['#FADB74', '#FDEEAA', '#E59B35'],
            self::FromageRond => ['#FBE8A8', '#F6EEDD', '#E8B565'],
            self::FruitAgrume => ['#F29A2E', '#F7C25A', '#5E8C3A'],
            self::FruitPomme => ['#E05540', '#FDEBCB', '#8A4A22'],
            self::FruitPoire => ['#F2DC2A', '#FBF3D2', '#8A4A22'],
            self::SaladeFruits => ['#EE4A36', '#FBC21E', '#8CB82A'],
            self::Oeuf => ['#FBF8EE', '#FDBA14', '#5E9A3A'],
            self::Omelette => ['#F9D42E', '#EFA02A', '#4E9A2E'],
            self::Terrine => ['#DC8E45', '#EE9C92', '#7FB52E'],
            self::Charcuterie => ['#F6A7A4', '#E06A5C', '#7FB52E'],
        };
    }

    public function estUnBol(): bool
    {
        return \in_array($this, [self::Soupe, self::Creme, self::CremeBrulee, self::Mijote, self::SaladeFruits], true);
    }
}
