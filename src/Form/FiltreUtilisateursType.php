<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\RoleUtilisateur;
use App\Form\Donnees\FiltreUtilisateurs;
use App\Repository\EtablissementRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Filtres de la liste des utilisateurs (F2.8), envoyés en GET sans préfixe : ?q=…&role=…&etablissement=…&statut=…
 * Une valeur inconnue est ignorée (le champ reste vide), sans erreur affichée.
 *
 * @extends AbstractType<FiltreUtilisateurs>
 */
final class FiltreUtilisateursType extends AbstractType
{
    public function __construct(
        private readonly EtablissementRepository $etablissements,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $etablissements = [];
        // RG-19 : établissements actifs.
        foreach ($this->etablissements->trouverActifs() as $etablissement) {
            $etablissements[$etablissement->getLibelle()] = (string) $etablissement->getId();
        }

        $builder
            ->add('q', SearchType::class, [
                'property_path' => 'recherche',
                'label' => 'utilisateur.filtre.recherche',
                'required' => false,
                'attr' => ['placeholder' => 'utilisateur.filtre.recherche_exemple', 'maxlength' => 180],
            ])
            ->add('role', EnumType::class, [
                'class' => RoleUtilisateur::class,
                'label' => 'utilisateur.filtre.role',
                'required' => false,
                'placeholder' => 'utilisateur.filtre.tous_roles',
            ])
            ->add('etablissement', ChoiceType::class, [
                'label' => 'utilisateur.filtre.etablissement',
                'required' => false,
                'placeholder' => 'utilisateur.filtre.tous_etablissements',
                // Libellés d'établissements affichés tels quels (pas de traduction).
                'choices' => [$this->traducteur->trans('utilisateur.filtre.sans_etablissement') => FiltreUtilisateurs::SANS_ETABLISSEMENT, ...$etablissements],
                'choice_translation_domain' => false,
            ])
            ->add('statut', ChoiceType::class, [
                'label' => 'utilisateur.filtre.statut',
                'required' => false,
                'placeholder' => 'utilisateur.filtre.tous_statuts',
                'choices' => [
                    'utilisateur.filtre.actifs' => FiltreUtilisateurs::ACTIFS,
                    'utilisateur.filtre.desactives' => FiltreUtilisateurs::DESACTIVES,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FiltreUtilisateurs::class,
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
