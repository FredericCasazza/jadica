<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Donnees\SaisieDuplicationPlage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Duplication des menus d'une plage de dates vers une autre (F3.10).
 *
 * @extends AbstractType<SaisieDuplicationPlage>
 */
final class DuplicationPlageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['du', 'au', 'vers'] as $champ) {
            $builder->add($champ, DateType::class, [
                'label' => 'planning.plage.'.$champ,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'invalid_message' => 'repas.date_invalide',
                'help' => 'vers' === $champ ? 'planning.plage.vers_aide' : null,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieDuplicationPlage::class,
            'csrf_token_id' => 'planning_dupliquer_plage',
        ]);
    }
}
