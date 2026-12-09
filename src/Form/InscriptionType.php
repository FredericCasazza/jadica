<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Repository\EtablissementRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Inscription (F2.3). Prénom, nom et e-mail vont dans le compte (contraintes de Utilisateur, dont l'unicité de
 * l'e-mail) ; le mot de passe, l'établissement demandé et le consentement sont lus par le contrôleur.
 *
 * @extends AbstractType<Utilisateur>
 */
final class InscriptionType extends AbstractType
{
    public const string MOT_DE_PASSE = 'motDePasse';
    public const string ETABLISSEMENT = 'etablissement';
    /** Pot de miel : champ invisible qu'un humain laisse vide. */
    public const string POT_DE_MIEL = 'siteWeb';
    public const int LONGUEUR_MIN_MOT_DE_PASSE = 8;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, [
                'label' => 'inscription.prenom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'given-name', 'maxlength' => 60],
            ])
            ->add('nom', TextType::class, [
                'label' => 'inscription.nom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'family-name', 'maxlength' => 60],
            ])
            ->add('email', EmailType::class, [
                'label' => 'inscription.email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email', 'maxlength' => 180, 'placeholder' => 'connexion.email_exemple'],
            ])
            ->add(self::MOT_DE_PASSE, RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'inscription.mots_de_passe_differents',
                'first_options' => [
                    'label' => 'inscription.mot_de_passe',
                    'help' => 'inscription.mot_de_passe_aide',
                    'help_translation_parameters' => ['%min%' => self::LONGUEUR_MIN_MOT_DE_PASSE],
                    'attr' => ['autocomplete' => 'new-password', 'minlength' => self::LONGUEUR_MIN_MOT_DE_PASSE],
                ],
                'second_options' => [
                    'label' => 'inscription.mot_de_passe_confirmation',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'inscription.mot_de_passe_obligatoire'),
                    // 4096 : longueur maximale acceptée par le hacheur de mots de passe de Symfony.
                    new Assert\Length(min: self::LONGUEUR_MIN_MOT_DE_PASSE, max: 4096, minMessage: 'inscription.mot_de_passe_trop_court'),
                ],
            ])
            ->add(self::ETABLISSEMENT, EntityType::class, [
                'class' => Etablissement::class,
                'mapped' => false,
                'label' => 'inscription.etablissement',
                'help' => 'inscription.etablissement_aide',
                'placeholder' => 'inscription.etablissement_choisir',
                'choice_label' => 'libelle',
                // RG-19 : seuls les établissements actifs sont proposés ; un autre identifiant envoyé est refusé.
                'query_builder' => static fn (EtablissementRepository $depot) => $depot->requeteActifs(),
                'invalid_message' => 'inscription.etablissement_invalide',
                'constraints' => [new Assert\NotNull(message: 'inscription.etablissement_obligatoire')],
            ])
            ->add('consentement', CheckboxType::class, [
                'mapped' => false,
                'label' => 'inscription.consentement',
                'constraints' => [new Assert\IsTrue(message: 'inscription.consentement_obligatoire')],
            ])
            ->add(self::POT_DE_MIEL, TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'inscription.pot_de_miel',
                'row_attr' => ['class' => 'pot-de-miel', 'aria-hidden' => 'true'],
                'attr' => ['tabindex' => '-1', 'autocomplete' => 'off'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Utilisateur::class,
            // Jeton lié à la session (comme celui des notifications), pas le jeton sans état « submit ».
            'csrf_token_id' => 'inscription',
        ]);
    }
}
