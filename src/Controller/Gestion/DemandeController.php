<?php

declare(strict_types=1);

namespace App\Controller\Gestion;

use App\Entity\DemandeClient;
use App\Entity\Utilisateur;
use App\Exception\DemandeDejaTraiteeException;
use App\Exception\EtablissementInactifException;
use App\Form\RefusDemandeType;
use App\Repository\DemandeClientRepository;
use App\Security\Voter\GestionVoter;
use App\Service\DemandesClient;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traitement des demandes client (F2.6), réservé aux administrateurs : demandes en attente à accepter (RG-15) ou
 * refuser, et historique des demandes traitées.
 */
#[IsGranted(GestionVoter::UTILISATEURS)]
final class DemandeController extends AbstractController
{
    public const int PAR_PAGE = 20;
    private const string JETON_CSRF = 'demandes';

    public function __construct(
        private readonly DemandesClient $demandesClient,
        private readonly TranslatorInterface $traducteur,
        private readonly LoggerInterface $logger,
        private readonly FormFactoryInterface $formulaires,
    ) {
    }

    #[Route('/gestion/demandes', name: 'gestion_demandes', methods: ['GET'])]
    public function liste(DemandeClientRepository $depot, #[MapQueryParameter] int $page = 1): Response
    {
        $total = $depot->compterTraitees();
        $pages = max(1, (int) ceil($total / self::PAR_PAGE));
        $page = min(max(1, $page), $pages);
        $enAttente = $depot->trouverATraiter();

        return $this->render('gestion/demande/liste.html.twig', [
            'enAttente' => $enAttente,
            'refus' => array_map(fn (DemandeClient $demande) => $this->formulaireRefus($demande)->createView(), $enAttente),
            'traitees' => $depot->trouverTraitees(self::PAR_PAGE, ($page - 1) * self::PAR_PAGE),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }

    #[Route('/gestion/demandes/{id<\d+>}/accepter', name: 'gestion_demande_accepter', methods: ['POST'])]
    public function accepter(DemandeClient $demande, #[CurrentUser] Utilisateur $administrateur, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::JETON_CSRF, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $this->demandesClient->accepter($demande, $administrateur);
            $this->addFlash('ok', $this->message('demande.acceptee', $demande));
        } catch (DemandeDejaTraiteeException) {
            $this->addFlash('err', 'demande.deja_traitee');
        } catch (EtablissementInactifException $exception) {
            $this->addFlash('err', $this->traducteur->trans('demande.etablissement_inactif', ['%etablissement%' => $exception->libelle]));
        } catch (TransportExceptionInterface $exception) {
            $this->signalerEchecEnvoi($exception, 'demande.acceptee_sans_email', $demande);
        }

        return $this->redirectToRoute('gestion_demandes');
    }

    #[Route('/gestion/demandes/{id<\d+>}/refuser', name: 'gestion_demande_refuser', methods: ['POST'])]
    public function refuser(DemandeClient $demande, #[CurrentUser] Utilisateur $administrateur, Request $request): Response
    {
        $formulaire = $this->formulaireRefus($demande);
        $formulaire->handleRequest($request);

        if (!$formulaire->isSubmitted()) {
            throw $this->createAccessDeniedException('Formulaire de refus absent.');
        }
        if (!$formulaire->isValid()) {
            // La saisie est limitée dans la page : seul un envoi forgé ou un jeton expiré arrive ici.
            foreach ($formulaire->getErrors(true) as $erreur) {
                $this->addFlash('err', $erreur->getMessage());
            }

            return $this->redirectToRoute('gestion_demandes');
        }

        /** @var string|null $motif */
        $motif = $formulaire->get('motif')->getData();
        try {
            $this->demandesClient->refuser($demande, $administrateur, $motif);
            $this->addFlash('ok', $this->message('demande.refusee', $demande));
        } catch (DemandeDejaTraiteeException) {
            $this->addFlash('err', 'demande.deja_traitee');
        } catch (TransportExceptionInterface $exception) {
            $this->signalerEchecEnvoi($exception, 'demande.refusee_sans_email', $demande);
        }

        return $this->redirectToRoute('gestion_demandes');
    }

    /**
     * Un formulaire de refus par demande, nommé d'après elle : chaque fenêtre « Refuser » a ses propres champs.
     *
     * @return FormInterface<array{motif: string|null}|null>
     */
    private function formulaireRefus(DemandeClient $demande): FormInterface
    {
        return $this->formulaires->createNamed('refus_'.$demande->getId(), RefusDemandeType::class, null, [
            'action' => $this->generateUrl('gestion_demande_refuser', ['id' => $demande->getId()]),
        ]);
    }

    private function message(string $cle, DemandeClient $demande): string
    {
        return $this->traducteur->trans($cle, [
            '%utilisateur%' => $demande->getUtilisateur()->getNomComplet(),
            '%etablissement%' => $demande->getEtablissement()->getLibelle(),
        ]);
    }

    /** La décision est enregistrée, mais l'utilisateur n'a pas reçu l'e-mail qui la lui annonce. */
    private function signalerEchecEnvoi(TransportExceptionInterface $exception, string $cle, DemandeClient $demande): void
    {
        $this->logger->error('E-mail de réponse à une demande client non envoyé : {message}', ['message' => $exception->getMessage()]);
        $this->addFlash('err', $this->message($cle, $demande));
    }
}
