<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\Etablissement;
use App\Form\Donnees\FiltreEtablissements;
use App\Form\Donnees\SaisieEtablissement;
use App\Form\EtablissementType;
use App\Form\FiltreEtablissementsType;
use App\Repository\EtablissementRepository;
use App\Repository\UtilisateurRepository;
use App\Security\Voter\GestionVoter;
use App\Service\GestionEtablissements;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Établissements (F3.1), réservés aux administrateurs : liste filtrable avec le nombre de comptes rattachés, création
 * dans un panneau, fiche réduite (libellé, suspension et réactivation après confirmation).
 */
#[IsGranted(GestionVoter::CATALOGUE)]
final class EtablissementController extends AbstractController
{
    public const int PAR_PAGE = 20;
    private const string JETON_CSRF = 'etablissements';

    public function __construct(
        private readonly GestionEtablissements $gestion,
        private readonly EtablissementRepository $etablissements,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    #[Route('/gestion/etablissements', name: 'gestion_etablissements', methods: ['GET'])]
    public function liste(Request $request, FormFactoryInterface $formulaires, #[MapQueryParameter] int $page = 1): Response
    {
        return $this->afficherListe($request, $formulaires, $this->formulaireCreation(new SaisieEtablissement()), $page);
    }

    #[Route('/gestion/etablissements/nouveau', name: 'gestion_etablissement_creer', methods: ['POST'])]
    public function creer(Request $request, FormFactoryInterface $formulaires): Response
    {
        $saisie = new SaisieEtablissement();
        $formulaire = $this->formulaireCreation($saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $etablissement = $this->gestion->creer($saisie);
            $this->addFlash('ok', $this->traducteur->trans('etablissement.cree', ['%libelle%' => $etablissement->getLibelle()]));

            return $this->redirectToRoute('gestion_etablissement', ['id' => $etablissement->getId()]);
        }

        // Saisie refusée : la liste est réaffichée, panneau de création rouvert avec les erreurs.
        return $this->afficherListe($request, $formulaires, $formulaire, 1);
    }

    #[Route('/gestion/etablissements/{id<\d+>}', name: 'gestion_etablissement', methods: ['GET', 'POST'])]
    public function fiche(#[MapEntity(id: 'id')] Etablissement $etablissement, Request $request): Response
    {
        $saisie = SaisieEtablissement::depuis($etablissement);
        $formulaire = $this->createForm(EtablissementType::class, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->gestion->modifier($etablissement, $saisie);
            $this->addFlash('ok', $this->traducteur->trans('etablissement.enregistre', ['%libelle%' => $etablissement->getLibelle()]));

            return $this->redirectToRoute('gestion_etablissement', ['id' => $etablissement->getId()]);
        }

        return $this->render('gestion/etablissement/fiche.html.twig', [
            'etablissement' => $etablissement,
            'formulaire' => $formulaire,
            'utilisateurs' => $this->utilisateurs->count(['etablissement' => $etablissement]),
        ]);
    }

    #[Route('/gestion/etablissements/{id<\d+>}/suspendre', name: 'gestion_etablissement_suspendre', methods: ['POST'])]
    public function suspendre(#[MapEntity(id: 'id')] Etablissement $etablissement, Request $request): Response
    {
        return $this->changerStatut($etablissement, $request, false);
    }

    #[Route('/gestion/etablissements/{id<\d+>}/reactiver', name: 'gestion_etablissement_reactiver', methods: ['POST'])]
    public function reactiver(#[MapEntity(id: 'id')] Etablissement $etablissement, Request $request): Response
    {
        return $this->changerStatut($etablissement, $request, true);
    }

    private function changerStatut(Etablissement $etablissement, Request $request, bool $actif): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->gestion->changerStatut($etablissement, $actif);
        $this->addFlash('ok', $this->traducteur->trans($actif ? 'etablissement.reactive' : 'etablissement.suspendu', ['%libelle%' => $etablissement->getLibelle()]));

        return $this->redirectToRoute('gestion_etablissement', ['id' => $etablissement->getId()]);
    }

    /** @return FormInterface<SaisieEtablissement> */
    private function formulaireCreation(SaisieEtablissement $saisie): FormInterface
    {
        return $this->createForm(EtablissementType::class, $saisie, ['action' => $this->generateUrl('gestion_etablissement_creer')]);
    }

    /** @param FormInterface<SaisieEtablissement> $creation */
    private function afficherListe(Request $request, FormFactoryInterface $formulaires, FormInterface $creation, int $page): Response
    {
        $filtre = new FiltreEtablissements();
        // Les filtres sont lus dans l'URL, même quand la page répond à l'envoi du panneau de création.
        $filtres = $formulaires->createNamed('', FiltreEtablissementsType::class, $filtre);
        $filtres->submit($request->query->all(), false);

        $total = $this->etablissements->compterRecherche($filtre);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        return $this->render('gestion/etablissement/liste.html.twig', [
            // Vue et non formulaire : des filtres inconnus sont ignorés, la liste répond 200 (et non 422).
            'filtres' => $filtres->createView(),
            'filtre' => $filtre,
            'creation' => $creation,
            'lignes' => $this->etablissements->rechercher($filtre, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            'actifs' => $this->etablissements->compterActifs(),
            'convives' => $this->utilisateurs->compterConvives(),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }
}
