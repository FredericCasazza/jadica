<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FormeAssiette;
use App\Enum\LabelPlat;
use App\Repository\PlatRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fiche plat du référentiel, réutilisable d'un repas à l'autre.
 * Libellé unique dans sa catégorie, sans tenir compte des majuscules ni des accents (décision de F3.4, classement
 * utf8mb4_0900_ai_ci ; même règle que le dédoublonnage de l'import, F6.4).
 */
#[ORM\Entity(repositoryClass: PlatRepository::class)]
#[ORM\Table(name: 'plat')]
#[ORM\UniqueConstraint(name: 'plat_libelle_categorie', columns: ['libelle', 'categorie_id'])]
#[UniqueEntity(fields: ['libelle', 'categorie'], message: 'plat.libelle_deja_utilise', errorPath: 'libelle')]
class Plat
{
    /**
     * Énergie, protéines, glucides, lipides : plus grand entier de la colonne (INT MySQL), au-delà duquel
     * l'enregistrement échoue. Limite technique, sans règle métier.
     */
    public const int NUTRITION_MAXIMUM = 2_147_483_647;

    /** Sel : plus grande valeur de la colonne decimal(4,2). */
    public const string SEL_MAXIMUM = '99.99';

    /** Illustration dessinée quand aucune forme ni couleur n'est choisie : une assiette neutre, la même pour tous. */
    public const FormeAssiette FORME_PAR_DEFAUT = FormeAssiette::LegumeMix;

    /** @var array{0: string, 1: string, 2: string} principale, secondaire, accent */
    public const array COULEURS_PAR_DEFAUT = ['#C9B79C', '#E8DCC8', '#7C9A4E'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $libelle = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?CategoriePlat $categorie = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /** @var Collection<int, Allergene> */
    #[ORM\ManyToMany(targetEntity: Allergene::class)]
    #[ORM\JoinTable(name: 'plat_allergene')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $allergenes;

    /** @var list<string> valeurs de LabelPlat */
    #[ORM\Column(type: Types::JSON)]
    private array $labels = [];

    /** Valeurs nutritionnelles par portion : énergie en kcal, nutriments en grammes. */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::NUTRITION_MAXIMUM)]
    private ?int $calories = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::NUTRITION_MAXIMUM)]
    private ?int $proteines = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::NUTRITION_MAXIMUM)]
    private ?int $glucides = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::NUTRITION_MAXIMUM)]
    private ?int $lipides = null;

    /** Grammes, deux décimales (decimal : chaîne en PHP, pour ne pas perdre de précision). */
    #[ORM\Column(type: Types::DECIMAL, precision: 4, scale: 2, nullable: true)]
    #[Assert\Type('numeric')]
    #[Assert\Range(min: 0, max: 99.99)]
    private ?string $sel = null;

    /** Nom du fichier de la photo, dans le dossier des photos de plats (PhotoPlat) ; null = illustration générée. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $photo = null;

    #[ORM\Column(length: 20, nullable: true, enumType: FormeAssiette::class)]
    private ?FormeAssiette $forme = null;

    /** @var array{0: string, 1: string, 2: string}|null principale, secondaire, accent (#RRGGBB) */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Assert\Count(exactly: 3)]
    #[Assert\All([new Assert\Regex('/^#[0-9A-Fa-f]{6}$/')])]
    private ?array $couleurs = null;

    /** Un plat inactif n'est plus proposable dans un nouveau repas. */
    #[ORM\Column]
    private bool $actif = true;

    public function __construct()
    {
        $this->allergenes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = trim($libelle);

        return $this;
    }

    public function getCategorie(): ?CategoriePlat
    {
        return $this->categorie;
    }

    public function setCategorie(CategoriePlat $categorie): static
    {
        $this->categorie = $categorie;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $description = null === $description ? null : trim($description);
        $this->description = '' === $description ? null : $description;

        return $this;
    }

    /** @return Collection<int, Allergene> */
    public function getAllergenes(): Collection
    {
        return $this->allergenes;
    }

    /** @param iterable<Allergene> $allergenes */
    public function setAllergenes(iterable $allergenes): static
    {
        $this->allergenes->clear();
        foreach ($allergenes as $allergene) {
            $this->ajouterAllergene($allergene);
        }

        return $this;
    }

    public function ajouterAllergene(Allergene $allergene): static
    {
        if (!$this->allergenes->contains($allergene)) {
            $this->allergenes->add($allergene);
        }

        return $this;
    }

    /** @return list<LabelPlat> */
    public function getLabels(): array
    {
        return array_map(LabelPlat::from(...), $this->labels);
    }

    /** @param iterable<LabelPlat> $labels */
    public function setLabels(iterable $labels): static
    {
        $valeurs = [];
        foreach ($labels as $label) {
            $valeurs[] = $label->value;
        }
        $this->labels = array_values(array_unique($valeurs));

        return $this;
    }

    public function hasLabel(LabelPlat $label): bool
    {
        return \in_array($label->value, $this->labels, true);
    }

    public function getCalories(): ?int
    {
        return $this->calories;
    }

    public function setCalories(?int $calories): static
    {
        $this->calories = $calories;

        return $this;
    }

    public function getProteines(): ?int
    {
        return $this->proteines;
    }

    public function setProteines(?int $proteines): static
    {
        $this->proteines = $proteines;

        return $this;
    }

    public function getGlucides(): ?int
    {
        return $this->glucides;
    }

    public function setGlucides(?int $glucides): static
    {
        $this->glucides = $glucides;

        return $this;
    }

    public function getLipides(): ?int
    {
        return $this->lipides;
    }

    public function setLipides(?int $lipides): static
    {
        $this->lipides = $lipides;

        return $this;
    }

    public function getSel(): ?string
    {
        return $this->sel;
    }

    public function setSel(?string $sel): static
    {
        $this->sel = $sel;

        return $this;
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    /** Forme choisie dans la fiche plat ; null = illustration par défaut. */
    public function getForme(): ?FormeAssiette
    {
        return $this->forme;
    }

    public function setForme(?FormeAssiette $forme): static
    {
        $this->forme = $forme;

        return $this;
    }

    /** @return array{0: string, 1: string, 2: string}|null couleurs choisies ; null = illustration par défaut */
    public function getCouleurs(): ?array
    {
        return $this->couleurs;
    }

    /** @param array{0: string, 1: string, 2: string}|null $couleurs */
    public function setCouleurs(?array $couleurs): static
    {
        $this->couleurs = $couleurs;

        return $this;
    }

    /** Forme à dessiner (composant Assiette). */
    public function getFormeIllustration(): FormeAssiette
    {
        return $this->forme ?? self::FORME_PAR_DEFAUT;
    }

    /** @return array{0: string, 1: string, 2: string} couleurs à dessiner (composant Assiette) */
    public function getCouleursIllustration(): array
    {
        return $this->couleurs ?? self::COULEURS_PAR_DEFAUT;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }
}
