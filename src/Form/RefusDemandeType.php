<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Refus d'une demande client (F2.6) : motif facultatif, communiqué à l'utilisateur. Un formulaire par demande, nommé
 * d'après elle (DemandeController::formulaireRefus()), pour que chaque fenêtre « Refuser » ait ses propres champs.
 *
 * @extends AbstractType<array{motif: string|null}>
 */
final class RefusDemandeType extends AbstractType
{
    public const int MOTIF_MAX = 500;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('motif', TextareaType::class, [
            'label' => 'demande.refus.motif',
            'help' => 'demande.refus.motif_aide',
            'required' => false,
            'attr' => ['maxlength' => self::MOTIF_MAX, 'rows' => 4],
            'constraints' => [new Assert\Length(max: self::MOTIF_MAX, maxMessage: 'demande.motif_trop_long')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'refus_demande']);
    }
}
