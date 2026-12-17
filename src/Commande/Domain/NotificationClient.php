<?php

declare(strict_types=1);

namespace App\Commande\Domain;

use App\Identity\Domain\Compte;
use Doctrine\ORM\Mapping as ORM;

/** Message envoyé à l'utilisateur, par exemple « votre livreur arrive » (R21, seulement pour une commande acceptée). */
#[ORM\Entity]
#[ORM\Table(name: 'notification_client')]
class NotificationClient
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Compte::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Compte $utilisateur;

    #[ORM\Column(name: 'commande_id')]
    private int $commandeId;

    #[ORM\Column(length: 255)]
    private string $message;

    #[ORM\Column(name: 'creee_le')]
    private \DateTimeImmutable $creeeLe;

    public function __construct(Compte $utilisateur, int $commandeId, string $message, \DateTimeImmutable $creeeLe)
    {
        $this->utilisateur = $utilisateur;
        $this->commandeId = $commandeId;
        $this->message = $message;
        $this->creeeLe = $creeeLe;
    }

    public function getCommandeId(): int { return $this->commandeId; }
    public function getMessage(): string { return $this->message; }
    public function getCreeeLe(): \DateTimeImmutable { return $this->creeeLe; }
}
