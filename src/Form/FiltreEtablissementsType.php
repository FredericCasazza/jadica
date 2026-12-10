<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Donnees\FiltreEtablissements;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Filtres de la liste des établissements (F3.1), envoyés en GET sans préfixe : ?q=…&statut=…
 * Le statut est choisi par des liens (Tous, Actifs, Inactifs) ; une valeur inconnue est ignorée, sans erreur affichée.
 *
 * @extends AbstractType<FiltreEtablissements>
 */
final class FiltreEtablissementsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('q', SearchType::class, [
                'property_path' => 'recherche',
                'label' => 'etablissement.filtre.recherche',
                'required' => false,
                'attr' => ['placeholder' => 'etablissement.filtre.recherche_exemple', 'maxlength' => 255],
            ])
            ->add('statut', ChoiceType::class, [
                'required' => false,
                'choices' => [
                    'etablissement.filtre.actifs' => FiltreEtablissements::ACTIFS,
                    'etablissement.filtre.inactifs' => FiltreEtablissements::INACTIFS,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FiltreEtablissements::class,
            'method' => 'GET',
            'csrf_protection' => false,
            'allow_extra_fields' => true,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
