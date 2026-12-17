<?php

declare(strict_types=1);

namespace App\Paiement\Domain;

use App\Commande\Domain\CommandeAnnuleeParLeClient;
use App\Commande\Domain\CommandeLivree;
use Doctrine\ORM\Mapping as ORM;

/**
 * Somme due au restaurant pour ses plats quand le client annule après l'acceptation (R37, précise R27 :
 * le restaurant a préparé, il est payé normalement). Avant l'acceptation, rien n'est dû.
 */
#[ORM\Entity]
#[ORM\Table(name: 'reversement_restaurant')]
#[ORM\UniqueConstraint(name: 'uniq_reversement_commande', columns: ['commande_id'])]
class ReversementRestaurant
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'commande_id')]
    private int $commandeId;

    #[ORM\Column(name: 'restaurant_id')]
    private int $restaurantId;

    /** Montant des plats, en centimes. */
    #[ORM\Column]
    private int $montant;

    private function __construct(int $commandeId, int $restaurantId, int $montant)
    {
        $this->commandeId = $commandeId;
        $this->restaurantId = $restaurantId;
        $this->montant = $montant;
    }

    public static function pour(CommandeAnnuleeParLeClient $annulation): ?self
    {
        return $annulation->apresAcceptation
            ? new self($annulation->commandeId, $annulation->restaurantId, $annulation->montantPlats)
            : null;
    }

    /** R27 : le restaurant est payé de ses plats pour une commande livrée. */
    public static function pourLivraison(CommandeLivree $livraison): self
    {
        return new self($livraison->commandeId, $livraison->restaurantId, $livraison->montantPlats);
    }

    public function getCommandeId(): int { return $this->commandeId; }
    public function getMontant(): int { return $this->montant; }
}
