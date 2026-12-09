<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Etablissement;
use App\Entity\Utilisateur;
use App\Exception\DemandeEnAttenteException;
use App\Exception\DernierAdministrateurException;
use App\Form\Donnees\Profil;
use App\Form\ModificationMotDePasseType;
use App\Form\NouvelleDemandeType;
use App\Form\ProfilType;
use App\Form\SuppressionCompteType;
use App\Repository\DemandeClientRepository;
use App\Security\EssaisMotDePasse;
use App\Security\Voter\RepasVoter;
use App\Service\DemandesClient;
use App\Service\MonCompte;
use App\Service\SuppressionCompte;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Mon compte » (F2.1, complété en F2.7), ouvert à tout utilisateur connecté (security.yaml) : identité et préférences,
 * état de la demande client et nouvelle demande, mot de passe, suppression du compte.
 *
 * Chaque formulaire est envoyé à sa propre adresse ; une saisie invalide réaffiche la page avec ses erreurs (422).
 * Le mot de passe actuel, demandé pour changer d'adresse, de mot de passe ou supprimer le compte, est limité à 5 erreurs
 * par minute (EssaisMotDePasse).
 */
final class CompteController extends AbstractController
{
    private const string SESSION_AUTHENTIFICATEUR = 'form_login';
    private const string SESSION_PARE_FEU = 'principal';

    public function __construct(
        private readonly MonCompte $monCompte,
        private readonly SuppressionCompte $suppressionCompte,
        private readonly DemandeClientRepository $demandes,
        private readonly EssaisMotDePasse $essais,
        private readonly Security $securite,
        private readonly TranslatorInterface $traducteur,
    ) {
    }

    #[Route('/mon-compte', name: 'compte', methods: ['GET'])]
    public function compte(#[CurrentUser] Utilisateur $utilisateur): Response
    {
        return $this->page($utilisateur);
    }

    #[Route('/mon-compte/profil', name: 'compte_profil', methods: ['POST'])]
    public function profil(#[CurrentUser] Utilisateur $utilisateur, Request $request): Response
    {
        $profil = Profil::depuis($utilisateur);
        $formulaire = $this->formulaireProfil($utilisateur, $profil)->handleRequest($request);
        $emailModifie = $profil->isEmailModifie();

        if (!$this->estAccepte($formulaire, 'motDePasseActuel', $utilisateur, $emailModifie)) {
            return $this->page($utilisateur, ['profil' => $formulaire]);
        }

        $this->monCompte->modifierProfil($utilisateur, $profil);
        if ($emailModifie) {
            // L'identifiant a changé : la session est recréée pour rester ouverte (les autres sessions sont fermées).
            $this->securite->login($utilisateur, self::SESSION_AUTHENTIFICATEUR, self::SESSION_PARE_FEU);
        }
        $this->addFlash('ok', 'compte.profil.enregistre');

        return $this->redirectToRoute('compte');
    }

    #[Route('/mon-compte/mot-de-passe', name: 'compte_mot_de_passe', methods: ['POST'])]
    public function motDePasse(#[CurrentUser] Utilisateur $utilisateur, Request $request): Response
    {
        $formulaire = $this->formulaireMotDePasse()->handleRequest($request);

        if (!$this->estAccepte($formulaire, ModificationMotDePasseType::MOT_DE_PASSE_ACTUEL, $utilisateur)) {
            return $this->page($utilisateur, ['motDePasse' => $formulaire]);
        }

        /** @var string $motDePasse */
        $motDePasse = $formulaire->get(ModificationMotDePasseType::MOT_DE_PASSE)->getData();
        $this->monCompte->changerMotDePasse($utilisateur, $motDePasse);
        // Le mot de passe a changé : la session est recréée pour rester ouverte (les autres sessions sont fermées).
        $this->securite->login($utilisateur, self::SESSION_AUTHENTIFICATEUR, self::SESSION_PARE_FEU);
        $this->addFlash('ok', 'compte.mot_de_passe.modifie');

        return $this->redirectToRoute('compte');
    }

    #[Route('/mon-compte/demande', name: 'compte_demande', methods: ['POST'])]
    public function demande(#[CurrentUser] Utilisateur $utilisateur, Request $request, DemandesClient $demandesClient): Response
    {
        if (!$this->peutDemander($utilisateur)) {
            throw $this->createAccessDeniedException('Accès aux menus déjà ouvert ou demande déjà en attente.');
        }

        $formulaire = $this->formulaireDemande()->handleRequest($request);
        if (!$formulaire->isSubmitted() || !$formulaire->isValid()) {
            return $this->page($utilisateur, ['nouvelleDemande' => $formulaire]);
        }

        /** @var Etablissement $etablissement */
        $etablissement = $formulaire->get(NouvelleDemandeType::ETABLISSEMENT)->getData();
        try {
            $demandesClient->deposer($utilisateur, $etablissement);
            $this->addFlash('ok', $this->traducteur->trans('compte.demande.envoyee', ['%etablissement%' => $etablissement->getLibelle()]));
        } catch (DemandeEnAttenteException) {
            $this->addFlash('err', 'compte.demande.deja_en_attente');
        }

        return $this->redirectToRoute('compte');
    }

    #[Route('/mon-compte/suppression', name: 'compte_suppression', methods: ['POST'])]
    public function suppression(#[CurrentUser] Utilisateur $utilisateur, Request $request): Response
    {
        $formulaire = $this->formulaireSuppression()->handleRequest($request);

        if (!$this->estAccepte($formulaire, SuppressionCompteType::MOT_DE_PASSE_ACTUEL, $utilisateur)) {
            return $this->page($utilisateur, ['suppression' => $formulaire]);
        }

        try {
            $this->suppressionCompte->supprimer($utilisateur);
        } catch (DernierAdministrateurException) {
            $this->addFlash('err', 'compte.suppression.dernier_administrateur');

            return $this->redirectToRoute('compte');
        }

        // Déconnexion sans jeton de déconnexion : le formulaire, protégé par son propre jeton, vient d'être validé.
        $this->securite->logout(false);
        $this->addFlash('ok', 'compte.suppression.faite');

        return $this->redirectToRoute('connexion');
    }

    /**
     * Rend la page avec tous ses formulaires ; ceux passés en paramètre (soumis et invalides) remplacent les
     * formulaires vierges et la page est alors rendue avec le code 422.
     *
     * @param array<string, FormInterface<mixed>> $formulaires
     */
    private function page(Utilisateur $utilisateur, array $formulaires = []): Response
    {
        $formulaires += [
            'profil' => $this->formulaireProfil($utilisateur, Profil::depuis($utilisateur)),
            'motDePasse' => $this->formulaireMotDePasse(),
            'suppression' => $this->formulaireSuppression(),
        ];
        if ($this->peutDemander($utilisateur)) {
            $formulaires += ['nouvelleDemande' => $this->formulaireDemande()];
        }

        // Formulaires au premier niveau : render() en fait des vues et répond 422 si l'un est soumis et invalide.
        return $this->render('compte/compte.html.twig', [
            'utilisateur' => $utilisateur,
            'demande' => $this->demandes->trouverDerniere($utilisateur),
            'peutSupprimer' => $this->suppressionCompte->peutSupprimer($utilisateur),
            ...$formulaires,
        ]);
    }

    /**
     * Le formulaire est-il soumis, valide, et son mot de passe actuel accepté ? Quand le mot de passe est exigé, les
     * essais épuisés le font refuser quel qu'il soit (sans dire s'il était juste), une erreur sur le mot de passe compte un essai, et un succès
     * remet le compteur à zéro.
     *
     * @param FormInterface<mixed> $formulaire
     */
    private function estAccepte(FormInterface $formulaire, string $champMotDePasse, Utilisateur $utilisateur, bool $motDePasseExige = true): bool
    {
        if (!$formulaire->isSubmitted()) {
            return false;
        }
        if (!$motDePasseExige) {
            return $formulaire->isValid();
        }

        $champ = $formulaire->get($champMotDePasse);
        if ($this->essais->sontEpuises($utilisateur)) {
            $champ->addError(new FormError($this->traducteur->trans('compte.essais_epuises')));

            return false;
        }
        if ($formulaire->isValid()) {
            $this->essais->effacer($utilisateur);

            return true;
        }
        if ('' !== (string) $champ->getData() && $champ->getErrors()->count() > 0) {
            $this->essais->compterEchec($utilisateur);
        }

        return false;
    }

    /** Une nouvelle demande est possible sans accès aux menus et sans demande déjà en attente (RG-14). */
    private function peutDemander(Utilisateur $utilisateur): bool
    {
        return !$this->isGranted(RepasVoter::CONSULTER) && null === $this->demandes->trouverEnAttente($utilisateur);
    }

    /** @return FormInterface<Profil> */
    private function formulaireProfil(Utilisateur $utilisateur, Profil $profil): FormInterface
    {
        return $this->createForm(ProfilType::class, $profil, [
            'action' => $this->generateUrl('compte_profil'),
            'types_notification' => $utilisateur->getTypesNotificationRecevables(),
        ]);
    }

    /** @return FormInterface<mixed> */
    private function formulaireMotDePasse(): FormInterface
    {
        return $this->createForm(ModificationMotDePasseType::class, null, ['action' => $this->generateUrl('compte_mot_de_passe')]);
    }

    /** @return FormInterface<mixed> */
    private function formulaireDemande(): FormInterface
    {
        return $this->createForm(NouvelleDemandeType::class, null, ['action' => $this->generateUrl('compte_demande')]);
    }

    /** @return FormInterface<mixed> */
    private function formulaireSuppression(): FormInterface
    {
        return $this->createForm(SuppressionCompteType::class, null, ['action' => $this->generateUrl('compte_suppression')]);
    }
}
