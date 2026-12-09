<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Nouveau mot de passe choisi depuis le lien de réinitialisation (F2.4).
 *
 * @extends AbstractType<array{motDePasse: string|null}>
 */
final class ChangementMotDePasseType extends AbstractType
{
    public const string MOT_DE_PASSE = 'motDePasse';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(self::MOT_DE_PASSE, NouveauMotDePasseType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'changement_mot_de_passe']);
    }
}
