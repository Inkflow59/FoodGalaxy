<?php

declare(strict_types=1);

namespace App\Catalogue\Domain;

use App\Catalogue\Infrastructure\RestaurantRepository;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RestaurantRepository::class)]
#[ORM\Table(name: 'restaurant')]
#[ORM\UniqueConstraint(name: 'uniq_restaurant_restaurateur', columns: ['restaurateur_id'])]
class Restaurant
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private string $nom;

    #[ORM\Column(length: 255)]
    private string $adresse;

    #[ORM\Column(name: 'type_cuisine', length: 100)]
    private string $typeCuisine;

    /** En centimes. Propre à chaque restaurant (Restaurateur R4). */
    #[ORM\Column(name: 'minimum_commande')]
    private int $minimumCommande;

    #[ORM\Column]
    private bool $ouvert = false;

    /** Un restaurateur gère un seul restaurant (Restaurateur R1) : contrainte d'unicité en base. */
    #[ORM\OneToOne(targetEntity: Compte::class)]
    #[ORM\JoinColumn(name: 'restaurateur_id', nullable: true, onDelete: 'SET NULL')]
    private ?Compte $restaurateur = null;

    /** @var Collection<int, Produit> */
    #[ORM\OneToMany(targetEntity: Produit::class, mappedBy: 'restaurant', cascade: ['persist'])]
    #[ORM\OrderBy(['rubrique' => 'ASC', 'nom' => 'ASC'])]
    private Collection $produits;

    /**
     * Création par l'administrateur avec nom, adresse, type de cuisine et minimum (Admin R1, R2).
     * Un nouveau restaurant est fermé tant que son restaurateur ne l'ouvre pas (déduction, à valider).
     */
    public function __construct(string $nom, string $adresse, string $typeCuisine, int $minimumCommande)
    {
        foreach ([$nom, $adresse, $typeCuisine] as $champ) {
            if (trim($champ) === '') {
                throw new RegleMetierViolee('Un restaurant a un nom, une adresse et un type de cuisine.', 'Admin R2');
            }
        }
        $this->nom = trim($nom);
        $this->adresse = trim($adresse);
        $this->typeCuisine = trim($typeCuisine);
        $this->produits = new ArrayCollection();
        $this->fixerMinimumCommande($minimumCommande);
    }

    public function getId(): ?int { return $this->id; }
    public function getNom(): string { return $this->nom; }
    public function getAdresse(): string { return $this->adresse; }
    public function getTypeCuisine(): string { return $this->typeCuisine; }
    public function getMinimumCommande(): int { return $this->minimumCommande; }
    public function estOuvert(): bool { return $this->ouvert; }
    public function getRestaurateur(): ?Compte { return $this->restaurateur; }

    /** @return Collection<int, Produit> */
    public function getProduits(): Collection { return $this->produits; }

    /** Produits proposés aux utilisateurs : les produits masqués n'y figurent pas (Restaurateur R13). */
    public function produitsVisibles(): array
    {
        return array_values($this->produits->filter(static fn (Produit $p) => !$p->estMasque())->toArray());
    }

    public function fixerMinimumCommande(int $centimes): void
    {
        if ($centimes < 0) {
            throw new RegleMetierViolee('Le minimum de commande ne peut pas être négatif.', 'Restaurateur R3');
        }
        $this->minimumCommande = $centimes;
    }

    public function ouvrir(): void { $this->ouvert = true; }
    public function fermer(): void { $this->ouvert = false; }

    public function rattacherRestaurateur(Compte $compte): void
    {
        if (!$compte->aLeRole(Role::Restaurateur)) {
            throw new RegleMetierViolee('Seul un compte restaurateur peut être rattaché à un restaurant.', 'Restaurateur R6');
        }
        $this->restaurateur = $compte;
    }

    public function estGerePar(?Compte $compte): bool
    {
        return $compte !== null && $this->restaurateur?->getId() === $compte->getId() && $compte->getId() !== null;
    }

    public function ajouterProduit(string $nom, string $description, int $prix, Rubrique $rubrique): Produit
    {
        $produit = new Produit($this, $nom, $description, $prix, $rubrique);
        $this->produits->add($produit);

        return $produit;
    }
}
