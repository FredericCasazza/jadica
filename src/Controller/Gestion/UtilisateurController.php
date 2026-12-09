<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\Utilisateur;
use App\Exception\DernierAdministrateurException;
use App\Exception\ModificationDeSoiException;
use App\Form\Donnees\FicheUtilisateur;
use App\Form\Donnees\FiltreUtilisateurs;
use App\Form\FiltreUtilisateursType;
use App\Form\UtilisateurType;
use App\Repository\DemandeClientRepository;
use App\Repository\UtilisateurRepository;
use App\Security\Voter\GestionVoter;
use App\Service\GestionUtilisateurs;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gestion des utilisateurs (F2.8), réservée aux administrateurs : liste paginée et filtrable, fiche modifiable,
 * suppression après confirmation. Un administrateur ne peut pas se retirer son rôle, se désactiver ni se supprimer ici.
 */
#[IsGranted(GestionVoter::UTILISATEURS)]
final class UtilisateurController extends AbstractController
{
    public const int PAR_PAGE = 20;
    private const string JETON_CSRF = 'utilisateurs';

    public function __construct(
        private readonly GestionUtilisateurs $gestion,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    #[Route('/gestion/utilisateurs', name: 'gestion_utilisateurs', methods: ['GET'])]
    public function liste(Request $request, UtilisateurRepository $depot, FormFactoryInterface $formulaires, #[MapQueryParameter] int $page = 1): Response
    {
        $filtre = new FiltreUtilisateurs();
        $filtres = $formulaires->createNamed('', FiltreUtilisateursType::class, $filtre)->handleRequest($request);

        $total = $depot->compterRecherche($filtre);
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);

        return $this->render('gestion/utilisateur/liste.html.twig', [
            // Vue et non formulaire : des filtres inconnus sont ignorés, la liste répond 200 (et non 422).
            'filtres' => $filtres->createView(),
            'filtre' => $filtre,
            'utilisateurs' => $depot->rechercher($filtre, self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            'parRole' => $depot->compterParRole(),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }

    #[Route('/gestion/utilisateurs/{id<\d+>}', name: 'gestion_utilisateur', methods: ['GET', 'POST'])]
    public function fiche(
        #[MapEntity(id: 'id')] Utilisateur $compte,
        #[CurrentUser] Utilisateur $administrateur,
        Request $request,
        DemandeClientRepository $demandes,
        Security $securite,
    ): Response {
        $soiMeme = $compte === $administrateur;
        $fiche = FicheUtilisateur::depuis($compte);
        $formulaire = $this->createForm(UtilisateurType::class, $fiche, [
            'soi_meme' => $soiMeme,
            'etablissement_actuel' => $compte->getEtablissement(),
        ])->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $email = $compte->getEmail();
            try {
                $demande = $this->gestion->modifier($compte, $fiche, $administrateur);
            } catch (ModificationDeSoiException) {
                throw $this->createAccessDeniedException('Un administrateur ne se retire pas son rôle et ne se désactive pas.');
            }
            if ($soiMeme && $email !== $compte->getEmail()) {
                // L'identifiant de sa propre session a changé : elle est recréée pour rester ouverte.
                $securite->login($compte, 'form_login', 'principal');
            }

            $this->addFlash('ok', $this->traducteur->trans('utilisateur.enregistre', ['%nom%' => $compte->getNomComplet()]));
            if (null !== $demande) {
                $this->addFlash('ok', $this->traducteur->trans('utilisateur.demande_acceptee', ['%etablissement%' => $demande->getEtablissement()->getLibelle()]));
            }

            return $this->redirectToRoute('gestion_utilisateur', ['id' => $compte->getId()]);
        }

        return $this->render('gestion/utilisateur/fiche.html.twig', [
            'compte' => $compte,
            'formulaire' => $formulaire,
            'soiMeme' => $soiMeme,
            'demande' => $demandes->trouverDerniere($compte),
        ]);
    }

    #[Route('/gestion/utilisateurs/{id<\d+>}/supprimer', name: 'gestion_utilisateur_supprimer', methods: ['POST'])]
    public function supprimer(#[MapEntity(id: 'id')] Utilisateur $compte, #[CurrentUser] Utilisateur $administrateur, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $nom = $compte->getNomComplet();
        try {
            $this->gestion->supprimer($compte, $administrateur);
        } catch (ModificationDeSoiException) {
            throw $this->createAccessDeniedException('Un administrateur supprime son compte depuis « Mon compte ».');
        } catch (DernierAdministrateurException) {
            $this->addFlash('err', 'utilisateur.suppression.dernier_administrateur');

            return $this->redirectToRoute('gestion_utilisateur', ['id' => $compte->getId()]);
        }
        $this->addFlash('ok', $this->traducteur->trans('utilisateur.suppression.faite', ['%nom%' => $nom]));

        return $this->redirectToRoute('gestion_utilisateurs');
    }
}
