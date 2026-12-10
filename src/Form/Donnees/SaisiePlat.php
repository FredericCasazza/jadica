<?php

declare(strict_types=1);

namespace App\Form\Donnees;

use App\Entity\Allergene;
use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Service\PhotoPlat;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Fiche plat créée ou modifiée (F3.4, PlatType) ; le service GestionPlats l'applique une fois valide, pour qu'une
 * saisie refusée ne touche jamais le plat. Libellé unique dans sa catégorie : la base compare sans tenir compte des
 * majuscules ni des accents (classement utf8mb4_0900_ai_ci).
 */
#[UniqueEntity(fields: ['libelle', 'categorie'], message: 'plat.libelle_deja_utilise', entityClass: Plat::class, errorPath: 'libelle', identifierFieldNames: ['id'])]
final class SaisiePlat
{
    /** Photo envoyée : JPEG ou PNG, 2 Mo et 24 mégapixels au plus (elle est ensuite redimensionnée, PhotoPlat). */
    public const string TAILLE_PHOTO_MAXIMUM = '2M';

    /** Identifiant du plat modifié ; nul à la création. */
    public ?int $id = null;

    #[Assert\NotBlank(message: 'plat.libelle_obligatoire')]
    #[Assert\Length(max: 255)]
    public string $libelle = '';

    #[Assert\NotNull(message: 'plat.categorie_obligatoire')]
    public ?CategoriePlat $categorie = null;

    public ?string $description = null;

    /** @var list<Allergene> */
    public array $allergenes = [];

    /**
     * « Aucun allergène majeur » (décision de F3.4, maquette) : non enregistré, il oblige à déclarer les allergènes,
     * pour qu'un oubli ne passe pas pour un plat sans allergène.
     */
    public bool $aucunAllergene = false;

    /** @var list<LabelPlat> */
    public array $labels = [];

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(Plat::NUTRITION_MAXIMUM)]
    public ?int $calories = null;

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(Plat::NUTRITION_MAXIMUM)]
    public ?int $proteines = null;

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(Plat::NUTRITION_MAXIMUM)]
    public ?int $glucides = null;

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(Plat::NUTRITION_MAXIMUM)]
    public ?int $lipides = null;

    /** Grammes, deux décimales, en chaîne (colonne decimal). */
    #[Assert\Range(notInRangeMessage: 'plat.sel_hors_limites', min: 0, max: Plat::SEL_MAXIMUM)]
    public ?string $sel = null;

    /** Forme de l'illustration ; null = assiette neutre par défaut. */
    public ?FormeAssiette $forme = null;

    /** Couleurs de l'illustration (principale, secondaire, accent) ; celles par défaut ne sont pas enregistrées. */
    #[Assert\NotBlank]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    public string $couleurPrincipale = Plat::COULEURS_PAR_DEFAUT[0];

    #[Assert\NotBlank]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    public string $couleurSecondaire = Plat::COULEURS_PAR_DEFAUT[1];

    #[Assert\NotBlank]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    public string $couleurAccent = Plat::COULEURS_PAR_DEFAUT[2];

    #[Assert\Image(
        maxSize: self::TAILLE_PHOTO_MAXIMUM,
        mimeTypes: ['image/jpeg', 'image/png'],
        maxPixels: PhotoPlat::PIXELS_MAXIMUM,
        maxSizeMessage: 'plat.photo_trop_lourde',
        mimeTypesMessage: 'plat.photo_format',
        maxPixelsMessage: 'plat.photo_trop_grande',
    )]
    public ?UploadedFile $photo = null;

    /** Retirer la photo actuelle (l'illustration générée la remplace). */
    public bool $retirerPhoto = false;

    public static function depuis(Plat $plat): self
    {
        $saisie = new self();
        $saisie->id = $plat->getId();
        $saisie->libelle = $plat->getLibelle();
        $saisie->categorie = $plat->getCategorie();
        $saisie->description = $plat->getDescription();
        $saisie->allergenes = array_values($plat->getAllergenes()->toArray());
        $saisie->aucunAllergene = $plat->getAllergenes()->isEmpty();
        $saisie->labels = $plat->getLabels();
        $saisie->calories = $plat->getCalories();
        $saisie->proteines = $plat->getProteines();
        $saisie->glucides = $plat->getGlucides();
        $saisie->lipides = $plat->getLipides();
        $saisie->sel = $plat->getSel();
        $saisie->forme = $plat->getForme();
        [$saisie->couleurPrincipale, $saisie->couleurSecondaire, $saisie->couleurAccent] = $plat->getCouleursIllustration();

        return $saisie;
    }

    /**
     * Couleurs à enregistrer, en majuscules ; null si ce sont celles par défaut.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    public function getCouleurs(): ?array
    {
        $couleurs = [strtoupper($this->couleurPrincipale), strtoupper($this->couleurSecondaire), strtoupper($this->couleurAccent)];

        return Plat::COULEURS_PAR_DEFAUT === $couleurs ? null : $couleurs;
    }

    /** Les allergènes sont déclarés : au moins un coché, ou « Aucun allergène majeur », mais pas les deux. */
    #[Assert\Callback]
    public function verifierAllergenes(ExecutionContextInterface $contexte): void
    {
        if ([] === $this->allergenes && !$this->aucunAllergene) {
            $contexte->buildViolation('plat.allergenes_a_declarer')->atPath('aucunAllergene')->addViolation();
        }
        if ([] !== $this->allergenes && $this->aucunAllergene) {
            $contexte->buildViolation('plat.allergenes_contradictoires')->atPath('aucunAllergene')->addViolation();
        }
    }
}
