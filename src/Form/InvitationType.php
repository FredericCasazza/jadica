<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Form\Donnees\NouvelleInvitation;
use App\Repository\EtablissementRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Invitation d'une personne par un administrateur (F2.5) : prénom, nom, e-mail, rôle et établissement (obligatoire
 * pour un client).
 *
 * @extends AbstractType<NouvelleInvitation>
 */
final class InvitationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, [
                'label' => 'invitation.prenom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 60],
            ])
            ->add('nom', TextType::class, [
                'label' => 'invitation.nom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 60],
            ])
            ->add('email', EmailType::class, [
                'label' => 'invitation.email',
                'help' => 'invitation.email_aide',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 180],
            ])
            ->add('role', ChoiceType::class, [
                'label' => 'invitation.role',
                'choices' => [
                    'role.client' => Utilisateur::ROLE_CLIENT,
                    'role.chef' => Utilisateur::ROLE_CHEF,
                    'role.admin' => Utilisateur::ROLE_ADMIN,
                ],
                'invalid_message' => 'invitation.role_invalide',
            ])
            ->add('etablissement', EntityType::class, [
                'class' => Etablissement::class,
                'required' => false,
                'label' => 'invitation.etablissement',
                'help' => 'invitation.etablissement_aide',
                'placeholder' => 'invitation.etablissement_aucun',
                'choice_label' => 'libelle',
                // RG-19 : seuls les établissements actifs sont proposés ; un autre identifiant envoyé est refusé.
                'query_builder' => static fn (EtablissementRepository $depot) => $depot->requeteActifs(),
                'invalid_message' => 'invitation.etablissement_invalide',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => NouvelleInvitation::class,
            'csrf_token_id' => 'invitation',
        ]);
    }
}
