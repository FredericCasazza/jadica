<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Choix d'un mot de passe, saisi deux fois (inscription, mot de passe oublié) : 8 caractères au moins. Non lié à
 * l'entité : le contrôleur lit la valeur en clair et la confie au service qui la hache.
 *
 * @extends AbstractType<string|null>
 */
final class NouveauMotDePasseType extends AbstractType
{
    public const int LONGUEUR_MIN = 8;
    /** Longueur maximale acceptée par le hacheur de mots de passe de Symfony. */
    public const int LONGUEUR_MAX = 4096;

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'nouveau_mot_de_passe.differents',
            'first_options' => [
                'label' => 'nouveau_mot_de_passe.libelle',
                'help' => 'nouveau_mot_de_passe.aide',
                'help_translation_parameters' => ['%min%' => self::LONGUEUR_MIN],
                'attr' => ['autocomplete' => 'new-password', 'minlength' => self::LONGUEUR_MIN],
            ],
            'second_options' => [
                'label' => 'nouveau_mot_de_passe.confirmation',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'constraints' => [
                new Assert\NotBlank(message: 'nouveau_mot_de_passe.obligatoire'),
                new Assert\Length(min: self::LONGUEUR_MIN, max: self::LONGUEUR_MAX, minMessage: 'nouveau_mot_de_passe.trop_court'),
            ],
        ]);
    }

    public function getParent(): string
    {
        return RepeatedType::class;
    }
}
