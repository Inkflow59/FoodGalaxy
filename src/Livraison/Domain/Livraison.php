<?php

declare(strict_types=1);

namespace App\Livraison\Domain;

use App\Commande\Domain\Commande;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Livraison\Infrastructure\LivraisonRepository;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le trajet d'une commande, du restaurant à l'adresse de livraison. Une livraison = une seule commande (Livreur R4),
 * acceptée par un seul livreur (R5). Créée automatiquement à la validation de la commande (déduction à valider : Livreur P3).
 */
#[ORM\Entity(repositoryClass: LivraisonRepository::class)]
#[ORM\Table(name: 'livraison')]
#[ORM\UniqueConstraint(name: 'uniq_livraison_commande', columns: ['commande_id'])]
class Livraison
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Commande::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Commande $commande;

    #[ORM\ManyToOne(targetEntity: Compte::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Compte $livreur = null;

    #[ORM\Column(name: 'acceptee_le', nullable: true)]
    private ?\DateTimeImmutable $accepteeLe = null;

    public function __construct(Commande $commande)
    {
        $this->commande = $commande;
    }

    public function getId(): ?int { return $this->id; }
    public function getCommande(): Commande { return $this->commande; }
    public function getLivreur(): ?Compte { return $this->livreur; }
    public function getAccepteeLe(): ?\DateTimeImmutable { return $this->accepteeLe; }
    public function estAcceptee(): bool { return $this->livreur !== null; }

    /** Seul changement d'état possible : la commande n'est jamais touchée (Livreur R8). */
    public function accepter(Compte $livreur, \DateTimeImmutable $quand): void
    {
        if (!$livreur->aLeRole(Role::Livreur)) {
            throw new RegleMetierViolee('Seul un livreur peut accepter une livraison.', 'Livreur R1');
        }
        if ($this->estAcceptee()) {
            throw new RegleMetierViolee('Cette livraison est déjà prise par un livreur.', 'Livreur R6');
        }
        $this->livreur = $livreur;
        $this->accepteeLe = $quand;
    }

    // Vue minimale offerte au livreur : uniquement les deux adresses (Livreur R9).
    public function adresseRestaurant(): string { return $this->commande->getRestaurant()->getAdresse(); }
    public function adresseLivraison(): string { return $this->commande->getAdresseLivraison(); }
}
