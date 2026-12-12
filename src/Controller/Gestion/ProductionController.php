<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Form\Donnees\FiltreProduction;
use App\Form\FiltreProductionType;
use App\Kernel;
use App\Security\Voter\GestionVoter;
use App\Service\Export\ExportProduction;
use App\Service\SyntheseProduction;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Synthèse de production (F5.2), pour les chefs et les administrateurs. Maquette : #gestion-commandes, « Synthèse de
 * production », sans plateaux ni paniers repas (hors périmètre).
 *
 * Filtres en paramètres d'URL (jour, période, établissement) ; jour précédent et suivant ; un bon de cuisine par
 * période, avec la liste nominative. Impression (feuille @media print), exports CSV et PDF avec les mêmes filtres (F5.3).
 */
#[IsGranted(GestionVoter::ACCES)]
final class ProductionController extends AbstractController
{
    public function __construct(
        private readonly SyntheseProduction $synthese,
        private readonly ExportProduction $export,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/gestion/production', name: 'gestion_production', methods: ['GET'])]
    public function synthese(Request $request): Response
    {
        [$filtre, $filtres, $jour] = $this->filtrer($request);
        $aujourdhui = $this->aujourdhui();

        return $this->render('gestion/production/synthese.html.twig', [
            // Vue et non formulaire : des filtres inconnus sont ignorés, la page répond 200 (et non 422).
            'filtres' => $filtres->createView(),
            'filtre' => $filtre,
            'jour' => $jour,
            'ecart' => (int) $aujourdhui->diff($jour)->format('%r%a'),
            ...$this->synthese->construire($filtre, $jour),
        ]);
    }

    #[Route('/gestion/production/export.csv', name: 'gestion_production_csv', methods: ['GET'])]
    public function csv(Request $request): Response
    {
        [$filtre, , $jour] = $this->filtrer($request);

        return $this->export->csv($filtre, $jour);
    }

    #[Route('/gestion/production/export.pdf', name: 'gestion_production_pdf', methods: ['GET'])]
    public function pdf(Request $request): Response
    {
        [$filtre, , $jour] = $this->filtrer($request);

        return $this->export->pdf($filtre, $jour);
    }

    /**
     * Filtres de la requête ; jour choisi, ou aujourd'hui (heure de Paris).
     *
     * @return array{FiltreProduction, FormInterface<FiltreProduction>, \DateTimeImmutable}
     */
    private function filtrer(Request $request): array
    {
        $filtre = new FiltreProduction();
        $filtres = $this->createForm(FiltreProductionType::class, $filtre)->handleRequest($request);

        return [$filtre, $filtres, $filtre->date ?? $this->aujourdhui()];
    }

    private function aujourdhui(): \DateTimeImmutable
    {
        return $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->setTime(0, 0);
    }
}
