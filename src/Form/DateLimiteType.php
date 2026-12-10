<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Donnees\SaisieDateLimite;
use App\Kernel;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Date limite d'un repas, saisie à la main (RG-1, F3.5), à l'heure de Paris.
 *
 * @extends AbstractType<SaisieDateLimite>
 */
final class DateLimiteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('dateLimite', DateTimeType::class, [
            'label' => 'repas.champ.date_limite',
            'help' => 'repas.champ.date_limite_aide',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'model_timezone' => Kernel::FUSEAU,
            'view_timezone' => Kernel::FUSEAU,
            'invalid_message' => 'repas.date_limite_invalide',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieDateLimite::class,
            'empty_data' => null,
            'csrf_token_id' => 'repas_date_limite',
        ]);
    }
}
