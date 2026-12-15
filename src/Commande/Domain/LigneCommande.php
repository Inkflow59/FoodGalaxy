<?php

declare(strict_types=1);

namespace App\Commande\Domain;

use App\Catalogue\Domain\Produit;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\Mapping as ORM;

/** Une ligne : un produit, une quantité, un prix unitaire figé au jour de la commande (annexe D ; contrat C 3.2). */
#[ORM\Entity]
#[ORM\Table(name: 'ligne_commande')]
class LigneCommande
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Commande::class, inversedBy: 'lignes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Commande $commande;

    #[ORM\ManyToOne(targetEntity: Produit::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Produit $produit;

    #[ORM\Column(name: 'nom_produit', length: 150)]
    private string $nomProduit;

    #[ORM\Column]
    private int $quantite;

    #[ORM\Column(name: 'prix_unitaire')]
    private int $prixUnitaire;

    public function __construct(Commande $commande, Produit $produit, int $quantite)
    {
        if ($quantite < 1) {
            throw new RegleMetierViolee('Une ligne de commande porte sur au moins un produit.', 'Annexe D');
        }
        $this->commande = $commande;
        $this->produit = $produit;
        $this->nomProduit = $produit->getNom();
        $this->quantite = $quantite;
        $this->prixUnitaire = $produit->getPrix(); // copie : un changement de prix ultérieur n'affecte pas la commande
    }

    public function getNomProduit(): string { return $this->nomProduit; }
    public function getQuantite(): int { return $this->quantite; }
    public function getPrixUnitaire(): int { return $this->prixUnitaire; }
    public function getProduit(): ?Produit { return $this->produit; }
    public function sousTotal(): int { return $this->quantite * $this->prixUnitaire; }
}
