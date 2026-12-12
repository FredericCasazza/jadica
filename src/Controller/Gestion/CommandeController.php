<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Form\Donnees\FiltreCommandes;
use App\Form\FiltreCommandesType;
use App\Kernel;
use App\Security\Voter\CommandeVoter;
use App\Security\Voter\GestionVoter;
use App\Service\Export\ExportCommandes;
use App\Service\ListeCommandes;
use App\Service\SemaineIso;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Liste des commandes (F5.1), pour les chefs et les administrateurs. Maquette : #gestion-commandes, « Liste des
 * commandes », sans validation en masse (hors périmètre) ; export CSV de la liste filtrée (F5.3).
 *
 * Semaine ISO dans l'adresse (comme le planning, F3.8 : flèches et « Aller à la semaine du… », sans limite), filtres en
 * paramètres d'URL (critère), 50 commandes par page ; détail en lecture seule, dans un dialogue (Turbo Frame
 * « detail-commande ») ou seul sans JavaScript.
 */
#[IsGranted(GestionVoter::ACCES)]
final class CommandeController extends AbstractController
{
    public function __construct(
        private readonly ListeCommandes $liste,
        private readonly ExportCommandes $export,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/gestion/commandes', name: 'gestion_commandes', methods: ['GET'])]
    public function semaineCourante(Request $request, #[MapQueryParameter] ?string $date = null, #[MapQueryParameter] int $page = 1): Response
    {
        // « Aller à la semaine du… » : la semaine du jour choisi, filtres gardés ; une date invalide ramène à la semaine
        // en cours.
        if (null !== $date) {
            $filtres = $this->filtrer($request)->versParametres();
            $lundi = SemaineIso::lundiDeSaisie($date);

            return null !== $lundi
                ? $this->redirectToRoute('gestion_commandes_semaine', SemaineIso::parametres($lundi) + $filtres)
                : $this->redirectToRoute('gestion_commandes', $filtres);
        }

        return $this->afficher($request, SemaineIso::lundiDe($this->horloge->now()), $page);
    }

    #[Route('/gestion/commandes/{annee<\d{4}>}-S{semaine<\d{1,2}>}', name: 'gestion_commandes_semaine', methods: ['GET'])]
    public function semaine(Request $request, int $annee, int $semaine, #[MapQueryParameter] int $page = 1): Response
    {
        $lundi = SemaineIso::lundi($annee, $semaine) ?? throw $this->createNotFoundException('Semaine inexistante.');

        return $this->afficher($request, $lundi, $page);
    }

    /** Export CSV de la liste filtrée de cette semaine, toutes les pages (F5.3, décision : statut compris). */
    #[Route('/gestion/commandes/{annee<\d{4}>}-S{semaine<\d{1,2}>}/export.csv', name: 'gestion_commandes_csv', methods: ['GET'])]
    public function csv(Request $request, int $annee, int $semaine): Response
    {
        $lundi = SemaineIso::lundi($annee, $semaine) ?? throw $this->createNotFoundException('Semaine inexistante.');

        return $this->export->csv($this->filtrer($request), $lundi);
    }

    #[Route('/gestion/commandes/{id<\d+>}', name: 'gestion_commande', methods: ['GET'])]
    public function detail(int $id): Response
    {
        $detail = $this->liste->detail($id) ?? throw $this->createNotFoundException('Commande introuvable.');
        $this->denyAccessUnlessGranted(CommandeVoter::VOIR, $detail['commande']);

        return $this->render('gestion/commande/detail.html.twig', $detail);
    }

    private function afficher(Request $request, \DateTimeImmutable $lundi, int $page): Response
    {
        $filtre = new FiltreCommandes();
        $filtres = $this->createForm(FiltreCommandesType::class, $filtre)->handleRequest($request);
        $aujourdhui = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU));

        return $this->render('gestion/commande/liste.html.twig', [
            // Vue et non formulaire : des filtres inconnus sont ignorés, la liste répond 200 (et non 422).
            'filtres' => $filtres->createView(),
            'filtre' => $filtre,
            'lundi' => $lundi,
            'ecart' => SemaineIso::ecart($lundi, $aujourdhui),
            'precedente' => $lundi->modify('-7 days'),
            'suivante' => $lundi->modify('+7 days'),
            ...$this->liste->construire($filtre, $lundi, $page),
        ]);
    }

    private function filtrer(Request $request): FiltreCommandes
    {
        $filtre = new FiltreCommandes();
        $this->createForm(FiltreCommandesType::class, $filtre)->handleRequest($request);

        return $filtre;
    }
}
