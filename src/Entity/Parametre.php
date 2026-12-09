<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ParametreRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de l'application : une seule ligne, créée par la migration avec les valeurs par défaut
 * (ParametreRepository::obtenir()). Les secrets ne sont jamais ici, mais dans les variables d'environnement.
 */
#[ORM\Entity(repositoryClass: ParametreRepository::class)]
#[ORM\Table(name: 'parametre')]
class Parametre
{
    /** Valeur des deux durées qui désactive la règle. */
    public const int DESACTIVE = 0;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** En minutes ; 0 : pas de déconnexion après inactivité (F6.1). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $dureeInactiviteSession = self::DESACTIVE;

    /** En jours ; 0 : conservation illimitée (RG-18). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $dureeConservationCommandes = self::DESACTIVE;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDureeInactiviteSession(): int
    {
        return $this->dureeInactiviteSession;
    }

    public function setDureeInactiviteSession(int $minutes): static
    {
        $this->dureeInactiviteSession = $minutes;

        return $this;
    }

    public function getDureeConservationCommandes(): int
    {
        return $this->dureeConservationCommandes;
    }

    public function setDureeConservationCommandes(int $jours): static
    {
        $this->dureeConservationCommandes = $jours;

        return $this;
    }
}
