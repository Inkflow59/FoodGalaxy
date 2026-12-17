<?php

declare(strict_types=1);

namespace App\Catalogue\Domain;

use Doctrine\ORM\Mapping as ORM;

/** Le restaurant est prévenu tout de suite d'une annulation (R41, même règle que R22). Il ne reçoit que la notification. */
#[ORM\Entity]
#[ORM\Table(name: 'notification_restaurant')]
class NotificationRestaurant
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Restaurant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Restaurant $restaurant;

    #[ORM\Column(name: 'commande_id')]
    private int $commandeId;

    #[ORM\Column(length: 255)]
    private string $message;

    #[ORM\Column(name: 'creee_le')]
    private \DateTimeImmutable $creeeLe;

    public function __construct(Restaurant $restaurant, int $commandeId, string $message, \DateTimeImmutable $creeeLe)
    {
        $this->restaurant = $restaurant;
        $this->commandeId = $commandeId;
        $this->message = $message;
        $this->creeeLe = $creeeLe;
    }

    public function getCommandeId(): int { return $this->commandeId; }
    public function getMessage(): string { return $this->message; }
    public function getCreeeLe(): \DateTimeImmutable { return $this->creeeLe; }
}
