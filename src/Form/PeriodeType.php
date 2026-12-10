<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Periode;
use App\Form\Donnees\SaisiePeriode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Période, à la création comme à la modification (F3.2) : libellé, heure de début, délai de réservation, position.
 *
 * @extends AbstractType<SaisiePeriode>
 */
final class PeriodeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle', TextType::class, [
                'label' => 'periode.fiche.libelle',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 25, 'placeholder' => 'periode.fiche.libelle_exemple'],
            ])
            ->add('heureDebut', TimeType::class, [
                'label' => 'periode.fiche.heure_debut',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'periode.heure_invalide',
            ])
            ->add('delaiReservation', IntegerType::class, [
                'label' => 'periode.fiche.delai',
                'help' => 'periode.fiche.delai_aide',
                'help_translation_parameters' => ['%max%' => Periode::DELAI_MAXIMUM],
                'invalid_message' => 'periode.nombre_invalide',
                'attr' => ['min' => 0, 'max' => Periode::DELAI_MAXIMUM, 'inputmode' => 'numeric'],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'periode.fiche.position',
                'help' => 'periode.fiche.position_aide',
                'invalid_message' => 'periode.nombre_invalide',
                'attr' => ['min' => 0, 'max' => Periode::POSITION_MAXIMUM, 'inputmode' => 'numeric'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisiePeriode::class,
            'csrf_token_id' => 'periode',
        ]);
    }
}
