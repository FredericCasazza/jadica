<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CategoriePlat;
use App\Entity\Commande;
use App\Entity\Periode;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use App\Exception\CompositionInvalideException;
use App\Exception\LimiteCategorieAtteinteException;
use App\Form\RemarqueType;
use App\Kernel;
use App\Repository\CommandeRepository;
use App\Security\Voter\CommandeVoter;
use App\Security\Voter\RepasVoter;
use App\Service\CompositionRepas;
use App\Service\ReservationRepas;
use App\Service\SemaineIso;
use App\Service\VerificateurComposition;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Composition d'un repas par le client (F4.3, maquette #client-jour) : page d'un jour et d'une période, puis chaque
 * action (choisir ou retirer un plat, retirer une catégorie, suggestion du chef, remarque) en petit formulaire POST qui
 * revient à la page : Turbo la rafraîchit en place (morphing, défilement conservé), sans rechargement.
 *
 * Droits : client validé pour la page (RepasVoter::CONSULTER) ; pour créer ou reprendre une commande, le repas doit être
 * réservable (RepasVoter::RESERVER : RG-3, D-2, date limite) ; pour la modifier, CommandeVoter::MODIFIER (RG-9, RG-10,
 * D-1). Un refus donne 403 ; un plat ou une catégorie qui n'est pas proposé dans le repas, 404 (D-2).
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class CompositionController extends AbstractController
{
    public const string JETON_CSRF = 'composition';

    public function __construct(
        private readonly CompositionRepas $composition,
        private readonly ReservationRepas $reservation,
        private readonly CommandeRepository $commandes,
        private readonly TranslatorInterface $traducteur,
        private readonly ClockInterface $horloge,
        private readonly FormFactoryInterface $formulaires,
    ) {
    }

    /**
     * Le jour est au format AAAA-MM-JJ, la période active (sinon 404) ; un jour d'une semaine passée renvoie aux menus de
     * la semaine en cours (RG-4, comme les menus).
     */
    #[Route('/menus/{date<\d{4}-\d{2}-\d{2}>}/{periode<\d+>}', name: 'client_composition', methods: ['GET'])]
    public function afficher(#[CurrentUser] Utilisateur $utilisateur, string $date, #[MapEntity(id: 'periode')] Periode $periode): Response
    {
        $jour = $this->jour($date, $periode);
        if (SemaineIso::ecart($jour, $this->horloge->now()) < 0) {
            return $this->redirectToRoute('client_menus', ['periode' => $periode->getId()]);
        }

        return $this->afficherPage($utilisateur, $jour, $periode);
    }

    #[Route('/menus/repas/{id<\d+>}/plats/{proposition<\d+>}/choisir', name: 'client_composition_choisir', methods: ['POST'])]
    public function choisir(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapEntity(id: 'id')] Repas $repas,
        #[MapEntity(id: 'proposition')] PlatRepas $platPropose,
        Request $request,
    ): Response {
        $this->verifierJeton($request);
        $this->verifierPropose($repas, $platPropose);
        $this->autoriser($utilisateur, $repas);

        try {
            $this->reservation->choisir($utilisateur, $platPropose);
        } catch (LimiteCategorieAtteinteException $refus) {
            $this->addFlash('err', $this->traducteur->trans('composition.limite_atteinte', [
                '%categorie%' => $refus->categorie->getLibelle(),
                '%count%' => $refus->categorie->getLimiteChoix(),
            ]));
        } catch (CompositionInvalideException $refus) {
            $this->signalerRefus($refus);
        }

        return $this->revenir($repas);
    }

    #[Route('/menus/repas/{id<\d+>}/plats/{proposition<\d+>}/retirer', name: 'client_composition_retirer', methods: ['POST'])]
    public function retirer(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapEntity(id: 'id')] Repas $repas,
        #[MapEntity(id: 'proposition')] PlatRepas $platPropose,
        Request $request,
    ): Response {
        $this->verifierJeton($request);
        $this->verifierPropose($repas, $platPropose);
        $this->autoriser($utilisateur, $repas);

        try {
            $this->reservation->retirer($utilisateur, $platPropose);
        } catch (CompositionInvalideException $refus) {
            $this->signalerRefus($refus);
        }

        return $this->revenir($repas);
    }

    #[Route('/menus/repas/{id<\d+>}/categories/{categorie<\d+>}/retirer', name: 'client_composition_retirer_categorie', methods: ['POST'])]
    public function retirerCategorie(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapEntity(id: 'id')] Repas $repas,
        #[MapEntity(id: 'categorie')] CategoriePlat $categorie,
        Request $request,
    ): Response {
        $this->verifierJeton($request);
        if (!$categorie->isActif() || [] === $repas->getPlatsProposesDeCategorie($categorie)) {
            throw $this->createNotFoundException('Catégorie absente de ce repas.');
        }
        $this->autoriser($utilisateur, $repas);

        try {
            $this->reservation->retirerCategorie($utilisateur, $repas, $categorie);
        } catch (CompositionInvalideException $refus) {
            $this->signalerRefus($refus);
        }

        return $this->revenir($repas);
    }

    #[Route('/menus/repas/{id<\d+>}/suggestion', name: 'client_composition_suggestion', methods: ['POST'])]
    public function appliquerSuggestion(#[CurrentUser] Utilisateur $utilisateur, #[MapEntity(id: 'id')] Repas $repas, Request $request): Response
    {
        $this->verifierJeton($request);
        $this->autoriser($utilisateur, $repas);

        try {
            $ecartes = $this->reservation->appliquerSuggestion($utilisateur, $repas);
            $this->addFlash('info', [] === $ecartes
                ? $this->traducteur->trans('composition.suggestion.appliquee')
                : $this->traducteur->trans('composition.suggestion.appliquee_sans', [
                    '%count%' => \count($ecartes),
                    '%plats%' => implode(', ', array_map(static fn (PlatRepas $p): string => $p->getPlat()->getLibelle(), $ecartes)),
                ]));
        } catch (CompositionInvalideException $refus) {
            $this->signalerRefus($refus);
        }

        return $this->revenir($repas);
    }

    /**
     * « Ajouter au panier » (brouillon) ou « Enregistrer les modifications » (commande validée) : enregistre la
     * remarque ; un brouillon renvoie au panier (décision de F4.4), une commande validée aux menus de la semaine du repas.
     */
    #[Route('/menus/repas/{id<\d+>}/remarque', name: 'client_composition_remarque', methods: ['POST'])]
    public function enregistrerRemarque(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapEntity(id: 'id')] Repas $repas,
        Request $request,
        VerificateurComposition $verificateur,
    ): Response {
        $this->autoriser($utilisateur, $repas);
        $formulaire = $this->formulaireRemarque($repas)->handleRequest($request);
        if (!$formulaire->isSubmitted()) {
            return $this->revenir($repas);
        }
        if (!$formulaire->isValid()) {
            return $this->afficherPage($utilisateur, $this->dateDe($repas), $repas->getPeriode() ?? throw new \LogicException('Repas sans période.'), $formulaire, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            /** @var string|null $remarque */
            $remarque = $formulaire->get('remarque')->getData();
            $commande = $this->reservation->enregistrerRemarque($utilisateur, $repas, $remarque);
        } catch (CompositionInvalideException $refus) {
            $this->signalerRefus($refus);

            return $this->revenir($repas);
        }

        if (StatutCommande::Validee === $commande->getStatut()) {
            $this->addFlash('ok', $this->traducteur->trans('composition.enregistree'));
        } else {
            $manquements = $verificateur->verifier($commande);
            $this->addFlash('ok', $this->traducteur->trans('composition.ajoutee'));
            if ([] !== $manquements) {
                $this->addFlash('info', $this->traducteur->trans('composition.a_completer', [
                    '%manquements%' => implode(' ', array_map(fn (TranslatableMessage $m): string => $m->trans($this->traducteur), $manquements)),
                ]));
            }
        }

        return StatutCommande::Validee === $commande->getStatut()
            ? $this->redirectToRoute('client_menus_semaine', SemaineIso::parametres($this->dateDe($repas)) + ['periode' => $repas->getPeriode()?->getId()])
            : $this->redirectToRoute('client_panier');
    }

    /**
     * Créer ou reprendre la commande exige un repas réservable (RG-3) ; modifier une commande en cours, d'en être le
     * propriétaire avant la date limite (RG-9, RG-10). Sans commande à modifier, une action qui n'en crée pas laisse le
     * service répondre (aucun plat choisi). Un repas d'une période suspendue n'est pas montré au client (RG-19) : 404.
     */
    private function autoriser(Utilisateur $utilisateur, Repas $repas): void
    {
        if (true !== $repas->getPeriode()?->isActif()) {
            throw $this->createNotFoundException('Repas d\'une période suspendue.');
        }
        $commande = $this->commandes->trouverDeLUtilisateurPour($utilisateur, $repas);
        if (null === $commande || StatutCommande::Annulee === $commande->getStatut()) {
            $this->denyAccessUnlessGranted(RepasVoter::RESERVER, $repas);
        } else {
            $this->denyAccessUnlessGranted(CommandeVoter::MODIFIER, $commande);
        }
    }

    /** @param FormInterface<array{remarque: string|null}>|null $remarque formulaire déjà soumis, avec ses erreurs */
    private function afficherPage(Utilisateur $utilisateur, \DateTimeImmutable $jour, Periode $periode, ?FormInterface $remarque = null, int $statut = Response::HTTP_OK): Response
    {
        $page = $this->composition->construire($utilisateur, $jour, $periode);
        $repas = $page['repas'];

        return $this->render('menus/composition.html.twig', $page + [
            'modifiable' => null !== $repas && $this->estModifiable($repas, $page['commande']),
            'remarque' => null === $repas ? null : ($remarque ?? $this->formulaireRemarque($repas, $page['commande']))->createView(),
        ], new Response(status: $statut));
    }

    private function estModifiable(Repas $repas, ?Commande $commande): bool
    {
        return null === $commande ? $this->isGranted(RepasVoter::RESERVER, $repas) : $this->isGranted(CommandeVoter::MODIFIER, $commande);
    }

    /**
     * Nommé d'après le repas : le champ, gardé pendant les rafraîchissements (data-turbo-permanent), ne doit pas passer
     * d'un repas à l'autre en changeant de jour.
     *
     * @return FormInterface<array{remarque: string|null}>
     */
    private function formulaireRemarque(Repas $repas, ?Commande $commande = null): FormInterface
    {
        return $this->formulaires->createNamed('remarque_'.$repas->getId(), RemarqueType::class, ['remarque' => $commande?->getRemarque()], [
            'action' => $this->generateUrl('client_composition_remarque', ['id' => $repas->getId()]),
        ]);
    }

    private function jour(string $date, Periode $periode): \DateTimeImmutable
    {
        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(Kernel::FUSEAU));
        if (false === $jour || $jour->format('Y-m-d') !== $date || !$periode->isActif()) {
            throw $this->createNotFoundException('Jour ou période inexistants.');
        }

        return $jour;
    }

    private function dateDe(Repas $repas): \DateTimeImmutable
    {
        $date = $repas->getDate() ?? throw new \LogicException('Repas sans date.');

        return new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone(Kernel::FUSEAU));
    }

    /** D-2 : seul un plat proposé dans ce repas, d'une catégorie active (RG-19), peut être choisi ou retiré. */
    private function verifierPropose(Repas $repas, PlatRepas $platPropose): void
    {
        if ($platPropose->getRepas() !== $repas || true !== $platPropose->getPlat()->getCategorie()?->isActif()) {
            throw $this->createNotFoundException('Plat non proposé dans ce repas.');
        }
    }

    private function verifierJeton(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    private function signalerRefus(CompositionInvalideException $refus): void
    {
        $this->addFlash('err', implode(' ', array_map(fn (TranslatableMessage $m): string => $m->trans($this->traducteur), $refus->manquements)));
    }

    private function revenir(Repas $repas): Response
    {
        return $this->redirectToRoute('client_composition', [
            'date' => $this->dateDe($repas)->format('Y-m-d'),
            'periode' => $repas->getPeriode()?->getId(),
        ]);
    }
}
