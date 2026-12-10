<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\CategoriePlat;
use App\Form\Donnees\SaisieCategorie;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Catégorie de plats, à la création comme à la modification (F3.3) : libellé, limite de choix, obligatoire, position.
 *
 * @extends AbstractType<SaisieCategorie>
 */
final class CategoriePlatType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle', TextType::class, [
                'label' => 'categorie.fiche.libelle',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 35, 'placeholder' => 'categorie.fiche.libelle_exemple'],
            ])
            ->add('limiteChoix', IntegerType::class, [
                'label' => 'categorie.fiche.limite',
                'help' => 'categorie.fiche.limite_aide',
                'help_translation_parameters' => ['%max%' => CategoriePlat::LIMITE_MAXIMUM],
                'invalid_message' => 'categorie.nombre_invalide',
                'attr' => ['min' => 0, 'max' => CategoriePlat::LIMITE_MAXIMUM, 'inputmode' => 'numeric'],
            ])
            ->add('obligatoire', CheckboxType::class, [
                'label' => 'categorie.fiche.obligatoire',
                'help' => 'categorie.fiche.obligatoire_aide',
                'required' => false,
            ])
            ->add('position', IntegerType::class, [
                'label' => 'categorie.fiche.position',
                'help' => 'categorie.fiche.position_aide',
                'invalid_message' => 'categorie.nombre_invalide',
                'attr' => ['min' => 0, 'max' => CategoriePlat::POSITION_MAXIMUM, 'inputmode' => 'numeric'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieCategorie::class,
            'csrf_token_id' => 'categorie',
        ]);
    }
}
