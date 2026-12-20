<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\CategoriePlat;
use App\Entity\Plat;
use App\Entity\PlatRepas;
use App\Entity\Repas;
use App\Exception\DepublicationNonConfirmeeException;
use App\Exception\DuplicationImpossibleException;
use App\Exception\PlatNonProposableException;
use App\Exception\PlatNonRetirableException;
use App\Exception\RepasNonModifiableException;
use App\Exception\RepasNonPubliableException;
use App\Exception\RepasNonSupprimableException;
use App\Form\DateLimiteType;
use App\Form\Donnees\SaisieDateLimite;
use App\Form\Donnees\SaisieDuplicationRepas;
use App\Form\Donnees\SaisieRepas;
use App\Form\DuplicationRepasType;
use App\Form\RepasType;
use App\Kernel;
use App\Repository\EtablissementRepository;
use App\Repository\PeriodeRepository;
use App\Repository\PlatRepository;
use App\Repository\RepasRepository;
use App\Security\Voter\GestionVoter;
use App\Service\DuplicationRepas;
use App\Service\GestionRepas;
use App\Service\MessagesDuplication;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Repas (F3.5), réservés aux administrateurs : création (date, période, établissements ; pré-remplie depuis le planning,
 * F3.8), fiche de composition (plats proposés par catégorie, ordre, plat du jour, suggestion du chef, date limite) ;
 * publication et dépublication d'un repas, publication d'une semaine (F3.6) ; modification de la date, de la période
 * et des établissements, suppression, retrait d'un plat gardé par RG-13 (F3.7) ; duplication (F3.8, RG-12).
 *
 * Chaque action de la fiche est un petit formulaire POST qui revient à la fiche : Turbo la rafraîchit en place
 * (morphing, défilement conservé), sans ancre ni JavaScript propre.
 */
#[IsGranted(GestionVoter::CATALOGUE)]
final class RepasController extends AbstractController
{
    public const int PROPOSABLES_AFFICHES = 8;
    public const string JETON_CSRF = 'repas';

    /** Actions sur un plat proposé (boutons de la fiche). */
    private const string ACTIONS = 'retirer|monter|descendre|plat-du-jour|suggestion';

    public function __construct(
        private readonly GestionRepas $gestion,
        private readonly RepasRepository $repas,
        private readonly TranslatorInterface $traducteur,
        private readonly ClockInterface $horloge,
    ) {
    }

    /** F3.8 : la liste des repas à venir (F3.5) est remplacée par le planning (décision de F3.8). */
    #[Route('/gestion/repas', name: 'gestion_repas_liste', methods: ['GET'])]
    public function liste(): Response
    {
        return $this->redirectToRoute('gestion_planning', status: Response::HTTP_MOVED_PERMANENTLY);
    }

    /**
     * Création (F3.5), pré-remplie depuis une case du planning (F3.8) : paramètres date (AAAA-MM-JJ), periode et
     * etablissement, ignorés s'ils sont invalides ; périodes et établissements actifs seulement (RG-19).
     */
    #[Route('/gestion/repas/nouveau', name: 'gestion_repas_creer', methods: ['GET', 'POST'])]
    public function creer(
        Request $request,
        EtablissementRepository $etablissements,
        PeriodeRepository $periodes,
        #[MapQueryParameter] ?string $date = null,
        #[MapQueryParameter] ?int $periode = null,
        #[MapQueryParameter] ?int $etablissement = null,
    ): Response {
        $saisie = new SaisieRepas();
        $jour = null === $date ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (false !== $jour && $jour->format('Y-m-d') === $date) {
            $saisie->date = $jour;
        }
        $choisie = null === $periode ? null : $periodes->find($periode);
        if (true === $choisie?->isActif()) {
            $saisie->periode = $choisie;
        }
        $servi = null === $etablissement ? null : $etablissements->find($etablissement);
        if (true === $servi?->isActif()) {
            $saisie->etablissements = [$servi];
        } else {
            // Un seul établissement actif : il est coché d'office.
            $actifs = $etablissements->requeteActifs()->setMaxResults(2)->getQuery()->getResult();
            if (1 === \count($actifs)) {
                $saisie->etablissements = $actifs;
            }
        }

        $formulaire = $this->createForm(RepasType::class, $saisie)->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $repas = $this->gestion->creer($saisie);
            $this->addFlash('ok', $this->traducteur->trans('repas.cree', ['%count%' => $repas->getPlatsProposes()->count()]));

            return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
        }

        return $this->render('gestion/repas/nouveau.html.twig', ['formulaire' => $formulaire]);
    }

    #[Route('/gestion/repas/{id<\d+>}', name: 'gestion_repas', methods: ['GET'])]
    public function fiche(int $id): Response
    {
        $repas = $this->charger($id);

        return $this->afficherFiche($repas, $this->formulaireDateLimite($repas));
    }

    /**
     * F3.7 : date, période et établissements d'un repas (D-6). Un repas passé n'est plus modifiable : retour à la fiche
     * avec un message. Les refus du service (commandes validées) sont affichés en tête du formulaire.
     */
    #[Route('/gestion/repas/{id<\d+>}/modifier', name: 'gestion_repas_modifier', methods: ['GET', 'POST'])]
    public function modifier(#[MapEntity(id: 'id')] Repas $repas, Request $request): Response
    {
        if ($repas->isPasse($this->horloge->now())) {
            $this->addFlash('err', $this->traducteur->trans('repas.modification.passe'));

            return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
        }

        $saisie = SaisieRepas::depuisRepas($repas);
        $formulaire = $this->createForm(RepasType::class, $saisie, ['csrf_token_id' => 'repas_modifier'])->handleRequest($request);
        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            try {
                $this->gestion->modifier($repas, $saisie);
                $this->addFlash('ok', $this->traducteur->trans('repas.modification.enregistree'));

                return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
            } catch (RepasNonModifiableException $refus) {
                $formulaire->addError(new FormError($this->traducteur->trans($refus->cleMessage, $refus->parametres)));
            }
        }

        return $this->render('gestion/repas/modifier.html.twig', [
            'repas' => $repas,
            'formulaire' => $formulaire,
            'validees' => $this->gestion->compterCommandes($repas)['validees'],
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** F3.7 : suppression d'un repas sans commande validée (RG-13), confirmée par le dialogue de la fiche. */
    #[Route('/gestion/repas/{id<\d+>}/supprimer', name: 'gestion_repas_supprimer', methods: ['POST'])]
    public function supprimer(#[MapEntity(id: 'id')] Repas $repas, Request $request): Response
    {
        $this->verifierJeton($request);
        $semaine = self::semaineDuRepas($repas);
        try {
            $this->gestion->supprimer($repas);
        } catch (RepasNonSupprimableException $refus) {
            $this->addFlash('err', $this->traducteur->trans('repas.suppression.refusee', ['%count%' => $refus->validees]));

            return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
        }
        $this->addFlash('ok', $this->traducteur->trans('repas.suppression.supprime'));

        return $this->redirectToRoute('gestion_planning_semaine', $semaine);
    }

    /**
     * F3.8 : copie du repas vers une date et une période (RG-12), depuis le panneau « Dupliquer » de la fiche ; revient à
     * la fiche de la copie. Saisie invalide ou refus (établissement déjà servi…) : fiche réaffichée en 422.
     */
    #[Route('/gestion/repas/{id<\d+>}/dupliquer', name: 'gestion_repas_dupliquer', methods: ['POST'])]
    public function dupliquer(int $id, Request $request, DuplicationRepas $duplication, MessagesDuplication $messages): Response
    {
        $repas = $this->charger($id);
        $saisie = new SaisieDuplicationRepas();
        $formulaire = $this->formulaireDuplication($repas, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid() && null !== $saisie->date && null !== $saisie->periode) {
            try {
                $bilan = $duplication->dupliquer($repas, $saisie->date, $saisie->periode);
                $this->addFlash('ok', $this->traducteur->trans('repas.duplication.cree'));
                foreach ($messages->avertissements($bilan) as $avertissement) {
                    $this->addFlash('info', $avertissement);
                }

                return $this->redirectToRoute('gestion_repas', ['id' => $bilan->copies[0]->getId()]);
            } catch (DuplicationImpossibleException $refus) {
                $formulaire->addError(new FormError($this->traducteur->trans($refus->cleMessage, $refus->parametres)));
            }
        }

        return $this->afficherFiche($repas, $this->formulaireDateLimite($repas), Response::HTTP_UNPROCESSABLE_ENTITY, $formulaire);
    }

    /**
     * Semaine ISO d'un repas, pour revenir au planning (F3.8).
     *
     * @return array{annee: int, semaine: int}
     */
    public static function semaineDuRepas(Repas $repas): array
    {
        $date = $repas->getDate() ?? throw new \LogicException('Repas sans date.');

        return ['annee' => (int) $date->format('o'), 'semaine' => (int) $date->format('W')];
    }

    #[Route('/gestion/repas/{id<\d+>}/date-limite', name: 'gestion_repas_date_limite', methods: ['POST'])]
    public function modifierDateLimite(int $id, Request $request): Response
    {
        $repas = $this->charger($id);
        $saisie = new SaisieDateLimite($repas);
        $formulaire = $this->formulaireDateLimite($repas, $saisie)->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid() && null !== $saisie->dateLimite) {
            $this->gestion->modifierDateLimite($repas, $saisie->dateLimite);
            $this->addFlash('ok', $this->traducteur->trans('repas.date_limite.enregistree'));

            return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
        }

        return $this->afficherFiche($repas, $formulaire, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/gestion/repas/{id<\d+>}/date-limite/recalculer', name: 'gestion_repas_date_limite_recalculer', methods: ['POST'])]
    public function recalculerDateLimite(#[MapEntity(id: 'id')] Repas $repas, Request $request): Response
    {
        $this->verifierJeton($request);
        $this->gestion->recalculerDateLimite($repas);
        $this->addFlash('ok', $this->traducteur->trans('repas.date_limite.recalculee'));

        return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
    }

    #[Route('/gestion/repas/{id<\d+>}/publier', name: 'gestion_repas_publier', methods: ['POST'])]
    public function publier(#[MapEntity(id: 'id')] Repas $repas, Request $request): Response
    {
        $this->verifierJeton($request);
        try {
            $this->gestion->publier($repas);
            $this->addFlash('ok', $this->traducteur->trans('repas.publication.publiee'));
        } catch (RepasNonPubliableException) {
            $this->addFlash('err', $this->traducteur->trans('repas.publication.sans_plat'));
        }

        return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
    }

    /** Dépublication (F3.6) : confirmée par le champ « confirmation » du dialogue quand le repas a des commandes. */
    #[Route('/gestion/repas/{id<\d+>}/depublier', name: 'gestion_repas_depublier', methods: ['POST'])]
    public function depublier(#[MapEntity(id: 'id')] Repas $repas, Request $request): Response
    {
        $this->verifierJeton($request);
        try {
            $this->gestion->depublier($repas, '1' === $request->getPayload()->getString('confirmation'));
            $this->addFlash('ok', $this->traducteur->trans('repas.publication.depubliee'));
        } catch (DepublicationNonConfirmeeException $refus) {
            $this->addFlash('err', $this->traducteur->trans('repas.publication.confirmation_requise', ['%count%' => $refus->commandes]));
        }

        return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
    }

    /** « Publier la semaine » (F3.6) depuis le planning (F3.8) : semaine ISO (lundi au dimanche) ; revient au planning. */
    #[Route('/gestion/repas/semaine/{annee<\d{4}>}-S{semaine<\d{1,2}>}/publier', name: 'gestion_repas_publier_semaine', methods: ['POST'])]
    public function publierSemaine(int $annee, int $semaine, Request $request): Response
    {
        $this->verifierJeton($request);
        $lundi = new \DateTimeImmutable('today', new \DateTimeZone(Kernel::FUSEAU))->setISODate($annee, $semaine);
        if ($lundi->format('o-W') !== \sprintf('%d-%02d', $annee, $semaine)) {
            throw $this->createNotFoundException('Semaine inexistante.');
        }

        $bilan = $this->gestion->publierSemaine($lundi);
        $this->addFlash('ok', $this->traducteur->trans('repas.publication.semaine_publiee', [
            '%count%' => \count($bilan->publies),
            '%semaine%' => $lundi->format('d/m/Y'),
        ]));
        if ([] !== $bilan->sansPlat) {
            $this->addFlash('err', $this->traducteur->trans('repas.publication.semaine_sans_plat', [
                '%count%' => \count($bilan->sansPlat),
                '%repas%' => implode(', ', array_map(static fn (Repas $repas): string => ($repas->getDate()?->format('d/m') ?? '').' '.$repas->getPeriode()?->getLibelle(), $bilan->sansPlat)),
            ]));
        }

        return $this->redirectToRoute('gestion_planning_semaine', ['annee' => $annee, 'semaine' => $semaine]);
    }

    /**
     * Plats à proposer dans une catégorie (champ « Ajouter un plat… » de la fiche) : chargés dans le cadre Turbo de la
     * catégorie, ou en page entière sans JavaScript.
     */
    #[Route('/gestion/repas/{id<\d+>}/proposables/{categorie<\d+>}', name: 'gestion_repas_proposables', methods: ['GET'])]
    public function proposables(
        #[MapEntity(id: 'id')] Repas $repas,
        #[MapEntity(id: 'categorie')] CategoriePlat $categorie,
        PlatRepository $plats,
        #[MapQueryParameter] string $q = '',
    ): Response {
        if (!$categorie->isActif()) {
            throw $this->createNotFoundException('Catégorie désactivée (RG-19).');
        }

        return $this->render('gestion/repas/proposables.html.twig', [
            'repas' => $repas,
            'categorie' => $categorie,
            'recherche' => trim($q),
            'plats' => $plats->rechercherProposables($repas, $categorie, $q, self::PROPOSABLES_AFFICHES),
        ]);
    }

    #[Route('/gestion/repas/{id<\d+>}/plats', name: 'gestion_repas_proposer', methods: ['POST'])]
    public function proposer(int $id, Request $request, PlatRepository $plats): Response
    {
        $this->verifierJeton($request);
        $repas = $this->charger($id);
        $identifiant = $request->getPayload()->getString('plat');
        $plat = ctype_digit($identifiant) ? $plats->find((int) $identifiant) : null;
        if (!$plat instanceof Plat) {
            throw $this->createNotFoundException('Plat inconnu.');
        }

        try {
            $this->gestion->proposer($repas, $plat);
            $this->addFlash('ok', $this->traducteur->trans('repas.composition.ajoute', ['%libelle%' => $plat->getLibelle()]));
        } catch (PlatNonProposableException $refus) {
            $this->addFlash('err', $this->traducteur->trans($refus->cleMessage, ['%libelle%' => $plat->getLibelle()]));
        }

        return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
    }

    #[Route('/gestion/repas/{id<\d+>}/plats/{proposition<\d+>}/{action}', name: 'gestion_repas_plat', requirements: ['action' => self::ACTIONS], methods: ['POST'])]
    public function agirSurPlat(
        int $id,
        #[MapEntity(id: 'proposition')] PlatRepas $platPropose,
        string $action,
        Request $request,
    ): Response {
        $this->verifierJeton($request);
        $repas = $this->charger($id);
        if ($platPropose->getRepas() !== $repas) {
            throw $this->createNotFoundException('Ce plat n\'est pas proposé dans ce repas.');
        }

        try {
            match ($action) {
                'retirer' => $this->gestion->retirer($repas, $platPropose),
                'monter', 'descendre' => $this->gestion->deplacer($repas, $platPropose, 'monter' === $action),
                'plat-du-jour' => $this->gestion->basculerPlatDuJour($repas, $platPropose),
                default => $this->gestion->basculerSuggestion($repas, $platPropose),
            };
        } catch (PlatNonRetirableException $refus) {
            $this->addFlash('err', $this->traducteur->trans('repas.composition.non_retirable', [
                '%libelle%' => $platPropose->getPlat()->getLibelle(),
                '%count%' => $refus->validees,
            ]));

            return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
        }
        $cle = match ($action) {
            'retirer' => 'repas.composition.retire',
            'monter', 'descendre' => 'repas.composition.deplace',
            'plat-du-jour' => $platPropose->isPlatDuJour() ? 'repas.composition.plat_du_jour' : 'repas.composition.plus_de_plat_du_jour',
            default => $platPropose->isSuggestionChef() ? 'repas.composition.suggere' : 'repas.composition.plus_suggere',
        };
        $this->addFlash('ok', $this->traducteur->trans($cle, ['%libelle%' => $platPropose->getPlat()->getLibelle()]));

        return $this->redirectToRoute('gestion_repas', ['id' => $repas->getId()]);
    }

    /** Repas de la fiche, chargé avec sa composition (RepasRepository::trouverFiche(), sans N+1). */
    private function charger(int $id): Repas
    {
        return $this->repas->trouverFiche($id) ?? throw $this->createNotFoundException('Repas inconnu.');
    }

    private function verifierJeton(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    /** @return FormInterface<SaisieDateLimite> */
    private function formulaireDateLimite(Repas $repas, ?SaisieDateLimite $saisie = null): FormInterface
    {
        return $this->createForm(DateLimiteType::class, $saisie ?? new SaisieDateLimite($repas), [
            'action' => $this->generateUrl('gestion_repas_date_limite', ['id' => $repas->getId()]),
        ]);
    }

    /** @return FormInterface<SaisieDuplicationRepas> */
    private function formulaireDuplication(Repas $repas, ?SaisieDuplicationRepas $saisie = null): FormInterface
    {
        return $this->createForm(DuplicationRepasType::class, $saisie ?? SaisieDuplicationRepas::depuisRepas($repas), [
            'action' => $this->generateUrl('gestion_repas_dupliquer', ['id' => $repas->getId()]),
        ]);
    }

    /**
     * @param FormInterface<SaisieDateLimite>            $dateLimite
     * @param FormInterface<SaisieDuplicationRepas>|null $duplication
     */
    private function afficherFiche(Repas $repas, FormInterface $dateLimite, int $statut = Response::HTTP_OK, ?FormInterface $duplication = null): Response
    {
        return $this->render('gestion/repas/fiche.html.twig', [
            'repas' => $repas,
            'semaine' => self::semaineDuRepas($repas),
            'composition' => $this->gestion->composition($repas),
            'dateLimite' => $dateLimite,
            'duplication' => $duplication ?? $this->formulaireDuplication($repas),
            'calculee' => $this->gestion->dateLimiteCalculee($repas),
            'commandes' => $this->gestion->compterCommandes($repas),
            'clos' => $repas->isDateLimiteAtteinte($this->horloge->now()),
            'passe' => $repas->isPasse($this->horloge->now()),
            'platsChoisis' => $this->gestion->platsChoisisDansDesCommandesValidees($repas),
        ], new Response(status: $statut));
    }
}
