<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\Periode;
use App\Form\Donnees\SaisiePeriode;
use App\Form\PeriodeType;
use App\Repository\PeriodeRepository;
use App\Security\Voter\GestionVoter;
use App\Service\GestionPeriodes;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Périodes (F3.2), réservées aux administrateurs : liste dans l'ordre d'affichage, création dans un panneau, fiche
 * (libellé, heure de début, délai de réservation, position ; suspension et réactivation après confirmation).
 */
#[IsGranted(GestionVoter::CATALOGUE)]
final class PeriodeController extends AbstractController
{
    private const string JETON_CSRF = 'periodes';

    public function __construct(
        private readonly GestionPeriodes $gestion,
        private readonly PeriodeRepository $periodes,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    #[Route('/gestion/periodes', name: 'gestion_periodes', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->afficherListe($this->formulaireCreation(SaisiePeriode::nouvelle($this->periodes->positionSuivante())));
    }

    #[Route('/gestion/periodes/nouvelle', name: 'gestion_periode_creer', methods: ['POST'])]
    public function creer(Request $request): Response
    {
        $saisie = new SaisiePeriode();
        $formulaire = $this->formulaireCreation($saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $periode = $this->gestion->creer($saisie);
            $this->addFlash('ok', $this->traducteur->trans('periode.creee', ['%libelle%' => $periode->getLibelle()]));

            return $this->redirectToRoute('gestion_periode', ['id' => $periode->getId()]);
        }

        // Saisie refusée : la liste est réaffichée, panneau de création rouvert avec les erreurs.
        return $this->afficherListe($formulaire);
    }

    #[Route('/gestion/periodes/{id<\d+>}', name: 'gestion_periode', methods: ['GET', 'POST'])]
    public function fiche(#[MapEntity(id: 'id')] Periode $periode, Request $request): Response
    {
        $saisie = SaisiePeriode::depuis($periode);
        $formulaire = $this->createForm(PeriodeType::class, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->gestion->modifier($periode, $saisie);
            $this->addFlash('ok', $this->traducteur->trans('periode.enregistree', ['%libelle%' => $periode->getLibelle()]));

            return $this->redirectToRoute('gestion_periode', ['id' => $periode->getId()]);
        }

        return $this->render('gestion/periode/fiche.html.twig', [
            'periode' => $periode,
            'formulaire' => $formulaire,
        ]);
    }

    #[Route('/gestion/periodes/{id<\d+>}/suspendre', name: 'gestion_periode_suspendre', methods: ['POST'])]
    public function suspendre(#[MapEntity(id: 'id')] Periode $periode, Request $request): Response
    {
        return $this->changerStatut($periode, $request, false);
    }

    #[Route('/gestion/periodes/{id<\d+>}/reactiver', name: 'gestion_periode_reactiver', methods: ['POST'])]
    public function reactiver(#[MapEntity(id: 'id')] Periode $periode, Request $request): Response
    {
        return $this->changerStatut($periode, $request, true);
    }

    private function changerStatut(Periode $periode, Request $request, bool $actif): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->gestion->changerStatut($periode, $actif);
        $this->addFlash('ok', $this->traducteur->trans($actif ? 'periode.reactivee' : 'periode.suspendue', ['%libelle%' => $periode->getLibelle()]));

        return $this->redirectToRoute('gestion_periode', ['id' => $periode->getId()]);
    }

    /** @return FormInterface<SaisiePeriode> */
    private function formulaireCreation(SaisiePeriode $saisie): FormInterface
    {
        return $this->createForm(PeriodeType::class, $saisie, ['action' => $this->generateUrl('gestion_periode_creer')]);
    }

    /** @param FormInterface<SaisiePeriode> $creation */
    private function afficherListe(FormInterface $creation): Response
    {
        return $this->render('gestion/periode/liste.html.twig', [
            'periodes' => $this->periodes->trouverToutes(),
            'creation' => $creation,
        ]);
    }
}
