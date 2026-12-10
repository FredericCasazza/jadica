<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Allergene;
use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Form\Donnees\SaisiePlat;
use App\Repository\AllergeneRepository;
use App\Repository\CategoriePlatRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Fiche plat, à la création comme à la modification (F3.4) : libellé, catégorie, description, allergènes, labels,
 * valeurs nutritionnelles, illustration (forme et couleurs), photo.
 *
 * @extends AbstractType<SaisiePlat>
 */
final class PlatType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var SaisiePlat|null $saisie */
        $saisie = $builder->getData();
        // RG-19 : catégories actives, plus celle, désactivée, du plat modifié.
        $categorieActuelle = $saisie?->categorie;

        $builder
            ->add('libelle', TextType::class, [
                'label' => 'plat.fiche.libelle',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 255, 'placeholder' => 'plat.fiche.libelle_exemple'],
            ])
            ->add('categorie', EntityType::class, [
                'class' => CategoriePlat::class,
                'query_builder' => static fn (CategoriePlatRepository $depot) => $depot->requeteActivesEt($categorieActuelle),
                'choice_label' => 'libelle',
                'choice_translation_domain' => false,
                'placeholder' => 'plat.fiche.categorie_choisir',
                'label' => 'plat.fiche.categorie',
                'invalid_message' => 'plat.categorie_obligatoire',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'plat.fiche.description',
                'help' => 'plat.fiche.description_aide',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('allergenes', EntityType::class, [
                'class' => Allergene::class,
                'query_builder' => static fn (AllergeneRepository $depot) => $depot->requeteParLibelle(),
                'choice_label' => 'libelle',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'plat.fiche.allergenes',
            ])
            ->add('aucunAllergene', CheckboxType::class, [
                'label' => 'plat.fiche.aucun_allergene',
                'required' => false,
            ])
            ->add('labels', EnumType::class, [
                'class' => LabelPlat::class,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'plat.fiche.labels',
            ])
            ->add('calories', IntegerType::class, $this->nutrition('plat.fiche.calories'))
            ->add('proteines', IntegerType::class, $this->nutrition('plat.fiche.proteines'))
            ->add('glucides', IntegerType::class, $this->nutrition('plat.fiche.glucides'))
            ->add('lipides', IntegerType::class, $this->nutrition('plat.fiche.lipides'))
            ->add('sel', NumberType::class, [
                'label' => 'plat.fiche.sel',
                'required' => false,
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'invalid_message' => 'plat.nombre_invalide',
                'attr' => ['min' => 0, 'max' => Plat::SEL_MAXIMUM, 'step' => '0.01'],
            ])
            ->add('forme', EnumType::class, [
                'class' => FormeAssiette::class,
                'required' => false,
                'label' => 'plat.fiche.forme',
                'placeholder' => 'plat.fiche.forme_defaut',
                'choice_label' => static fn (FormeAssiette $forme): string => 'forme_assiette.'.$forme->value,
            ])
            // Couleur absente de l'envoi : celle par défaut (empty_data), jamais une valeur nulle.
            ->add('couleurPrincipale', ColorType::class, ['label' => 'plat.fiche.couleur_principale', 'empty_data' => Plat::COULEURS_PAR_DEFAUT[0]])
            ->add('couleurSecondaire', ColorType::class, ['label' => 'plat.fiche.couleur_secondaire', 'empty_data' => Plat::COULEURS_PAR_DEFAUT[1]])
            ->add('couleurAccent', ColorType::class, ['label' => 'plat.fiche.couleur_accent', 'empty_data' => Plat::COULEURS_PAR_DEFAUT[2]])
            ->add('photo', FileType::class, [
                'label' => 'plat.fiche.photo',
                'help' => 'plat.fiche.photo_aide',
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png'],
            ])
            ->add('retirerPhoto', CheckboxType::class, [
                'label' => 'plat.fiche.retirer_photo',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisiePlat::class,
            'csrf_token_id' => 'plat',
        ]);
    }

    /** @return array<string, mixed> */
    private function nutrition(string $libelle): array
    {
        return [
            'label' => $libelle,
            'required' => false,
            'invalid_message' => 'plat.nombre_invalide',
            'attr' => ['min' => 0, 'inputmode' => 'numeric'],
        ];
    }
}
