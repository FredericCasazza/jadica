<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mot de passe actuel de l'utilisateur connecté, demandé avant une action sensible de « Mon compte » (F2.7) ; vérifié
 * par la contrainte UserPassword. Non lié aux données du formulaire.
 *
 * @extends AbstractType<string|null>
 */
final class MotDePasseActuelType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'compte.mot_de_passe_actuel',
            'mapped' => false,
            'attr' => ['autocomplete' => 'current-password'],
            // L'une après l'autre : un champ vide n'affiche que « Saisissez… » (UserPassword refuse aussi le vide).
            'constraints' => [new Assert\Sequentially([
                new Assert\NotBlank(message: 'compte.mot_de_passe_actuel_obligatoire'),
                new UserPassword(message: 'compte.mot_de_passe_actuel_incorrect'),
            ])],
        ]);
    }

    public function getParent(): string
    {
        return PasswordType::class;
    }
}
