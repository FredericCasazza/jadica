<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Commande;
use App\Entity\PlatRepas;
use App\Enum\StatutCommande;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des commandes pour les tests : en brouillon, d'un nouveau client pour un nouveau repas.
 *
 * Les états validee() et annulee() sont posés directement, sans passer par le workflow ni ses gardes :
 * pour tester une transition, appliquer le workflow « commande ».
 *
 * @extends PersistentObjectFactory<Commande>
 */
final class CommandeFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Commande::class;
    }

    /** Choisit ces plats proposés, qui doivent l'être dans le repas de la commande. */
    public function avecPlats(PlatRepas ...$platsChoisis): self
    {
        return $this->afterInstantiate(static function (Commande $commande) use ($platsChoisis): void {
            foreach ($platsChoisis as $platPropose) {
                $commande->choisirPlat($platPropose);
            }
        });
    }

    public function validee(): self
    {
        return $this->afterInstantiate(static function (Commande $commande): void {
            $commande->setStatut(StatutCommande::Validee);
            $commande->enregistrerValidation(Clock::get()->now());
        });
    }

    public function annulee(): self
    {
        return $this->afterInstantiate(static function (Commande $commande): void {
            $commande->setStatut(StatutCommande::Annulee);
            $commande->enregistrerAnnulation(Clock::get()->now());
        });
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [
            'utilisateur' => UtilisateurFactory::new()->client(),
            'repas' => RepasFactory::new(),
        ];
    }
}
