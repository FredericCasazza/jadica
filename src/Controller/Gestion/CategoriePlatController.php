<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Exception\OrdreCategoriesPerimeException;
use App\Exception\PlatParDefautRefuseException;
use App\Form\CategoriePlatType;
use App\Form\Donnees\SaisieCategorie;
use App\Repository\CategoriePlatRepository;
use App\Repository\PlatRepository;
use App\Security\Voter\GestionVoter;
use App\Service\GestionCategories;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Catégories de plats (F3.3), réservées aux administrateurs : liste dans l'ordre de la composition, réordonnancement
 * (glisser-déposer ou boutons « Monter » / « Descendre »), création dans un panneau, fiche (libellé, limite de choix,
 * obligatoire, position ; suspension et réactivation après confirmation) ; plats par défaut de la catégorie, ajoutés par
 * recherche ou retirés (F3.9).
 */
#[IsGranted(GestionVoter::CATALOGUE)]
final class CategoriePlatController extends AbstractController
{
    public const string JETON_CSRF = 'categories';

    /** Plats proposés au plus par la recherche « Ajouter un plat par défaut… » (F3.9). */
    private const int POSSIBLES_AFFICHES = 8;

    public function __construct(
        private readonly GestionCategories $gestion,
        private readonly CategoriePlatRepository $categories,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    #[Route('/gestion/categories', name: 'gestion_categories', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->afficherListe($this->formulaireCreation(SaisieCategorie::nouvelle($this->categories->positionSuivante())));
    }

    #[Route('/gestion/categories/nouvelle', name: 'gestion_categorie_creer', methods: ['POST'])]
    public function creer(Request $request): Response
    {
        $saisie = new SaisieCategorie();
        $formulaire = $this->formulaireCreation($saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $categorie = $this->gestion->creer($saisie);
            $this->addFlash('ok', $this->traducteur->trans('categorie.creee', ['%libelle%' => $categorie->getLibelle()]));

            return $this->redirectToRoute('gestion_categorie', ['id' => $categorie->getId()]);
        }

        // Saisie refusée : la liste est réaffichée, panneau de création rouvert avec les erreurs.
        return $this->afficherListe($formulaire);
    }

    /**
     * Ordre de la liste : « ordre[] » donne toutes les catégories dans l'ordre voulu (après un glisser-déposer) ;
     * « deplacer » (« identifiant:monter » ou « identifiant:descendre ») y déplace en plus une catégorie d'une place.
     */
    #[Route('/gestion/categories/ordre', name: 'gestion_categories_ordonner', methods: ['POST'])]
    public function ordonner(Request $request): Response
    {
        $donnees = $request->getPayload();
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $donnees->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $identifiants = [];
        foreach ($donnees->all('ordre') as $valeur) {
            $identifiants[] = \is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : 0;
        }

        if (1 === preg_match('/^(\d+):('.GestionCategories::MONTER.'|'.GestionCategories::DESCENDRE.')$/', $donnees->getString('deplacer'), $deplacement)) {
            $identifiants = GestionCategories::deplacer($identifiants, (int) $deplacement[1], $deplacement[2]);
        }

        try {
            $this->gestion->reordonner($identifiants);
            $this->addFlash('ok', $this->traducteur->trans('categorie.ordre.enregistre'));
        } catch (OrdreCategoriesPerimeException) {
            $this->addFlash('err', $this->traducteur->trans('categorie.ordre.perime'));
        }

        // Sans ancre : Turbo ne réafficherait pas une page qui ne diffère de l'actuelle que par son ancre. Le focus
        // revient au bouton utilisé par le contrôleur Stimulus « reordonner ».
        return $this->redirectToRoute('gestion_categories');
    }

    #[Route('/gestion/categories/{id<\d+>}', name: 'gestion_categorie', methods: ['GET', 'POST'])]
    public function fiche(#[MapEntity(id: 'id')] CategoriePlat $categorie, Request $request, PlatRepository $plats): Response
    {
        $saisie = SaisieCategorie::depuis($categorie);
        $formulaire = $this->createForm(CategoriePlatType::class, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->gestion->modifier($categorie, $saisie);
            $this->addFlash('ok', $this->traducteur->trans('categorie.enregistree', ['%libelle%' => $categorie->getLibelle()]));

            return $this->redirectToRoute('gestion_categorie', ['id' => $categorie->getId()]);
        }

        return $this->render('gestion/categorie/fiche.html.twig', [
            'categorie' => $categorie,
            'formulaire' => $formulaire,
            'platsParDefaut' => $plats->trouverParDefaut($categorie),
        ]);
    }

    #[Route('/gestion/categories/{id<\d+>}/suspendre', name: 'gestion_categorie_suspendre', methods: ['POST'])]
    public function suspendre(#[MapEntity(id: 'id')] CategoriePlat $categorie, Request $request): Response
    {
        return $this->changerStatut($categorie, $request, false);
    }

    #[Route('/gestion/categories/{id<\d+>}/reactiver', name: 'gestion_categorie_reactiver', methods: ['POST'])]
    public function reactiver(#[MapEntity(id: 'id')] CategoriePlat $categorie, Request $request): Response
    {
        return $this->changerStatut($categorie, $request, true);
    }

    /**
     * Plats à ajouter aux plats par défaut (champ « Ajouter un plat… » de la fiche, F3.9) : chargés dans le cadre
     * Turbo du panneau, ou en page entière sans JavaScript.
     */
    #[Route('/gestion/categories/{id<\d+>}/plats-par-defaut/possibles', name: 'gestion_categorie_par_defaut_possibles', methods: ['GET'])]
    public function platsParDefautPossibles(
        #[MapEntity(id: 'id')] CategoriePlat $categorie,
        PlatRepository $plats,
        #[MapQueryParameter] string $q = '',
    ): Response {
        return $this->render('gestion/categorie/par_defaut_possibles.html.twig', [
            'categorie' => $categorie,
            'recherche' => trim($q),
            'plats' => $plats->rechercherParDefautPossibles($categorie, $q, self::POSSIBLES_AFFICHES),
        ]);
    }

    #[Route('/gestion/categories/{id<\d+>}/plats-par-defaut', name: 'gestion_categorie_par_defaut_ajouter', methods: ['POST'])]
    public function ajouterPlatParDefaut(#[MapEntity(id: 'id')] CategoriePlat $categorie, Request $request, PlatRepository $plats): Response
    {
        $this->verifierJeton($request);
        $identifiant = $request->getPayload()->getString('plat');
        $plat = ctype_digit($identifiant) ? $plats->find((int) $identifiant) : null;
        if (!$plat instanceof Plat) {
            throw $this->createNotFoundException('Plat inconnu.');
        }

        try {
            $this->gestion->ajouterPlatParDefaut($categorie, $plat);
            $this->addFlash('ok', $this->traducteur->trans('categorie.par_defaut.ajoute', ['%libelle%' => $plat->getLibelle()]));
        } catch (PlatParDefautRefuseException $refus) {
            $this->addFlash('err', $this->traducteur->trans($refus->cleMessage, ['%libelle%' => $plat->getLibelle()]));
        }

        return $this->redirectToRoute('gestion_categorie', ['id' => $categorie->getId()]);
    }

    #[Route('/gestion/categories/{id<\d+>}/plats-par-defaut/{plat<\d+>}/retirer', name: 'gestion_categorie_par_defaut_retirer', methods: ['POST'])]
    public function retirerPlatParDefaut(
        #[MapEntity(id: 'id')] CategoriePlat $categorie,
        #[MapEntity(id: 'plat')] Plat $plat,
        Request $request,
    ): Response {
        $this->verifierJeton($request);

        try {
            $this->gestion->retirerPlatParDefaut($categorie, $plat);
            $this->addFlash('ok', $this->traducteur->trans('categorie.par_defaut.retire', ['%libelle%' => $plat->getLibelle()]));
        } catch (PlatParDefautRefuseException $refus) {
            $this->addFlash('err', $this->traducteur->trans($refus->cleMessage, ['%libelle%' => $plat->getLibelle()]));
        }

        return $this->redirectToRoute('gestion_categorie', ['id' => $categorie->getId()]);
    }

    private function changerStatut(CategoriePlat $categorie, Request $request, bool $actif): Response
    {
        $this->verifierJeton($request);
        $this->gestion->changerStatut($categorie, $actif);
        $this->addFlash('ok', $this->traducteur->trans($actif ? 'categorie.reactivee' : 'categorie.suspendue', ['%libelle%' => $categorie->getLibelle()]));

        return $this->redirectToRoute('gestion_categorie', ['id' => $categorie->getId()]);
    }

    private function verifierJeton(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    /** @return FormInterface<SaisieCategorie> */
    private function formulaireCreation(SaisieCategorie $saisie): FormInterface
    {
        return $this->createForm(CategoriePlatType::class, $saisie, ['action' => $this->generateUrl('gestion_categorie_creer')]);
    }

    /** @param FormInterface<SaisieCategorie> $creation */
    private function afficherListe(FormInterface $creation): Response
    {
        return $this->render('gestion/categorie/liste.html.twig', [
            'categories' => $this->categories->trouverToutes(),
            'creation' => $creation,
        ]);
    }
}
