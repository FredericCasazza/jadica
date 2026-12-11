<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Plat;
use App\Entity\Utilisateur;
use App\Repository\AllergeneRepository;
use App\Repository\PlatRepository;
use App\Security\Voter\RepasVoter;
use App\Service\MenusSemaine;
use App\Service\SemaineIso;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Menus de la semaine du client (F4.2, maquette #client-menus) : grille semaine × catégories pour une période, ou vue
 * « Jour » (liste des jours, décision de F4.2) ; fiche d'un plat. Réservé aux clients validés ; les autres sont envoyés
 * sur « Mon compte » (GestionnaireAccesRefuse).
 *
 * Semaines (RG-4, décision de F4.2) : de la semaine en cours aux suivantes ; une semaine passée renvoie à la semaine en
 * cours, une semaine inexistante donne 404.
 */
#[IsGranted(RepasVoter::CONSULTER)]
final class MenusController extends AbstractController
{
    /** Vues proposées : grille de la semaine, ou liste des jours. */
    public const array VUES = ['semaine', 'jour'];

    public function __construct(
        private readonly MenusSemaine $menus,
        private readonly ClockInterface $horloge,
    ) {
    }

    #[Route('/menus', name: 'client_menus', methods: ['GET'])]
    public function semaineCourante(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapQueryParameter] ?int $periode = null,
        #[MapQueryParameter] ?string $vue = null,
        #[MapQueryParameter] ?string $date = null,
    ): Response {
        $filtres = array_filter(['periode' => $periode, 'vue' => $vue]);
        // « Aller à la semaine du… » (ajout à F4.5) : la semaine du jour choisi, au plus tôt la semaine en cours (RG-4) ;
        // une date invalide ou passée ramène à la semaine en cours.
        if (null !== $date) {
            $lundi = SemaineIso::lundiDeSaisie($date);

            return null !== $lundi && SemaineIso::ecart($lundi, $this->horloge->now()) > 0
                ? $this->redirectToRoute('client_menus_semaine', SemaineIso::parametres($lundi) + $filtres)
                : $this->redirectToRoute('client_menus', $filtres);
        }

        return $this->afficher($utilisateur, SemaineIso::lundiDe($this->horloge->now()), $periode, $vue);
    }

    #[Route('/menus/{annee<\d{4}>}-S{semaine<\d{1,2}>}', name: 'client_menus_semaine', methods: ['GET'])]
    public function semaine(
        #[CurrentUser] Utilisateur $utilisateur,
        int $annee,
        int $semaine,
        #[MapQueryParameter] ?int $periode = null,
        #[MapQueryParameter] ?string $vue = null,
    ): Response {
        $lundi = SemaineIso::lundi($annee, $semaine) ?? throw $this->createNotFoundException('Semaine inexistante.');
        if (SemaineIso::ecart($lundi, $this->horloge->now()) < 0) {
            return $this->redirectToRoute('client_menus', array_filter(['periode' => $periode, 'vue' => $vue]));
        }

        return $this->afficher($utilisateur, $lundi, $periode, $vue);
    }

    /**
     * Fiche d'un plat (description, allergènes, nutrition, avertissement RG-20), ouverte dans un dialogue depuis les menus
     * (Turbo Frame « fiche-plat »), ou seule sans JavaScript. Seulement pour un plat proposé dans un repas publié de
     * l'établissement du client (D-2) : sinon 404.
     */
    #[Route('/menus/plats/{id<\d+>}', name: 'client_menus_plat', methods: ['GET'])]
    public function plat(
        #[CurrentUser] Utilisateur $utilisateur,
        #[MapEntity(id: 'id')] Plat $plat,
        PlatRepository $plats,
        AllergeneRepository $allergenes,
    ): Response {
        $etablissement = $utilisateur->getEtablissement() ?? throw new \LogicException('Le client n\'a pas d\'établissement.');
        if (!$plats->estProposeA($plat, $etablissement)) {
            throw $this->createNotFoundException('Plat non proposé à cet établissement.');
        }

        return $this->render('menus/plat.html.twig', [
            'plat' => $plat,
            'allergenes' => $allergenes->requeteParLibelle()->getQuery()->getResult(),
            'signales' => $utilisateur->getAllergenesSignalesDans($plat),
        ]);
    }

    private function afficher(Utilisateur $utilisateur, \DateTimeImmutable $lundi, ?int $periode, ?string $vue): Response
    {
        return $this->render('menus/semaine.html.twig', [
            'vue' => \in_array($vue, self::VUES, true) ? $vue : self::VUES[0],
        ] + $this->menus->construire($utilisateur, $lundi, $periode));
    }
}
