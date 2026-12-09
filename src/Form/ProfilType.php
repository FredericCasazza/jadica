<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Allergene;
use App\Enum\Regime;
use App\Enum\TypeNotification;
use App\Form\Donnees\Profil;
use App\Repository\AllergeneRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Profil de « Mon compte » (F2.7) : identité, préférences alimentaires et, pour les chefs et les administrateurs, les
 * notifications reçues (option types_notification : types que le compte peut recevoir ; aucun = pas de champ).
 *
 * @extends AbstractType<Profil>
 */
final class ProfilType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, [
                'label' => 'compte.identite.prenom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'given-name', 'maxlength' => 60],
            ])
            ->add('nom', TextType::class, [
                'label' => 'compte.identite.nom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'family-name', 'maxlength' => 60],
            ])
            ->add('email', EmailType::class, [
                'label' => 'compte.identite.email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email', 'maxlength' => 180],
            ])
            ->add('motDePasseActuel', MotDePasseActuelType::class, [
                // Contraintes portées par Profil, seulement quand l'adresse change.
                'mapped' => true,
                'constraints' => [],
                'required' => false,
                'help' => 'compte.identite.mot_de_passe_actuel_aide',
            ])
            ->add('regime', EnumType::class, [
                'class' => Regime::class,
                'label' => 'compte.preferences.regime',
            ])
            ->add('allergenes', EntityType::class, [
                'class' => Allergene::class,
                'query_builder' => static fn (AllergeneRepository $depot) => $depot->requeteParLibelle(),
                'choice_label' => 'libelle',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'compte.preferences.allergies',
            ]);

        /** @var list<TypeNotification> $types */
        $types = $options['types_notification'];
        if ([] !== $types) {
            $builder->add('notifications', EnumType::class, [
                'class' => TypeNotification::class,
                'choices' => $types,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'compte.notifications.types',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Profil::class,
            'csrf_token_id' => 'profil',
            'types_notification' => [],
            // Le mot de passe actuel n'est demandé que si l'adresse e-mail change.
            'validation_groups' => static function (FormInterface $formulaire): array {
                $profil = $formulaire->getData();

                return $profil instanceof Profil && $profil->isEmailModifie()
                    ? ['Default', Profil::GROUPE_CHANGEMENT_EMAIL]
                    : ['Default'];
            },
        ]);
        $resolver->setAllowedTypes('types_notification', TypeNotification::class.'[]');
    }
}
