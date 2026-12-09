<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AllergeneRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un des 14 allergènes réglementaires. Référentiel fixe, chargé par migration : pas de création dans l'application.
 */
#[ORM\Entity(repositoryClass: AllergeneRepository::class, readOnly: true)]
#[ORM\Table(name: 'allergene')]
class Allergene
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Identifiant stable (gluten, fruits_coque…), utilisé par le code et l'import. */
    #[ORM\Column(length: 20, unique: true)]
    private string $code;

    #[ORM\Column(length: 40)]
    private string $libelle;

    public function __construct(string $code, string $libelle)
    {
        $this->code = $code;
        $this->libelle = $libelle;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }
}
