<?php

declare(strict_types=1);

namespace App\Promotions\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * Entité du contexte Promotions : une utilisation d'un code, par une commande (R14d : un seul code par commande).
 * Elle a une identité et une vie : « conservée » tant que la commande tient, « rendue » après une annulation
 * avant l'acceptation (R35). Après l'acceptation, elle reste conservée (R38).
 * Hypothèse à valider : un client ne peut utiliser un même code qu'une fois tant qu'il n'a pas été rendu.
 */
#[ORM\Entity]
#[ORM\Table(name: 'utilisation_code')]
#[ORM\UniqueConstraint(name: 'uniq_utilisation_commande', columns: ['commande_id'])]
class UtilisationCode
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Promotion::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Promotion $promotion;

    #[ORM\Column(name: 'utilisateur_id')]
    private int $utilisateurId;

    #[ORM\Column(name: 'commande_id', nullable: true)]
    private ?int $commandeId = null;

    #[ORM\Column]
    private bool $rendue = false;

    public function __construct(Promotion $promotion, int $utilisateurId, int $commandeId)
    {
        $this->promotion = $promotion;
        $this->utilisateurId = $utilisateurId;
        $this->commandeId = $commandeId;
    }

    public function rendre(): void
    {
        $this->rendue = true;
    }

    public function estRendue(): bool { return $this->rendue; }
    public function getCommandeId(): ?int { return $this->commandeId; }
}
