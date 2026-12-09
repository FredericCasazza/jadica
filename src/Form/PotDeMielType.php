<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Pot de miel des formulaires publics (§2) : champ caché hors de l'écran (classe pot-de-miel), ignoré des lecteurs
 * d'écran et du clavier, qu'un humain laisse vide. Le contrôleur refuse en silence un formulaire où il est rempli.
 *
 * @extends AbstractType<string|null>
 */
final class PotDeMielType extends AbstractType
{
    /** Nom du champ dans chaque formulaire qui l'utilise. */
    public const string NOM = 'siteWeb';

    /**
     * Le pot de miel de ce formulaire a-t-il été rempli (par un robot) ?
     *
     * @param FormInterface<mixed> $formulaire
     */
    public static function estRempli(FormInterface $formulaire): bool
    {
        return '' !== trim((string) $formulaire->get(self::NOM)->getData());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mapped' => false,
            'required' => false,
            'label' => 'pot_de_miel.libelle',
            'row_attr' => ['class' => 'pot-de-miel', 'aria-hidden' => 'true'],
            'attr' => ['tabindex' => '-1', 'autocomplete' => 'off'],
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
