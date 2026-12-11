<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Entity\Periode;
use App\Enum\StatutCommande;
use App\Form\Donnees\FiltreCommandes;
use App\Repository\EtablissementRepository;
use App\Repository\PeriodeRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Filtres de la liste des commandes de la gestion (F5.1), envoyés en GET sans préfixe :
 * ?q=…&periode=…&etablissement=…&statut=… Périodes et établissements actifs seulement (RG-19, décision de F5.1). Une
 * valeur inconnue est ignorée (le champ reste vide), sans erreur affichée. Le statut est choisi par les onglets : le
 * gabarit le renvoie en champ caché.
 *
 * @extends AbstractType<FiltreCommandes>
 */
final class FiltreCommandesType extends AbstractType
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
            ->add('q', SearchType::class, [
                'property_path' => 'recherche',
                'label' => 'commande_gestion.filtre.recherche',
                'required' => false,
                'attr' => ['placeholder' => 'commande_gestion.filtre.recherche_exemple', 'maxlength' => 180],
            ])
            ->add('periode', ChoiceType::class, [
                'label' => 'commande_gestion.filtre.periode',
                'required' => false,
                'placeholder' => 'commande_gestion.filtre.toutes_periodes',
                'choices' => self::choix($periodes, static fn (Periode $p): string => (string) $p->getLibelle(), static fn (Periode $p): string => (string) $p->getId()),
                'choice_translation_domain' => false,
            ])
            ->add('etablissement', ChoiceType::class, [
                'label' => 'commande_gestion.filtre.etablissement',
                'required' => false,
                'placeholder' => 'commande_gestion.filtre.tous_etablissements',
                'choices' => self::choix($etablissements, static fn (Etablissement $e): string => (string) $e->getLibelle(), static fn (Etablissement $e): string => (string) $e->getId()),
                'choice_translation_domain' => false,
            ])
            ->add('statut', EnumType::class, [
                'class' => StatutCommande::class,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FiltreCommandes::class,
            'method' => 'GET',
            'csrf_protection' => false,
            'allow_extra_fields' => true,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }

    /**
     * @template T of object
     *
     * @param list<T>             $objets
     * @param callable(T): string $libelle
     * @param callable(T): string $valeur
     *
     * @return array<string, string>
     */
    private static function choix(array $objets, callable $libelle, callable $valeur): array
    {
        $choix = [];
        foreach ($objets as $objet) {
            $choix[$libelle($objet)] = $valeur($objet);
        }

        return $choix;
    }
}
