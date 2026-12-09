<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Enum\RoleUtilisateur;
use App\Form\Donnees\FicheUtilisateur;
use App\Repository\EtablissementRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Fiche d'un utilisateur dans la gestion (F2.8) : identité, rôle, établissement, actif.
 *
 * Options : soi_meme (l'administrateur regarde sa propre fiche : rôle et activation sont figés, critère de F2.8) ;
 * etablissement_actuel (proposé même s'il est désactivé, pour ne pas être perdu à l'enregistrement).
 *
 * @extends AbstractType<FicheUtilisateur>
 */
final class UtilisateurType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $traducteur)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Etablissement|null $actuel */
        $actuel = $options['etablissement_actuel'];

        $builder
            ->add('prenom', TextType::class, [
                'label' => 'utilisateur.fiche.prenom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 60],
            ])
            ->add('nom', TextType::class, [
                'label' => 'utilisateur.fiche.nom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 60],
            ])
            ->add('email', EmailType::class, [
                'label' => 'utilisateur.fiche.email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'maxlength' => 180],
            ])
            ->add('role', EnumType::class, [
                'class' => RoleUtilisateur::class,
                'label' => 'utilisateur.fiche.role',
                'disabled' => $options['soi_meme'],
                'help' => $options['soi_meme'] ? 'utilisateur.fiche.soi_meme' : null,
                'invalid_message' => 'utilisateur.role_invalide',
            ])
            ->add('etablissement', EntityType::class, [
                'class' => Etablissement::class,
                'required' => false,
                'label' => 'utilisateur.fiche.etablissement',
                'help' => 'utilisateur.fiche.etablissement_aide',
                'placeholder' => 'utilisateur.fiche.etablissement_aucun',
                // L'établissement actuel du compte, s'il est désactivé, est signalé comme tel.
                'choice_label' => fn (Etablissement $etablissement): string => $etablissement->isActif()
                    ? $etablissement->getLibelle()
                    : $this->traducteur->trans('utilisateur.fiche.etablissement_desactive', ['%libelle%' => $etablissement->getLibelle()]),
                // RG-19 : établissements actifs, plus l'établissement actuel du compte ; un autre identifiant est refusé.
                'query_builder' => static fn (EtablissementRepository $depot) => $depot->requeteActifsEt($actuel),
                'invalid_message' => 'utilisateur.etablissement_invalide',
            ])
            ->add('actif', CheckboxType::class, [
                'label' => 'utilisateur.fiche.actif',
                'required' => false,
                'disabled' => $options['soi_meme'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FicheUtilisateur::class,
            'csrf_token_id' => 'fiche_utilisateur',
            'soi_meme' => false,
            'etablissement_actuel' => null,
        ]);
        $resolver->setAllowedTypes('soi_meme', 'bool');
        $resolver->setAllowedTypes('etablissement_actuel', [Etablissement::class, 'null']);
    }
}
