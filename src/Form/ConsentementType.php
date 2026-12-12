<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Case de consentement de l'inscription (F2.3) et de l'activation d'une invitation (F2.5), obligatoire. Son libellé
 * renvoie à la page « Données personnelles » (F6.3) : il contient un lien, d'où label_html (texte de traduction sûr,
 * seule l'adresse générée par le routeur y est insérée).
 *
 * @extends AbstractType<bool>
 */
final class ConsentementType extends AbstractType
{
    public function __construct(private readonly UrlGeneratorInterface $routeur)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'inscription.consentement',
            'label_html' => true,
            'label_translation_parameters' => ['%url%' => $this->routeur->generate('donnees_personnelles')],
            'constraints' => [new Assert\IsTrue(message: 'inscription.consentement_obligatoire')],
        ]);
    }

    public function getParent(): string
    {
        return CheckboxType::class;
    }
}
