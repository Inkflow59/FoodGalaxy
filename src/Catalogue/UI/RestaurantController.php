<?php

declare(strict_types=1);

namespace App\Catalogue\UI;

use App\Catalogue\Domain\Restaurant;
use App\Catalogue\Domain\Rubrique;
use App\Catalogue\Infrastructure\RestaurantRepository;
use App\Shared\UI\BaseController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RestaurantController extends BaseController
{
    /** Miro Utilisateur R2 : choisir un restaurant. Seuls les restaurants ouverts sont listés (Restaurateur R17). */
    #[Route('/', name: 'app_accueil')]
    public function liste(RestaurantRepository $restaurants): Response
    {
        return $this->render('catalogue/liste.html.twig', ['restaurants' => $restaurants->ouverts()]);
    }

    /** Miro Utilisateur R3 et R9 : voir le menu, et le minimum de commande avant de remplir son panier. */
    #[Route('/restaurants/{id}', name: 'app_restaurant', requirements: ['id' => '\d+'])]
    public function menu(Restaurant $restaurant): Response
    {
        if (!$restaurant->estOuvert()) {
            throw $this->createNotFoundException('Ce restaurant est fermé.');
        }
        $parRubrique = [];
        foreach (Rubrique::cases() as $rubrique) {
            $parRubrique[$rubrique->libelle()] = [];
        }
        foreach ($restaurant->produitsVisibles() as $produit) {
            $parRubrique[$produit->getRubrique()->libelle()][] = $produit;
        }

        return $this->render('catalogue/menu.html.twig', [
            'restaurant' => $restaurant,
            'rubriques' => array_filter($parRubrique),
        ]);
    }
}
