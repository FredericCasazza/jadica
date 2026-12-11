<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Form\Donnees\FiltreProduction;
use App\Kernel;
use App\Repository\EtablissementRepository;
use App\Repository\PeriodeRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Filtres de la synthèse de production (F5.2), envoyés en GET sans préfixe : ?date=AAAA-MM-JJ&periode=…&etablissement=…
 * Périodes et établissements actifs seulement (RG-19). Une valeur inconnue ou une date invalide est ignorée (aujourd'hui,
 * toutes les périodes, tous les établissements), sans erreur affichée.
 *
 * @extends AbstractType<FiltreProduction>
 */
final class FiltreProductionType extends AbstractType
{
    public function __construct(
        private readonly PeriodeRepository $periodes,
        private readonly EtablissementRepository $etablissements,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<Periode> $periodes */
        $periodes = $this->periodes->requeteActives()->getQuery()->getResult();
        /** @var list<Etablissement> $etablissements */
        $etablissements = $this->etablissements->requeteActifs()->getQuery()->getResult();

        $builder
            ->add('date', DateType::class, [
                'label' => 'production.filtre.jour',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'model_timezone' => Kernel::FUSEAU,
                'view_timezone' => Kernel::FUSEAU,
            ])
            ->add('periode', ChoiceType::class, [
                'label' => 'production.filtre.periode',
                'required' => false,
                'placeholder' => 'production.filtre.toutes_periodes',
                'choices' => ListeDeChoix::de($periodes, static fn (Periode $p): string => $p->getLibelle(), static fn (Periode $p): string => (string) $p->getId()),
                'choice_translation_domain' => false,
            ])
            ->add('etablissement', ChoiceType::class, [
                'label' => 'production.filtre.etablissement',
                'required' => false,
                'placeholder' => 'production.filtre.tous_etablissements',
                'choices' => ListeDeChoix::de($etablissements, static fn (Etablissement $e): string => $e->getLibelle(), static fn (Etablissement $e): string => (string) $e->getId()),
                'choice_translation_domain' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FiltreProduction::class,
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
