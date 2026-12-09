<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeNotification;
use App\Repository\NotificationRepository;
use App\Security\CheminInterne;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Notification interne (cloche de l'en-tête, §9) : une ligne par destinataire.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'notification_destinataire_lue', columns: ['destinataire_id', 'lue'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $destinataire;

    #[ORM\Column(length: 25, enumType: TypeNotification::class)]
    private TypeNotification $type;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $message;

    /** URL interne vers l'objet de la notification. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $lien;

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column]
    private bool $lue = false;

    public function __construct(Utilisateur $destinataire, TypeNotification $type, string $message, ?string $lien, \DateTimeImmutable $dateCreation)
    {
        $this->destinataire = $destinataire;
        $this->type = $type;
        $this->message = $message;
        $this->lien = $lien;
        $this->dateCreation = $dateCreation;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDestinataire(): Utilisateur
    {
        return $this->destinataire;
    }

    public function getType(): TypeNotification
    {
        return $this->type;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getLien(): ?string
    {
        return $this->lien;
    }

    /**
     * Le lien, s'il reste dans l'application : un chemin qui commence par une seule barre oblique. Une adresse
     * externe (« https://… », « //… », « /\… ») donne null, pour qu'ouvrir une notification ne mène jamais ailleurs.
     */
    public function getLienInterne(): ?string
    {
        return CheminInterne::estSur($this->lien) ? $this->lien : null;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function isLue(): bool
    {
        return $this->lue;
    }

    public function marquerLue(): void
    {
        $this->lue = true;
    }
}
