<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\FormeAssiette;

use function Symfony\Component\String\u;

/**
 * Forme d'illustration proposée d'après l'intitulé d'un plat (demande du responsable du projet, revue de F3.5) :
 * « Velouté de potiron » → soupe, « Carottes râpées » → crudité râpée, « Poulet basquaise » → volaille…
 *
 * L'intitulé est comparé sans majuscules ni accents, mot à mot (singulier ou pluriel en -s / -x). Le mot-clé trouvé le
 * plus tôt dans l'intitulé l'emporte (« Steak haché, frites » → viande) ; à la même place, le plus long
 * (« Salade de fruits » → salade de fruits plutôt que salade ; « Pâtes » → pâtes plutôt que pâté).
 */
final class SuggestionIllustration
{
    /**
     * Mots-clés par forme, en minuscules, sans accents, au singulier.
     *
     * @var array<string, list<string>>
     */
    private const array MOTS_CLES = [
        'soupe' => ['soupe', 'veloute', 'potage', 'bouillon', 'consomme', 'minestrone', 'gaspacho', 'gazpacho', 'bisque', 'garbure', 'chorba', 'creme de legume', 'creme de potiron', 'creme de lentille'],
        'creme' => ['creme', 'mousse', 'flan', 'riz au lait', 'semoule au lait', 'ile flottante', 'panna cotta', 'entremet', 'liegeois', 'creme dessert', 'creme anglaise'],
        'creme_brulee' => ['creme brulee', 'creme catalane', 'creme caramel', 'creme renversee'],
        'pot' => ['yaourt', 'yogourt', 'fromage blanc', 'petit suisse', 'faisselle', 'skyr', 'compote'],
        'mijote' => ['mijote', 'bourguignon', 'boeuf bourguignon', 'blanquette', 'daube', 'ragout', 'navarin', 'chili', 'curry', 'tajine', 'pot au feu', 'saute', 'carbonnade', 'goulash', 'potee', 'cassoulet', 'choucroute', 'osso bucco', 'civet', 'fricassee', 'colombo', 'estouffade', 'bobun'],
        'rapee' => ['rape', 'rapee', 'carotte rapee', 'chou rape', 'remoulade', 'celeri', 'coleslaw', 'betterave', 'poireau vinaigrette', 'chou rouge', 'chou blanc'],
        'salade' => ['salade', 'mesclun', 'laitue', 'roquette', 'crudite', 'piemontaise', 'cesar', 'mache'],
        'graine' => ['riz', 'semoule', 'quinoa', 'boulgour', 'ble', 'couscous', 'taboule', 'lentille', 'pois chiche', 'risotto', 'paella', 'epeautre', 'flageolet', 'haricot blanc', 'haricot rouge'],
        'puree' => ['puree', 'ecrase', 'ecrasee', 'mousseline', 'aligot', 'stoemp'],
        'pates' => ['pates', 'spaghetti', 'tagliatelle', 'penne', 'macaroni', 'coquillette', 'fusilli', 'farfalle', 'linguine', 'ravioli', 'tortellini', 'gnocchi', 'nouille', 'torsade'],
        'frites' => ['frite', 'potatoes', 'pomme sautee', 'pomme de terre sautee', 'pomme rissolee', 'pomme noisette', 'pomme dauphine', 'chips', 'rosti'],
        'legume_long' => ['haricot vert', 'asperge', 'poireau', 'salsifis', 'endive', 'courgette', 'batonnet'],
        'legume_rond' => ['petit pois', 'pois', 'carotte', 'tomate', 'brocoli', 'chou fleur', 'chou de bruxelles', 'champignon', 'radis', 'navet', 'pomme de terre', 'pomme vapeur'],
        'legume_mix' => ['legume', 'ratatouille', 'poelee', 'jardiniere', 'macedoine', 'wok', 'tian', 'piperade', 'primeur'],
        'poisson' => ['poisson', 'cabillaud', 'colin', 'merlu', 'saumon', 'thon', 'lieu', 'sole', 'truite', 'dorade', 'daurade', 'bar', 'maquereau', 'sardine', 'merlan', 'hoki', 'limande', 'brandade', 'crevette', 'moule', 'calamar', 'fruit de mer', 'pave de saumon', 'filet de poisson', 'poisson pane', 'acras'],
        'viande' => ['viande', 'steak', 'boeuf', 'bavette', 'entrecote', 'roti', 'porc', 'veau', 'agneau', 'gigot', 'cote', 'cotelette', 'escalope', 'saucisse', 'jambon', 'filet mignon', 'hache', 'burger', 'hamburger', 'merguez', 'chipolata', 'rumsteck', 'onglet', 'tournedos', 'paleron', 'joue', 'echine', 'kebab', 'lapin', 'grillade'],
        'volaille' => ['volaille', 'poulet', 'dinde', 'canard', 'pintade', 'coq', 'chapon', 'cuisse', 'aiguillette', 'nugget', 'cordon bleu', 'blanc de poulet', 'escalope de dinde', 'escalope de poulet', 'escalope de volaille', 'roti de dinde', 'caille'],
        'boulettes' => ['boulette', 'kefta', 'falafel', 'polpette', 'croquette', 'quenelle'],
        'gratin' => ['gratin', 'lasagne', 'parmentier', 'hachis', 'moussaka', 'tartiflette', 'cannelloni', 'croziflette', 'endive au jambon'],
        'tarte' => ['tarte', 'tartelette', 'clafoutis', 'crumble', 'chausson', 'tarte tatin', 'galette des rois', 'flan patissier'],
        'tarte_salee' => ['quiche', 'tarte salee', 'tourte', 'pizza', 'feuillete', 'friand', 'pissaladiere', 'flamiche', 'tarte flambee'],
        'gateau' => ['gateau', 'cake', 'brownie', 'moelleux', 'fondant', 'cookie', 'muffin', 'quatre quart', 'financier', 'madeleine', 'eclair', 'profiterole', 'chou a la creme', 'tiramisu', 'cheesecake', 'crepe', 'gaufre', 'beignet', 'buche', 'fraisier', 'savarin', 'baba', 'brioche', 'cannele'],
        'fromage' => ['fromage', 'comte', 'emmental', 'cantal', 'tomme', 'gouda', 'edam', 'mimolette', 'roquefort', 'bleu', 'morbier', 'beaufort', 'fourme', 'abondance', 'raclette'],
        'fromage_rond' => ['camembert', 'brie', 'coulommiers', 'chevre', 'crottin', 'saint marcellin', 'reblochon', 'saint nectaire', 'mozzarella', 'burrata', 'munster'],
        'fruit_agrume' => ['agrume', 'orange', 'clementine', 'mandarine', 'pamplemousse', 'citron', 'kiwi'],
        'fruit_pomme' => ['pomme', 'fruit', 'fruit de saison', 'peche', 'nectarine', 'abricot', 'prune', 'banane'],
        'fruit_poire' => ['poire'],
        'salade_fruits' => ['salade de fruit', 'macedoine de fruit', 'fruit frais', 'fruit rouge', 'ananas', 'fraise', 'melon', 'pasteque', 'raisin'],
        'oeuf' => ['oeuf', 'oeuf mimosa', 'oeuf dur', 'oeuf mayonnaise', 'oeuf cocotte', 'oeuf poche'],
        'omelette' => ['omelette', 'frittata', 'tortilla', 'oeuf brouille'],
        'terrine' => ['terrine', 'pate', 'pate de campagne', 'pate en croute', 'rillette', 'foie gras', 'galantine', 'jambon persille'],
        'charcuterie' => ['charcuterie', 'saucisson', 'saucisson sec', 'rosette', 'salami', 'chorizo', 'coppa', 'mortadelle', 'jambon cru', 'jambon blanc', 'jambon de bayonne', 'jambon de parme', 'viande des grison', 'assiette anglaise', 'planche mixte'],
    ];

    /** @var list<array{motif: string, longueur: int, forme: FormeAssiette}>|null */
    private ?array $motifs = null;

    /** Forme qui convient à cet intitulé, ou null si aucun mot-clé n'est reconnu. */
    public function proposer(string $libelle): ?FormeAssiette
    {
        $texte = self::normaliser($libelle);
        if ('' === $texte) {
            return null;
        }

        $retenue = null;
        $retenuePosition = \PHP_INT_MAX;
        $retenueLongueur = 0;
        foreach ($this->motifs() as ['motif' => $motif, 'longueur' => $longueur, 'forme' => $forme]) {
            if (1 !== preg_match($motif, $texte, $trouve, \PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $position = $trouve[0][1];
            if ($position < $retenuePosition || ($position === $retenuePosition && $longueur > $retenueLongueur)) {
                [$retenue, $retenuePosition, $retenueLongueur] = [$forme, $position, $longueur];
            }
        }

        return $retenue;
    }

    /** Minuscules, sans accents ni ligatures (« Œuf » → « oeuf »), mots séparés par une seule espace. */
    private static function normaliser(string $texte): string
    {
        $ascii = u($texte)->ascii()->lower()->toString();

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }

    /** @return list<array{motif: string, longueur: int, forme: FormeAssiette}> */
    private function motifs(): array
    {
        if (null === $this->motifs) {
            $this->motifs = [];
            foreach (self::MOTS_CLES as $forme => $motsCles) {
                foreach ($motsCles as $motCle) {
                    // Chaque mot au singulier ou au pluriel (-s, -x), mot entier.
                    $mots = array_map(static fn (string $mot): string => preg_quote($mot, '/').'(?:s|x)?', explode(' ', $motCle));
                    $this->motifs[] = [
                        'motif' => '/(?<![a-z0-9])'.implode(' ', $mots).'(?![a-z0-9])/',
                        'longueur' => \strlen($motCle),
                        'forme' => FormeAssiette::from($forme),
                    ];
                }
            }
        }

        return $this->motifs;
    }
}
