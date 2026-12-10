<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Form\Donnees\SaisieRepas;
use App\Repository\EtablissementRepository;
use App\Repository\PeriodeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Nouveau repas (F3.5) : date, période et établissements, actifs seulement (RG-19).
 *
 * @extends AbstractType<SaisieRepas>
 */
final class RepasType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => 'repas.champ.date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'repas.date_invalide',
            ])
            ->add('periode', EntityType::class, [
                'class' => Periode::class,
                'query_builder' => static fn (PeriodeRepository $depot) => $depot->requeteActives(),
                'choice_label' => 'libelle',
                'choice_translation_domain' => false,
                'placeholder' => 'repas.champ.periode_choisir',
                'label' => 'repas.champ.periode',
                'invalid_message' => 'repas.periode_obligatoire',
            ])
            ->add('etablissements', EntityType::class, [
                'class' => Etablissement::class,
                'query_builder' => static fn (EtablissementRepository $depot) => $depot->requeteActifs(),
                'choice_label' => 'libelle',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'label' => 'repas.champ.etablissements',
                'invalid_message' => 'repas.etablissement_invalide',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieRepas::class,
            'csrf_token_id' => 'repas_creer',
        ]);
    }
}
