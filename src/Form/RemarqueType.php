<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Commande;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Remarque pour la cuisine, dans le plateau de la composition d'un repas (F4.3) : 140 caractères au plus.
 *
 * @extends AbstractType<array{remarque: string|null}>
 */
final class RemarqueType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('remarque', TextareaType::class, [
            'label' => 'composition.remarque.libelle',
            'required' => false,
            'constraints' => [new Length(max: Commande::LONGUEUR_REMARQUE, maxMessage: 'composition.remarque.trop_longue')],
            'attr' => [
                'rows' => 2,
                'maxlength' => Commande::LONGUEUR_REMARQUE,
                'placeholder' => 'composition.remarque.exemple',
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'composition_remarque']);
    }
}
