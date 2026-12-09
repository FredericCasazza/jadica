<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mot de passe oublié (F2.4) : adresse e-mail du compte, et pot de miel.
 *
 * @extends AbstractType<array{email: string, siteWeb: string|null}>
 */
final class DemandeReinitialisationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'mot_de_passe_oublie.email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email', 'maxlength' => 180, 'placeholder' => 'connexion.email_exemple', 'autofocus' => true],
                'constraints' => [
                    new Assert\NotBlank(message: 'mot_de_passe_oublie.email_obligatoire'),
                    new Assert\Email(),
                    new Assert\Length(max: 180),
                ],
            ])
            ->add(PotDeMielType::NOM, PotDeMielType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // Jeton lié à la session, pas le jeton sans état « submit » (voir InscriptionType).
            'csrf_token_id' => 'mot_de_passe_oublie',
        ]);
    }
}
