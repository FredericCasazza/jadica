<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\FormeAssiette;
use App\Service\SuggestionIllustration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Forme d'illustration proposée d'après l'intitulé d'un plat (demande du responsable du projet, revue de F3.5).
 */
final class SuggestionIllustrationTest extends TestCase
{
    /** @return iterable<string, array{string, FormeAssiette|null}> */
    public static function intitules(): iterable
    {
        // Exemples donnés par le responsable du projet.
        yield 'soupe' => ['Soupe à l\'oignon gratinée', FormeAssiette::Soupe];
        yield 'velouté' => ['Velouté de potiron', FormeAssiette::Soupe];
        yield 'potage' => ['Potage cultivateur', FormeAssiette::Soupe];
        yield 'carottes râpées' => ['Carottes râpées au citron', FormeAssiette::Rapee];
        yield 'céleri' => ['Céleri rémoulade', FormeAssiette::Rapee];
        yield 'volaille' => ['Volaille rôtie', FormeAssiette::Volaille];
        yield 'poulet' => ['Poulet basquaise', FormeAssiette::Volaille];
        yield 'dinde' => ['Escalope de dinde à la crème', FormeAssiette::Volaille];
        yield 'steak haché' => ['Steak haché charolais', FormeAssiette::Viande];
        yield 'bavette' => ['Bavette à l\'échalote', FormeAssiette::Viande];
        // Le mot-clé le plus tôt dans l'intitulé l'emporte ; à la même place, le plus long.
        yield 'premier mot-clé' => ['Steak haché, frites', FormeAssiette::Viande];
        yield 'salade de fruits plutôt que salade' => ['Salade de fruits frais', FormeAssiette::SaladeFruits];
        yield 'pâtes plutôt que pâté' => ['Pâtes carbonara', FormeAssiette::Pates];
        yield 'pâté' => ['Pâté de campagne', FormeAssiette::Terrine];
        yield 'charcuterie' => ['Assiette de charcuterie', FormeAssiette::Charcuterie];
        yield 'saucisson' => ['Saucisson sec et cornichons', FormeAssiette::Charcuterie];
        yield 'jambon cru plutôt que jambon' => ['Jambon cru de Bayonne', FormeAssiette::Charcuterie];
        yield 'crème brûlée plutôt que crème' => ['Crème brûlée', FormeAssiette::CremeBrulee];
        yield 'riz au lait plutôt que riz' => ['Riz au lait à la cannelle', FormeAssiette::Creme];
        yield 'pommes de terre plutôt que pomme' => ['Pommes de terre vapeur', FormeAssiette::LegumeRond];
        yield 'pommes sautées' => ['Pommes de terre sautées', FormeAssiette::Frites];
        yield 'rôti de dinde plutôt que rôti' => ['Rôti de dinde, jus corsé', FormeAssiette::Volaille];
        // Majuscules, accents, ligatures, pluriels en -x.
        yield 'majuscules et ligature' => ['ŒUFS MIMOSA', FormeAssiette::Oeuf];
        yield 'pluriel en -x' => ['Poireaux vinaigrette', FormeAssiette::Rapee];
        yield 'gâteau' => ['Gâteaux basques', FormeAssiette::Gateau];
        // Mot entier seulement : « bar » n'est pas reconnu dans « barbecue ».
        yield 'mot entier' => ['Sauce barbecue', null];
        yield 'inconnu' => ['Plat mystère', null];
        yield 'vide' => ['   ', null];
    }

    #[DataProvider('intitules')]
    public function testLaFormeEstProposeeDApresLIntitule(string $libelle, ?FormeAssiette $attendue): void
    {
        self::assertSame($attendue, new SuggestionIllustration()->proposer($libelle));
    }

    public function testChaqueFormeASesTroisCouleurs(): void
    {
        foreach (FormeAssiette::cases() as $forme) {
            self::assertCount(3, $forme->couleurs(), $forme->value);
            foreach ($forme->couleurs() as $couleur) {
                self::assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $couleur, $forme->value);
            }
        }
        self::assertSame('#8E2F23', FormeAssiette::Viande->couleurs()[0], 'Viande plutôt rouge.');
        self::assertSame('#EFE3C8', FormeAssiette::Volaille->couleurs()[0], 'Volaille plutôt blanc cassé.');
    }
}
