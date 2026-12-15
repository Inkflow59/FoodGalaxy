<?php

declare(strict_types=1);

namespace App\Commande\Domain;

use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Restaurant;
use App\Commande\Infrastructure\CommandeRepository;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Shared\Domain\Argent;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Commande validée : immuable (aucun setter). Porte une adresse de livraison saisie à la validation
 * (déduction à valider : l'inscription ne demande pas d'adresse, cf. Livreur P2).
 */
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\Table(name: 'commande')]
class Commande
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Compte::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Compte $utilisateur;

    #[ORM\ManyToOne(targetEntity: Restaurant::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Restaurant $restaurant;

    #[ORM\Column(name: 'adresse_livraison', length: 255)]
    private string $adresseLivraison;

    #[ORM\Column(name: 'passee_le')]
    private \DateTimeImmutable $passeeLe;

    /** Somme des lignes, en centimes. */
    #[ORM\Column]
    private int $total;

    /** @var Collection<int, LigneCommande> */
    #[ORM\OneToMany(targetEntity: LigneCommande::class, mappedBy: 'commande', cascade: ['persist'])]
    private Collection $lignes;

    private function __construct(Compte $utilisateur, Restaurant $restaurant, string $adresse, \DateTimeImmutable $date)
    {
        $this->utilisateur = $utilisateur;
        $this->restaurant = $restaurant;
        $this->adresseLivraison = $adresse;
        $this->passeeLe = $date;
        $this->lignes = new ArrayCollection();
        $this->total = 0;
    }

    /**
     * Valide un panier. Toutes les règles de validation sont ici.
     *
     * @param list<array{0: Produit, 1: int}> $demandes couples [produit, quantité]
     */
    public static function passer(Compte $utilisateur, Restaurant $restaurant, array $demandes, string $adresseLivraison, \DateTimeImmutable $date): self
    {
        if (!$utilisateur->aLeRole(Role::Utilisateur)) {
            throw new RegleMetierViolee('Seul un utilisateur connecté peut passer commande.', 'Utilisateur R7');
        }
        if (!$restaurant->estOuvert()) {
            throw new RegleMetierViolee('Ce restaurant est fermé : aucune commande possible.', 'Restaurateur R16');
        }
        if (trim($adresseLivraison) === '') {
            throw new RegleMetierViolee('L\'adresse de livraison est obligatoire (à valider).', 'Livreur P2');
        }
        if ($demandes === []) {
            throw new RegleMetierViolee('Une commande contient au moins une ligne.', 'Annexe D');
        }

        $commande = new self($utilisateur, $restaurant, trim($adresseLivraison), $date);
        foreach ($demandes as [$produit, $quantite]) {
            if ($produit->getRestaurant() !== $restaurant) {
                throw new RegleMetierViolee('Une commande ne porte que sur les produits d\'un seul restaurant.', 'Restaurateur R20');
            }
            if ($produit->estMasque()) {
                throw new RegleMetierViolee(sprintf('« %s » n\'est plus disponible.', $produit->getNom()), 'Restaurateur R14');
            }
            $ligne = new LigneCommande($commande, $produit, $quantite);
            $commande->lignes->add($ligne);
            $commande->total += $ligne->sousTotal();
        }

        // Minimum calculé sur le seul prix des produits (contrat C 4.3). Atteindre le minimum suffit (15 € → valide).
        if ($commande->total < $restaurant->getMinimumCommande()) {
            throw new RegleMetierViolee(sprintf(
                'Commande de %s inférieure au minimum du restaurant (%s).',
                Argent::format($commande->total),
                Argent::format($restaurant->getMinimumCommande())
            ), 'Restaurateur R5');
        }

        return $commande;
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur(): Compte { return $this->utilisateur; }
    public function getRestaurant(): Restaurant { return $this->restaurant; }
    public function getAdresseLivraison(): string { return $this->adresseLivraison; }
    public function getPasseeLe(): \DateTimeImmutable { return $this->passeeLe; }
    public function getTotal(): int { return $this->total; }

    /** @return Collection<int, LigneCommande> */
    public function getLignes(): Collection { return $this->lignes; }
}
