<?php

declare(strict_types=1);

namespace App\Catalogue\Application;

use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Restaurant;
use App\Catalogue\Domain\Rubrique;
use App\Catalogue\Infrastructure\RestaurantRepository;
use App\Identity\Application\CreerCompte;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\EntityManagerInterface;

/** Cas d'usage du contexte Catalogue : administrateur (création) et restaurateur (carte, ouverture). */
final class GestionCatalogue
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RestaurantRepository $restaurants,
        private readonly CreerCompte $creerCompte,
    ) {
    }

    // --- Administrateur -------------------------------------------------

    public function creerRestaurant(Compte $admin, string $nom, string $adresse, string $typeCuisine, int $minimumCentimes): Restaurant
    {
        $this->exigerAdmin($admin);
        $restaurant = new Restaurant($nom, $adresse, $typeCuisine, $minimumCentimes);
        $this->em->persist($restaurant);
        $this->em->flush();

        return $restaurant;
    }

    /** Crée le compte du restaurateur et le rattache au restaurant (Admin R3). Les accès sont remis par l'administrateur (Admin R4). */
    public function creerCompteRestaurateur(Compte $admin, Restaurant $restaurant, string $nom, string $prenom, string $email, string $motDePasse): Compte
    {
        $this->exigerAdmin($admin);
        if ($restaurant->getRestaurateur() !== null) {
            throw new RegleMetierViolee('Ce restaurant a déjà un restaurateur ; un restaurateur gère un seul restaurant.', 'Restaurateur R1');
        }

        return $this->em->wrapInTransaction(function () use ($admin, $restaurant, $nom, $prenom, $email, $motDePasse): Compte {
            $compte = $this->creerCompte->creerParAdministrateur($admin, $nom, $prenom, $email, $motDePasse, Role::Restaurateur);
            $restaurant->rattacherRestaurateur($compte);
            $this->em->flush();

            return $compte;
        });
    }

    // --- Restaurateur (toujours sur SON restaurant : Restaurateur R2, R7) ----

    public function restaurantDe(Compte $restaurateur): Restaurant
    {
        $restaurant = $this->restaurants->findOneBy(['restaurateur' => $restaurateur]);
        if ($restaurant === null) {
            throw new RegleMetierViolee('Aucun restaurant n\'est rattaché à votre compte.', 'Restaurateur R1');
        }

        return $restaurant;
    }

    public function fixerMinimum(Compte $restaurateur, int $centimes): void
    {
        $this->restaurantDe($restaurateur)->fixerMinimumCommande($centimes);
        $this->em->flush();
    }

    public function ouvrir(Compte $restaurateur): void
    {
        $this->restaurantDe($restaurateur)->ouvrir();
        $this->em->flush();
    }

    public function fermer(Compte $restaurateur): void
    {
        $this->restaurantDe($restaurateur)->fermer();
        $this->em->flush();
    }

    public function ajouterProduit(Compte $restaurateur, string $nom, string $description, int $prix, string $rubrique): Produit
    {
        $restaurant = $this->restaurantDe($restaurateur);
        $enum = Rubrique::tryFrom($rubrique)
            ?? throw new RegleMetierViolee('La rubrique doit être Entrées, Plats, Desserts ou Boissons.', 'Restaurateur R11');
        $produit = $restaurant->ajouterProduit($nom, $description, $prix, $enum);
        $this->em->persist($produit);
        $this->em->flush();

        return $produit;
    }

    public function changerPrix(Compte $restaurateur, Produit $produit, int $prix): void
    {
        $this->exigerProduitDe($restaurateur, $produit);
        $produit->changerPrix($prix);
        $this->em->flush();
    }

    public function masquer(Compte $restaurateur, Produit $produit): void
    {
        $this->exigerProduitDe($restaurateur, $produit);
        $produit->masquer();
        $this->em->flush();
    }

    public function afficher(Compte $restaurateur, Produit $produit): void
    {
        $this->exigerProduitDe($restaurateur, $produit);
        $produit->afficher();
        $this->em->flush();
    }

    private function exigerProduitDe(Compte $restaurateur, Produit $produit): void
    {
        if (!$produit->getRestaurant()->estGerePar($restaurateur)) {
            throw new RegleMetierViolee('Ce produit n\'appartient pas à votre restaurant.', 'Restaurateur R7');
        }
    }

    private function exigerAdmin(Compte $admin): void
    {
        if (!$admin->aLeRole(Role::Administrateur)) {
            throw new RegleMetierViolee('Réservé à l\'administrateur.', 'Admin R1');
        }
    }
}
