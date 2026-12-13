<?php

declare(strict_types=1);

namespace App\Twig\Composants;

use App\Enum\FormeAssiette;
use App\Service\Illustration\GenerateurAssiette;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Assiette illustrée d'un plat, en SVG :
 * <twig:Assiette forme="soupe" :couleurs="['#E58B3A', '#F7E3C6', '#6F8A3C']" libelle="Velouté de potimarron" />.
 *
 * Sans forme (null ou ""), c'est l'assiette neutre. La graine (par défaut le libellé) fixe le dessin : un même plat
 * est toujours dessiné de la même façon.
 */
#[AsTwigComponent('Assiette')]
final class Assiette
{
    /** null : assiette neutre. */
    public ?FormeAssiette $forme = null;

    /** @var array{0: string, 1: string, 2: string} */
    public array $couleurs;

    public string $libelle;

    public ?string $graine = null;

    public function __construct(private readonly GenerateurAssiette $generateur)
    {
    }

    /**
     * @param list<string> $couleurs
     */
    public function mount(FormeAssiette|string|null $forme, array $couleurs): void
    {
        $this->forme = match (true) {
            null === $forme, '' === $forme => null,
            $forme instanceof FormeAssiette => $forme,
            default => FormeAssiette::from($forme),
        };

        if (3 !== \count($couleurs)) {
            throw new \InvalidArgumentException('Une assiette se dessine avec trois couleurs : principale, secondaire, accent.');
        }
        $this->couleurs = [$couleurs[0], $couleurs[1], $couleurs[2]];
    }

    public function getSvg(): string
    {
        return $this->generateur->dessiner($this->forme, $this->couleurs, $this->graine ?? $this->libelle, $this->libelle);
    }
}
