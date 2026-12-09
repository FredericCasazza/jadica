<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Suppression de son compte depuis « Mon compte » (F2.7), confirmée par le mot de passe actuel.
 *
 * @extends AbstractType<array{motDePasseActuel: string|null}>
 */
final class SuppressionCompteType extends AbstractType
{
    public const string MOT_DE_PASSE_ACTUEL = 'motDePasseActuel';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(self::MOT_DE_PASSE_ACTUEL, MotDePasseActuelType::class, ['label' => 'compte.suppression.mot_de_passe']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'suppression_compte']);
    }
}
