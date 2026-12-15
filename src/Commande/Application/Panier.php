<?php

declare(strict_types=1);

namespace App\Commande\Application;

use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Restaurant;
use App\Catalogue\Infrastructure\ProduitRepository;
use App\Catalogue\Infrastructure\RestaurantRepository;
use App\Shared\Domain\RegleMetierViolee;
use Symfony\Component\HttpFoundation\RequestStack;

/** Panier de l'utilisateur, conservé en session. Un panier = un seul restaurant (annexe A). */
final class Panier
{
    private const CLE = 'panier';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProduitRepository $produits,
        private readonly RestaurantRepository $restaurants,
    ) {
    }

    /** Ajouter un article au panier (Utilisateur R4). */
    public function ajouter(Produit $produit, int $quantite = 1): void
    {
        if ($quantite < 1) {
            throw new RegleMetierViolee('La quantité doit être d\'au moins 1.', 'Annexe D');
        }
        if ($produit->estMasque()) {
            throw new RegleMetierViolee('Ce produit n\'est plus disponible.', 'Restaurateur R14');
        }
        if (!$produit->getRestaurant()->estOuvert()) {
            throw new RegleMetierViolee('Ce restaurant est fermé.', 'Restaurateur R16');
        }
        $etat = $this->etat();
        if ($etat['restaurant'] !== null && $etat['restaurant'] !== $produit->getRestaurant()->getId()) {
            throw new RegleMetierViolee('Votre panier contient déjà des produits d\'un autre restaurant : videz-le d\'abord.', 'Annexe A');
        }
        $etat['restaurant'] = $produit->getRestaurant()->getId();
        $etat['lignes'][$produit->getId()] = ($etat['lignes'][$produit->getId()] ?? 0) + $quantite;
        $this->enregistrer($etat);
    }

    public function vider(): void
    {
        $this->requestStack->getSession()->remove(self::CLE);
    }

    public function restaurant(): ?Restaurant
    {
        $id = $this->etat()['restaurant'];

        return $id === null ? null : $this->restaurants->find($id);
    }

    /** @return list<array{0: Produit, 1: int}> */
    public function lignes(): array
    {
        $resultat = [];
        foreach ($this->etat()['lignes'] as $idProduit => $quantite) {
            $produit = $this->produits->find($idProduit);
            if ($produit !== null) {
                $resultat[] = [$produit, $quantite];
            }
        }

        return $resultat;
    }

    public function total(): int
    {
        return array_sum(array_map(static fn (array $l) => $l[0]->getPrix() * $l[1], $this->lignes()));
    }

    /** @return array{restaurant: int|null, lignes: array<int, int>} */
    private function etat(): array
    {
        return $this->requestStack->getSession()->get(self::CLE, ['restaurant' => null, 'lignes' => []]);
    }

    private function enregistrer(array $etat): void
    {
        $this->requestStack->getSession()->set(self::CLE, $etat);
    }
}
