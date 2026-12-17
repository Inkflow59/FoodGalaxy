<?php

declare(strict_types=1);

namespace App\Livraison\Domain;

use App\Commande\Domain\Commande;
use App\Commande\Domain\CommandeLivree;
use App\Commande\Domain\EtatCommande;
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
    /** Indemnité due au livreur attribué quand le client annule après l'acceptation (R43). */
    public const INDEMNITE_ANNULATION = 200;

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

    #[ORM\Column(options: ['default' => false])]
    private bool $annulee = false;

    /** En centimes ; 0 tant qu'aucune indemnité n'est due. */
    #[ORM\Column(name: 'indemnite_annulation', options: ['default' => 0])]
    private int $indemniteAnnulation = 0;

    /** Le livreur attribué a été prévenu de l'annulation (R42). */
    /** R23 : le livreur attribué à une commande annulée est libéré. */
    #[ORM\Column(name: 'livreur_libere', options: ['default' => false])]
    private bool $livreurLibere = false;

    #[ORM\Column(name: 'livreur_prevenu', options: ['default' => false])]
    private bool $livreurPrevenu = false;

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
        if ($this->annulee) {
            throw new RegleMetierViolee('Cette livraison est annulée.', 'R28');
        }
        // R20 (précise R17) : un livreur n'est attribué qu'à une commande acceptée par le restaurant.
        if ($this->commande->getEtat() !== EtatCommande::Acceptee) {
            throw new RegleMetierViolee('Le restaurant n\'a pas encore accepté cette commande : aucun livreur ne peut lui être attribué.', 'R20');
        }
        if ($this->estAcceptee()) {
            throw new RegleMetierViolee('Cette livraison est déjà prise par un livreur.', 'Livreur R6');
        }
        $this->livreur = $livreur;
        $this->accepteeLe = $quand;
    }

    public function estAnnulee(): bool { return $this->annulee; }
    public function getIndemniteAnnulation(): int { return $this->indemniteAnnulation; }
    public function livreurEstPrevenu(): bool { return $this->livreurPrevenu; }
    public function livreurEstLibere(): bool { return $this->livreurLibere; }

    /**
     * R28 : annuler une commande annule sa livraison. R42/R43 : si un livreur est attribué et que le restaurant
     * avait accepté (R20), il est prévenu et touche 2 € ; sans livreur attribué, rien n'est versé.
     */
    public function annulerAvecLaCommande(bool $commandeAcceptee): void
    {
        $this->annulee = true;
        $this->livreurLibere = $this->estAcceptee();
        if ($this->estAcceptee() && $commandeAcceptee) {
            $this->livreurPrevenu = true;
            $this->indemniteAnnulation = self::INDEMNITE_ANNULATION;
        }
    }

    /** R45 : seul le livreur attribué indique la récupération, mais c'est la commande qui enregistre l'état. */
    public function recuperer(Compte $livreur, \DateTimeImmutable $quand): void
    {
        $this->exigerLivreurAttribue($livreur);
        $this->commande->marquerRecuperee($quand);
    }

    /** R18 : le livreur indique la livraison, la commande l'enregistre (ou la refuse : R24, R31). */
    public function livrer(Compte $livreur, \DateTimeImmutable $quand): CommandeLivree
    {
        $this->exigerLivreurAttribue($livreur);

        return $this->commande->marquerLivree($quand);
    }

    private function exigerLivreurAttribue(Compte $livreur): void
    {
        if ($this->livreur === null || $this->livreur->getId() !== $livreur->getId()) {
            throw new RegleMetierViolee('Cette livraison n\'est pas la vôtre.', 'Livreur R5');
        }
    }

    // Vue minimale offerte au livreur : uniquement les deux adresses (Livreur R9).
    public function adresseRestaurant(): string { return $this->commande->getRestaurant()->getAdresse(); }
    public function adresseLivraison(): string { return $this->commande->getAdresseLivraison(); }
}
