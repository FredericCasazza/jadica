<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Form\Donnees\SaisieDuplicationPlage;
use App\Form\DuplicationPlageType;
use App\Kernel;
use App\Repository\EtablissementRepository;
use App\Repository\RepasRepository;
use App\Security\Voter\GestionVoter;
use App\Service\DuplicationRepas;
use App\Service\MessagesDuplication;
use App\Service\PlanningSemaine;
use App\Service\SemaineIso;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Planning des menus (F3.8), réservé aux administrateurs. Maquette : #gestion-menus, « Planning des menus ».
 *
 * Grille d'une semaine ISO (jours en colonnes, périodes en lignes), navigation de semaine en semaine, filtre par
 * établissement dans l'adresse, création pré-remplie depuis une case, « Publier la semaine » (F3.6) et duplication
 * d'une semaine vers une autre (RG-12) ou d'une plage de dates vers une autre (F3.10).
 */
#[IsGranted(GestionVoter::CATALOGUE)]
final class PlanningController extends AbstractController
{
    public function __construct(
        private readonly EtablissementRepository $etablissements,
        private readonly RepasRepository $repas,
        private readonly TranslatorInterface $traducteur,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/gestion/planning', name: 'gestion_planning', methods: ['GET'])]
    public function semaineCourante(PlanningSemaine $planning, #[MapQueryParameter] ?int $etablissement = null, #[MapQueryParameter] ?string $date = null): Response
    {
        // « Aller à la semaine du… » (ajout à F4.5) : la semaine du jour choisi, sans limite ; une date invalide ramène à
        // la semaine en cours.
        if (null !== $date) {
            $lundi = SemaineIso::lundiDeSaisie($date);
            $filtre = array_filter(['etablissement' => $etablissement]);

            return null !== $lundi
                ? $this->redirectToRoute('gestion_planning_semaine', SemaineIso::parametres($lundi) + $filtre)
                : $this->redirectToRoute('gestion_planning', $filtre);
        }

        return $this->afficher($planning, SemaineIso::lundiDe($this->horloge->now()), $etablissement);
    }

    #[Route('/gestion/planning/{annee<\d{4}>}-S{semaine<\d{1,2}>}', name: 'gestion_planning_semaine', methods: ['GET'])]
    public function semaine(PlanningSemaine $planning, int $annee, int $semaine, #[MapQueryParameter] ?int $etablissement = null): Response
    {
        return $this->afficher($planning, $this->lundi($annee, $semaine), $etablissement);
    }

    /**
     * Duplication de la semaine affichée vers celle qui contient la date « cible » (RG-12) : toute la semaine, quel que
     * soit le filtre (décision de F3.8). Revient au planning de la semaine cible.
     */
    #[Route('/gestion/planning/{annee<\d{4}>}-S{semaine<\d{1,2}>}/dupliquer', name: 'gestion_planning_dupliquer', methods: ['POST'])]
    public function dupliquer(int $annee, int $semaine, Request $request, DuplicationRepas $duplication, MessagesDuplication $messages): Response
    {
        if (!$this->isCsrfTokenValid(RepasController::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $source = $this->lundi($annee, $semaine);
        $saisie = $request->getPayload()->getString('cible');
        $cible = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie, new \DateTimeZone(Kernel::FUSEAU));
        $retour = ['annee' => $annee, 'semaine' => $semaine];

        if (false === $cible || $cible->format('Y-m-d') !== $saisie) {
            $this->addFlash('err', $this->traducteur->trans('planning.duplication.cible_invalide'));

            return $this->redirectToRoute('gestion_planning_semaine', $retour);
        }
        $cible = $cible->modify('monday this week');
        if ($cible->format('Y-m-d') === $source->format('Y-m-d')) {
            $this->addFlash('err', $this->traducteur->trans('planning.duplication.meme_semaine'));

            return $this->redirectToRoute('gestion_planning_semaine', $retour);
        }

        $bilan = $duplication->dupliquerSemaine($source, $cible);
        $this->addFlash([] === $bilan->copies ? 'info' : 'ok', $this->traducteur->trans('planning.duplication.copies', [
            '%count%' => \count($bilan->copies),
            '%semaine%' => new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'd MMMM y')->format($cible),
        ]));
        foreach ($messages->avertissements($bilan) as $avertissement) {
            $this->addFlash('info', $avertissement);
        }

        return $this->redirectToRoute('gestion_planning_semaine', SemaineIso::parametres($cible));
    }

    /**
     * F3.10 : duplication des menus d'une plage de dates vers une autre (RG-12), tous établissements. Le premier jour
     * proposé est le lundi de la semaine du paramètre « du » (la semaine affichée), ignoré s'il est invalide. Revient au
     * planning de la première semaine de la plage cible.
     */
    #[Route('/gestion/planning/dupliquer', name: 'gestion_planning_dupliquer_plage', methods: ['GET', 'POST'])]
    public function dupliquerPlage(Request $request, DuplicationRepas $duplication, MessagesDuplication $messages, #[MapQueryParameter] ?string $du = null): Response
    {
        $propose = null === $du ? null : SemaineIso::lundiDeSaisie($du);
        $saisie = new SaisieDuplicationPlage();
        $saisie->du = $propose;
        $formulaire = $this->createForm(DuplicationPlageType::class, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid() && null !== $saisie->du && null !== $saisie->au && null !== $saisie->vers) {
            $bilan = $duplication->dupliquerPlage($saisie->du, $saisie->au, $saisie->vers);
            $format = new \IntlDateFormatter('fr', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, Kernel::FUSEAU, null, 'd MMMM y');
            $this->addFlash([] === $bilan->copies ? 'info' : 'ok', $this->traducteur->trans('planning.plage.copies', [
                '%count%' => \count($bilan->copies),
                '%du%' => $format->format($saisie->vers),
                '%au%' => $format->format($saisie->vers->modify(\sprintf('+%d days', (int) $saisie->du->diff($saisie->au)->days))),
            ]));
            foreach ($messages->avertissements($bilan) as $avertissement) {
                $this->addFlash('info', $avertissement);
            }

            return $this->redirectToRoute('gestion_planning_semaine', SemaineIso::parametres($saisie->vers));
        }

        return $this->render('gestion/planning/dupliquer.html.twig', [
            'formulaire' => $formulaire,
            'retour' => $propose ?? SemaineIso::lundiDe($this->horloge->now()),
        ]);
    }

    private function afficher(PlanningSemaine $planning, \DateTimeImmutable $lundi, ?int $etablissement): Response
    {
        $filtre = null === $etablissement ? null : $this->etablissements->find($etablissement);
        $aujourdhui = $this->horloge->now()->setTimezone(new \DateTimeZone(Kernel::FUSEAU))->setTime(0, 0);

        return $this->render('gestion/planning/semaine.html.twig', [
            'lundi' => $lundi,
            'ecart' => SemaineIso::ecart($lundi, $aujourdhui),
            'aujourdhui' => $aujourdhui->format('Y-m-d'),
            'precedente' => $lundi->modify('-7 days'),
            'suivante' => $lundi->modify('+7 days'),
            'precedenteRemplie' => $this->repas->compterEntre($lundi->modify('-7 days'), $lundi->modify('-1 day')) > 0,
            'filtre' => $filtre,
            'etablissements' => $this->etablissements->trouverTous(),
            'grille' => $planning->construire($lundi, $filtre),
        ]);
    }

    /** Lundi d'une semaine ISO, heure de Paris ; une semaine qui n'existe pas (00, 54, 53 d'une année qui n'en a que 52) : 404. */
    private function lundi(int $annee, int $semaine): \DateTimeImmutable
    {
        return SemaineIso::lundi($annee, $semaine) ?? throw $this->createNotFoundException('Semaine inexistante.');
    }
}
