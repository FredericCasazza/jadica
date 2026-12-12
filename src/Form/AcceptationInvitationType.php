<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Activation d'un compte depuis le lien d'invitation (F2.5) : mot de passe deux fois et consentement, comme à
 * l'inscription.
 *
 * @extends AbstractType<array{motDePasse: string|null, consentement: bool}>
 */
final class AcceptationInvitationType extends AbstractType
{
    public const string MOT_DE_PASSE = 'motDePasse';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(self::MOT_DE_PASSE, NouveauMotDePasseType::class)
            ->add('consentement', ConsentementType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'acceptation_invitation']);
    }
}
