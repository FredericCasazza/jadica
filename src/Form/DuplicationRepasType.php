<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Periode;
use App\Form\Donnees\SaisieDuplicationRepas;
use App\Repository\PeriodeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Duplication d'un repas (F3.8) : date et période de la copie, périodes actives seulement (RG-19).
 *
 * @extends AbstractType<SaisieDuplicationRepas>
 */
final class DuplicationRepasType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => 'repas.duplication.date',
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
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieDuplicationRepas::class,
            'csrf_token_id' => 'repas_dupliquer',
        ]);
    }
}
