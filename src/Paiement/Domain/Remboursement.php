<?php

declare(strict_types=1);

namespace App\Paiement\Domain;

use App\Commande\Domain\CommandeAnnuleeParLeClient;
use Doctrine\ORM\Mapping as ORM;

/**
 * Remboursement du client après une annulation. Cite la commande par son identifiant seulement.
 * R34 : avant l'acceptation, tout ce que le client a payé. R36 : après, les seuls frais de livraison.
 */
#[ORM\Entity]
#[ORM\Table(name: 'remboursement')]
#[ORM\UniqueConstraint(name: 'uniq_remboursement_commande', columns: ['commande_id'])]
class Remboursement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'commande_id')]
    private int $commandeId;

    #[ORM\Column(name: 'utilisateur_id')]
    private int $utilisateurId;

    /** En centimes. */
    #[ORM\Column]
    private int $montant;

    #[ORM\Column(length: 20, enumType: NatureRemboursement::class)]
    private NatureRemboursement $nature;

    #[ORM\Column(name: 'rembourse_le')]
    private \DateTimeImmutable $rembourseLe;

    private function __construct(int $commandeId, int $utilisateurId, int $montant, NatureRemboursement $nature, \DateTimeImmutable $quand)
    {
        $this->commandeId = $commandeId;
        $this->utilisateurId = $utilisateurId;
        $this->montant = $montant;
        $this->nature = $nature;
        $this->rembourseLe = $quand;
    }

    public static function pour(CommandeAnnuleeParLeClient $annulation): self
    {
        return $annulation->apresAcceptation
            ? new self($annulation->commandeId, $annulation->utilisateurId, $annulation->fraisLivraison, NatureRemboursement::FraisDeLivraison, $annulation->quand)
            : new self($annulation->commandeId, $annulation->utilisateurId, $annulation->montantPaye, NatureRemboursement::Integral, $annulation->quand);
    }

    public function getId(): ?int { return $this->id; }
    public function getCommandeId(): int { return $this->commandeId; }
    public function getMontant(): int { return $this->montant; }
    public function getNature(): NatureRemboursement { return $this->nature; }
}
