<?php

declare(strict_types=1);

namespace App\Service\Export;

use App\Entity\Etablissement;
use App\Entity\PlatRepas;
use App\Form\Donnees\FiltreProduction;
use App\Kernel;
use App\Service\SyntheseProduction;
use Dompdf\Dompdf;
use Dompdf\Options;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Exports de la synthèse de production (F5.3), sur les mêmes données que l'écran (SyntheseProduction, F5.2 : commandes
 * validées seulement, RG-11 ; établissement de la commande, RG-6).
 *
 * - CSV : les quantités (une ligne par plat : période, catégorie, plat, une colonne par établissement du jour, total ;
 *   une ligne « Couverts » par période), puis la liste nominative (période, nom, prénom, établissement, plats,
 *   remarque) dans le même fichier (décision de F5.3).
 * - PDF (dompdf, sans binaire externe) : un bon de cuisine par période, puis sa liste nominative, sur des pages A4 ;
 *   en paysage si un bon a plus de PAYSAGE_AU_DELA établissements. Police DejaVu, livrée avec dompdf (décision de F5.3).
 *   Aucune ressource distante n'est chargée.
 */
final readonly class ExportProduction
{
    /** Au-delà de ce nombre d'établissements dans un bon, le tableau des quantités ne tient plus en portrait. */
    public const int PAYSAGE_AU_DELA = 5;

    public function __construct(
        private SyntheseProduction $synthese,
        private TranslatorInterface $traducteur,
        private Environment $twig,
        private ClockInterface $horloge,
        #[Autowire('%kernel.cache_dir%/dompdf')]
        private string $dossierCache,
    ) {
    }

    public function csv(FiltreProduction $filtre, \DateTimeImmutable $jour): Response
    {
        return Csv::reponse($this->lignes($filtre, $jour), \sprintf('production-%s.csv', $jour->format('Y-m-d')));
    }

    public function pdf(FiltreProduction $filtre, \DateTimeImmutable $jour): Response
    {
        return new Response($this->document($filtre, $jour), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, \sprintf('production-%s.pdf', $jour->format('Y-m-d'))),
        ]);
    }

    /**
     * @return list<list<string|int|null>>
     */
    public function lignes(FiltreProduction $filtre, \DateTimeImmutable $jour): array
    {
        $synthese = $this->synthese->construire($filtre, $jour);
        $t = fn (string $cle): string => $this->traducteur->trans('export.production.'.$cle);

        // Une colonne par établissement présent ce jour, toutes périodes confondues, par ordre alphabétique.
        $etablissements = [];
        foreach ($synthese['bons'] as $bon) {
            foreach ($bon['etablissements'] as $etablissement) {
                $etablissements[(int) $etablissement->getId()] = $etablissement;
            }
        }
        $collateur = new \Collator('fr_FR');
        uasort($etablissements, static fn (Etablissement $a, Etablissement $b): int => (int) $collateur->compare($a->getLibelle(), $b->getLibelle()));
        $libelles = array_values(array_map(static fn (Etablissement $e): string => (string) $e->getLibelle(), $etablissements));
        $ids = array_keys($etablissements);

        $lignes = [
            [$t('titre'), $jour->format('d/m/Y')],
            [],
            [$t('periode'), $t('categorie'), $t('plat'), ...$libelles, $t('total')],
        ];
        foreach ($synthese['bons'] as $bon) {
            $periode = $bon['periode']->getLibelle();
            foreach ($bon['categories'] as $groupe) {
                $categorie = $groupe['categorie']?->getLibelle() ?? $this->traducteur->trans('production.sans_categorie');
                foreach ($groupe['plats'] as $ligne) {
                    $lignes[] = [
                        $periode,
                        $categorie,
                        $ligne['plat']->getLibelle(),
                        ...array_map(static fn (int $id): int => $ligne['parEtablissement'][$id] ?? 0, $ids),
                        $ligne['total'],
                    ];
                }
            }
            $lignes[] = [
                $periode,
                $t('couverts'),
                null,
                ...array_map(static fn (int $id): int => $bon['couvertsParEtablissement'][$id] ?? 0, $ids),
                $bon['couverts'],
            ];
        }

        $lignes[] = [];
        $lignes[] = [$t('liste_nominative')];
        $lignes[] = [$t('periode'), $t('nom'), $t('prenom'), $t('etablissement'), $t('plats'), $t('remarque')];
        foreach ($synthese['bons'] as $bon) {
            foreach ($bon['convives'] as $convive) {
                $commande = $convive['commande'];
                $lignes[] = [
                    $bon['periode']->getLibelle(),
                    $commande->getUtilisateur()->getNom(),
                    $commande->getUtilisateur()->getPrenom(),
                    $commande->getEtablissement()->getLibelle(),
                    implode(', ', array_map(static fn (PlatRepas $propose): string => $propose->getPlat()->getLibelle(), $convive['plats'])),
                    $commande->getRemarque(),
                ];
            }
        }

        return $lignes;
    }

    /** Contenu du PDF de la synthèse. */
    public function document(FiltreProduction $filtre, \DateTimeImmutable $jour): string
    {
        $synthese = $this->synthese->construire($filtre, $jour);
        $paysage = [] !== array_filter($synthese['bons'], static fn (array $bon): bool => \count($bon['etablissements']) > self::PAYSAGE_AU_DELA);

        if (!is_dir($this->dossierCache)) {
            mkdir($this->dossierCache, 0o775, true);
        }
        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'fontCache' => $this->dossierCache,
            'tempDir' => $this->dossierCache,
        ]);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->twig->render('gestion/production/pdf.html.twig', [
            'jour' => $jour,
            'filtre' => $filtre,
            ...$synthese,
        ]));
        $dompdf->setPaper('A4', $paysage ? 'landscape' : 'portrait');
        $dompdf->render();

        // Pied de page : date d'édition et numéro de page, sur chaque page.
        $edition = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));
        $pied = $this->traducteur->trans('export.production.pied', [
            '%date%' => $edition->format('d/m/Y'),
            '%heure%' => $edition->format('H:i'),
        ]);
        $canevas = $dompdf->getCanvas();
        $police = $dompdf->getFontMetrics()->getFont('DejaVu Sans') ?? throw new \LogicException('Police DejaVu Sans absente de dompdf.');
        $canevas->page_text(36, $canevas->get_height() - 28, $pied, $police, 8, [0.45, 0.42, 0.38]);

        return (string) $dompdf->output();
    }
}
