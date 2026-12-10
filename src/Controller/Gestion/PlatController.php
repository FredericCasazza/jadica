<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Entity\Repas;
use App\Exception\PhotoIllisibleException;
use App\Exception\PlatNonProposableException;
use App\Form\Donnees\FiltrePlats;
use App\Form\Donnees\SaisiePlat;
use App\Form\FiltrePlatsType;
use App\Form\PlatType;
use App\Repository\AllergeneRepository;
use App\Repository\CategoriePlatRepository;
use App\Repository\PlatRepository;
use App\Repository\RepasRepository;
use App\Security\Voter\GestionVoter;
use App\Service\GestionPlats;
use App\Service\GestionRepas;
use App\Service\SuggestionIllustration;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Fiches plats (F3.4), réservées aux administrateurs : liste filtrable, création sur une page, fiche (formulaire et
 * aperçu tel que le convive le verra ; suspension et réactivation après confirmation).
 */
#[IsGranted(GestionVoter::CATALOGUE)]
final class PlatController extends AbstractController
{
    public const int PAR_PAGE = 20;
    private const string JETON_CSRF = 'plats';

    public function __construct(
        private readonly GestionPlats $gestion,
        private readonly PlatRepository $plats,
        private readonly AllergeneRepository $allergenes,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    #[Route('/gestion/plats', name: 'gestion_plats', methods: ['GET'])]
    public function liste(Request $request, FormFactoryInterface $formulaires, #[MapQueryParameter] int $page = 1): Response
    {
        $filtre = new FiltrePlats();
        $filtres = $formulaires->createNamed('', FiltrePlatsType::class, $filtre);
        $filtres->submit($request->query->all(), false);

        $total = $this->plats->compterRecherche($filtre);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        return $this->render('gestion/plat/liste.html.twig', [
            // Vue et non formulaire : des filtres inconnus sont ignorés, la liste répond 200 (et non 422).
            'filtres' => $filtres->createView(),
            'filtre' => $filtre,
            'lignes' => $this->plats->rechercher($filtre, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            'actifs' => $this->plats->compterActifs(),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }

    /**
     * Forme d'illustration proposée pour un intitulé (contrôleur Stimulus illustration de la fiche plat, en quittant le
     * champ Intitulé) : `{"forme": "soupe"}`, ou `{"forme": null}` si rien ne convient.
     */
    #[Route('/gestion/plats/illustration', name: 'gestion_plat_illustration', methods: ['GET'])]
    public function proposerIllustration(SuggestionIllustration $suggestion, #[MapQueryParameter] string $libelle = ''): JsonResponse
    {
        return $this->json(['forme' => $suggestion->proposer(mb_substr($libelle, 0, 255))?->value]);
    }

    #[Route('/gestion/plats/nouveau', name: 'gestion_plat_creer', methods: ['GET', 'POST'])]
    /**
     * Responsable du projet (F3.8) : ouverte depuis la composition d'un repas, faute de résultat (`?libelle=` : la
     * recherche, `&categorie=` : la catégorie où l'on cherchait, `&repas=` : le repas en cours de composition), la fiche
     * reprend la recherche comme intitulé et la catégorie ; une fois créée, elle est proposée dans le repas (mêmes
     * règles qu'un ajout depuis la fiche du repas) et l'administrateur revient au repas.
     */
    public function creer(
        Request $request,
        RepasRepository $repasExistants,
        CategoriePlatRepository $categories,
        GestionRepas $gestionRepas,
        #[MapQueryParameter] string $libelle = '',
        #[MapQueryParameter] ?int $categorie = null,
        #[MapQueryParameter] ?int $repas = null,
    ): Response {
        $saisie = new SaisiePlat();
        // Responsable du projet (revue de F3.5) : « Aucun allergène majeur » est coché d'office à la création.
        $saisie->aucunAllergene = true;
        $saisie->libelle = mb_substr(trim($libelle), 0, 255);
        $categorieProposee = null === $categorie ? null : $categories->find($categorie);
        if ($categorieProposee instanceof CategoriePlat && $categorieProposee->isActif()) {
            $saisie->categorie = $categorieProposee;
        }
        $repasEnCours = null === $repas ? null : $repasExistants->find($repas);
        $formulaire = $this->createForm(PlatType::class, $saisie)->handleRequest($request);

        $plat = null;
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $plat = $this->gestion->creer($saisie);
            } catch (PhotoIllisibleException) {
                $this->refuserPhoto($formulaire);
            }
        }
        if ($plat instanceof Plat) {
            if (!$repasEnCours instanceof Repas) {
                $this->addFlash('ok', $this->traducteur->trans('plat.cree', ['%libelle%' => $plat->getLibelle()]));

                return $this->redirectToRoute('gestion_plat', ['id' => $plat->getId()]);
            }
            try {
                $gestionRepas->proposer($repasEnCours, $plat);
                $this->addFlash('ok', $this->traducteur->trans('plat.cree_et_propose', ['%libelle%' => $plat->getLibelle()]));
            } catch (PlatNonProposableException $refus) {
                $this->addFlash('ok', $this->traducteur->trans('plat.cree', ['%libelle%' => $plat->getLibelle()]));
                $this->addFlash('err', $this->traducteur->trans($refus->cleMessage, ['%libelle%' => $plat->getLibelle()]));
            }

            return $this->redirectToRoute('gestion_repas', ['id' => $repasEnCours->getId()]);
        }

        return $this->render('gestion/plat/nouveau.html.twig', ['formulaire' => $formulaire, 'repas' => $repasEnCours]);
    }

    #[Route('/gestion/plats/{id<\d+>}', name: 'gestion_plat', methods: ['GET', 'POST'])]
    public function fiche(#[MapEntity(id: 'id')] Plat $plat, Request $request): Response
    {
        $saisie = SaisiePlat::depuis($plat);
        $formulaire = $this->createForm(PlatType::class, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $this->gestion->modifier($plat, $saisie);
                $this->addFlash('ok', $this->traducteur->trans('plat.enregistre', ['%libelle%' => $plat->getLibelle()]));

                return $this->redirectToRoute('gestion_plat', ['id' => $plat->getId()]);
            } catch (PhotoIllisibleException) {
                $this->refuserPhoto($formulaire);
            }
        }

        return $this->render('gestion/plat/fiche.html.twig', [
            'plat' => $plat,
            'formulaire' => $formulaire,
            'allergenes' => $this->allergenes->requeteParLibelle()->getQuery()->getResult(),
        ]);
    }

    #[Route('/gestion/plats/{id<\d+>}/suspendre', name: 'gestion_plat_suspendre', methods: ['POST'])]
    public function suspendre(#[MapEntity(id: 'id')] Plat $plat, Request $request): Response
    {
        return $this->changerStatut($plat, $request, false);
    }

    #[Route('/gestion/plats/{id<\d+>}/reactiver', name: 'gestion_plat_reactiver', methods: ['POST'])]
    public function reactiver(#[MapEntity(id: 'id')] Plat $plat, Request $request): Response
    {
        return $this->changerStatut($plat, $request, true);
    }

    private function changerStatut(Plat $plat, Request $request, bool $actif): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->gestion->changerStatut($plat, $actif);
        $this->addFlash('ok', $this->traducteur->trans($actif ? 'plat.reactive' : 'plat.suspendu', ['%libelle%' => $plat->getLibelle()]));

        return $this->redirectToRoute('gestion_plat', ['id' => $plat->getId()]);
    }

    /** @param FormInterface<SaisiePlat> $formulaire */
    private function refuserPhoto(FormInterface $formulaire): void
    {
        $formulaire->get('photo')->addError(new FormError($this->traducteur->trans('plat.photo_illisible', [], 'validators')));
    }
}
