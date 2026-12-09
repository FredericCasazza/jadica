<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Repository\EtablissementRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nouvelle demande client depuis « Mon compte » (F2.7), par exemple après un refus : l'établissement demandé.
 *
 * @extends AbstractType<array{etablissement: Etablissement|null}>
 */
final class NouvelleDemandeType extends AbstractType
{
    public const string ETABLISSEMENT = 'etablissement';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(self::ETABLISSEMENT, EntityType::class, [
            'class' => Etablissement::class,
            'label' => 'compte.demande.etablissement',
            'placeholder' => 'inscription.etablissement_choisir',
            'choice_label' => 'libelle',
            // RG-19 : seuls les établissements actifs sont proposés ; un autre identifiant envoyé est refusé.
            'query_builder' => static fn (EtablissementRepository $depot) => $depot->requeteActifs(),
            'invalid_message' => 'inscription.etablissement_invalide',
            'constraints' => [new Assert\NotNull(message: 'inscription.etablissement_obligatoire')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'nouvelle_demande']);
    }
}
