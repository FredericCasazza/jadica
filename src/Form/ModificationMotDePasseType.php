<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Changement du mot de passe depuis « Mon compte » (F2.7) : mot de passe actuel, puis le nouveau saisi deux fois.
 *
 * @extends AbstractType<array{motDePasseActuel: string|null, motDePasse: string|null}>
 */
final class ModificationMotDePasseType extends AbstractType
{
    public const string MOT_DE_PASSE_ACTUEL = 'motDePasseActuel';
    public const string MOT_DE_PASSE = 'motDePasse';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(self::MOT_DE_PASSE_ACTUEL, MotDePasseActuelType::class)
            ->add(self::MOT_DE_PASSE, NouveauMotDePasseType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'modification_mot_de_passe']);
    }
}
