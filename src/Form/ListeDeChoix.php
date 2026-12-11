<?php

declare(strict_types=1);

namespace App\Form;

/**
 * Choix d'un ChoiceType construits à partir d'objets, valeurs en chaînes : filtres en GET de la gestion (F5.1, F5.2),
 * où une valeur inconnue est ignorée plutôt que refusée.
 */
final class ListeDeChoix
{
    /**
     * @template T of object
     *
     * @param list<T>             $objets
     * @param callable(T): string $libelle
     * @param callable(T): string $valeur
     *
     * @return array<string, string> libellé => valeur
     */
    public static function de(array $objets, callable $libelle, callable $valeur): array
    {
        $choix = [];
        foreach ($objets as $objet) {
            $choix[$libelle($objet)] = $valeur($objet);
        }

        return $choix;
    }
}
