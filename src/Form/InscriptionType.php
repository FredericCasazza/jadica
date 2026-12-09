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
            ->add(self::MOT_DE_PASSE, NouveauMotDePasseType::class)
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
            ->add(PotDeMielType::NOM, PotDeMielType::class);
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
