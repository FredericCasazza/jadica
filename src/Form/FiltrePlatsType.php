<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\LabelPlat;
use App\Form\Donnees\FiltrePlats;
use App\Repository\AllergeneRepository;
use App\Repository\CategoriePlatRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Filtres de la liste des fiches plats (F3.4), envoyés en GET sans préfixe : ?q=…&categorie=…&label=…&allergene=…
 * Le statut est choisi par des liens (Tous, Actifs, Inactifs) ; une valeur inconnue est ignorée, sans erreur affichée.
 *
 * @extends AbstractType<FiltrePlats>
 */
final class FiltrePlatsType extends AbstractType
{
    public function __construct(
        private readonly CategoriePlatRepository $categories,
        private readonly AllergeneRepository $allergenes,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Toutes les catégories, désactivées comprises et signalées : consultation, pas choix (RG-19 ne s'y applique pas).
        $categories = [];
        foreach ($this->categories->trouverToutes() as $categorie) {
            $libelle = $categorie->isActif()
                ? $categorie->getLibelle()
                : $this->traducteur->trans('plat.categorie_desactivee', ['%libelle%' => $categorie->getLibelle()]);
            $categories[$libelle] = (string) $categorie->getId();
        }

        $allergenes = [];
        foreach ($this->allergenes->requeteParLibelle()->getQuery()->getResult() as $allergene) {
            $allergenes[$allergene->getLibelle()] = (string) $allergene->getId();
        }

        $builder
            ->add('q', SearchType::class, [
                'property_path' => 'recherche',
                'label' => 'plat.filtre.recherche',
                'required' => false,
                'attr' => ['placeholder' => 'plat.filtre.recherche_exemple', 'maxlength' => 255],
            ])
            ->add('categorie', ChoiceType::class, [
                'label' => 'plat.filtre.categorie',
                'required' => false,
                'placeholder' => 'plat.filtre.toutes_categories',
                'choices' => $categories,
                'choice_translation_domain' => false,
            ])
            ->add('label', EnumType::class, [
                'class' => LabelPlat::class,
                'label' => 'plat.filtre.label',
                'required' => false,
                'placeholder' => 'plat.filtre.tous_labels',
            ])
            ->add('allergene', ChoiceType::class, [
                'label' => 'plat.filtre.allergene',
                'required' => false,
                'placeholder' => 'plat.filtre.tous_allergenes',
                'choices' => $allergenes,
                'choice_label' => fn (string $valeur, string $libelle): string => $this->traducteur->trans('plat.filtre.contient', ['%allergene%' => $libelle]),
                'choice_translation_domain' => false,
            ])
            ->add('statut', ChoiceType::class, [
                'required' => false,
                'choices' => [
                    'plat.filtre.actifs' => FiltrePlats::ACTIFS,
                    'plat.filtre.inactifs' => FiltrePlats::INACTIFS,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FiltrePlats::class,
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
