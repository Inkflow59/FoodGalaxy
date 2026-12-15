<?php

declare(strict_types=1);

namespace App\Catalogue\Domain;

use App\Catalogue\Infrastructure\ProduitRepository;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProduitRepository::class)]
#[ORM\Table(name: 'produit')]
class Produit
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Restaurant::class, inversedBy: 'produits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Restaurant $restaurant;

    #[ORM\Column(length: 150)]
    private string $nom;

    #[ORM\Column(type: 'text')]
    private string $description;

    /** En centimes d'euro TTC, strictement positif (contrat C 3.1 ; Restaurateur R12). */
    #[ORM\Column]
    private int $prix;

    #[ORM\Column(enumType: Rubrique::class, length: 20)]
    private Rubrique $rubrique;

    #[ORM\Column]
    private bool $masque = false;

    /** Un produit : nom, description, prix et rubrique, tous obligatoires (Restaurateur R9). */
    public function __construct(Restaurant $restaurant, string $nom, string $description, int $prix, Rubrique $rubrique)
    {
        if (trim($nom) === '' || trim($description) === '') {
            throw new RegleMetierViolee('Un produit doit avoir un nom et une description.', 'Restaurateur R9');
        }
        $this->restaurant = $restaurant;
        $this->nom = trim($nom);
        $this->description = trim($description);
        $this->rubrique = $rubrique;
        $this->assurerPrixValide($prix);
        $this->prix = $prix;
    }

    public function getId(): ?int { return $this->id; }
    public function getRestaurant(): Restaurant { return $this->restaurant; }
    public function getNom(): string { return $this->nom; }
    public function getDescription(): string { return $this->description; }
    public function getPrix(): int { return $this->prix; }
    public function getRubrique(): Rubrique { return $this->rubrique; }
    public function estMasque(): bool { return $this->masque; }

    public function changerPrix(int $prix): void
    {
        $this->assurerPrixValide($prix);
        $this->prix = $prix;
    }

    public function masquer(): void { $this->masque = true; }

    /** Remettre un produit à la carte n'est écrit nulle part : conséquence logique de « masquer » (à valider). */
    public function afficher(): void { $this->masque = false; }

    private function assurerPrixValide(int $prix): void
    {
        if ($prix <= 0) {
            throw new RegleMetierViolee('Le prix d\'un produit doit être strictement supérieur à 0 €.', 'Restaurateur R12');
        }
    }
}
