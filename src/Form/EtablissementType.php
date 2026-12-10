<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Donnees\SaisieEtablissement;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Libellé d'un établissement, à la création comme à la modification (F3.1).
 *
 * @extends AbstractType<SaisieEtablissement>
 */
final class EtablissementType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('libelle', TextType::class, [
            'label' => 'etablissement.fiche.libelle',
            'empty_data' => '',
            'attr' => ['autocomplete' => 'off', 'maxlength' => 255, 'placeholder' => 'etablissement.fiche.libelle_exemple'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieEtablissement::class,
            'csrf_token_id' => 'etablissement',
        ]);
    }
}
