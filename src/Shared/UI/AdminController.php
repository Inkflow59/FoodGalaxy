<?php

declare(strict_types=1);

namespace App\Shared\UI;

use App\Catalogue\Application\GestionCatalogue;
use App\Catalogue\Domain\Restaurant;
use App\Catalogue\Infrastructure\RestaurantRepository;
use App\Commande\Infrastructure\CommandeRepository;
use App\Identity\Application\CreerCompte;
use App\Identity\Domain\Role;
use App\Shared\Domain\Argent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Espace administrateur : il crée (restaurants, comptes) et consulte, mais ne modifie ni les commandes
 * ni les cartes (Miro Administrateur R7, R8) : aucune route de modification n'existe ici.
 */
#[Route('/admin')]
final class AdminController extends BaseController
{
    #[Route('', name: 'app_admin')]
    public function accueil(RestaurantRepository $restaurants): Response
    {
        return $this->render('admin/accueil.html.twig', [
            'restaurants' => $restaurants->findBy([], ['nom' => 'ASC']),
        ]);
    }

    #[Route('/restaurants', name: 'app_admin_restaurant_creer', methods: ['POST'])]
    public function creerRestaurant(Request $request, GestionCatalogue $catalogue): Response
    {
        $this->verifierCsrf($request, 'admin');
        $this->executer(fn () => $catalogue->creerRestaurant(
            $this->compte(),
            (string) $request->request->get('nom'),
            (string) $request->request->get('adresse'),
            (string) $request->request->get('type_cuisine'),
            Argent::enCentimes((string) $request->request->get('minimum')),
        ), 'Restaurant créé (fermé tant que son restaurateur ne l\'ouvre pas).');

        return $this->redirectToRoute('app_admin');
    }

    #[Route('/restaurants/{id}/restaurateur', name: 'app_admin_restaurateur_creer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function creerRestaurateur(Restaurant $restaurant, Request $request, GestionCatalogue $catalogue): Response
    {
        $this->verifierCsrf($request, 'admin');
        $this->executer(fn () => $catalogue->creerCompteRestaurateur(
            $this->compte(),
            $restaurant,
            (string) $request->request->get('nom'),
            (string) $request->request->get('prenom'),
            (string) $request->request->get('email'),
            (string) $request->request->get('mot_de_passe'),
        ), 'Compte restaurateur créé : transmettez-lui ses accès.');

        return $this->redirectToRoute('app_admin');
    }

    #[Route('/livreurs', name: 'app_admin_livreur_creer', methods: ['POST'])]
    public function creerLivreur(Request $request, CreerCompte $creerCompte): Response
    {
        $this->verifierCsrf($request, 'admin');
        $this->executer(fn () => $creerCompte->creerParAdministrateur(
            $this->compte(),
            (string) $request->request->get('nom'),
            (string) $request->request->get('prenom'),
            (string) $request->request->get('email'),
            (string) $request->request->get('mot_de_passe'),
            Role::Livreur,
        ), 'Compte livreur créé.');

        return $this->redirectToRoute('app_admin');
    }

    /** Admin R6 : voit les commandes de tous les restaurants, en lecture seule. */
    #[Route('/commandes', name: 'app_admin_commandes')]
    public function commandes(CommandeRepository $commandes): Response
    {
        return $this->render('admin/commandes.html.twig', ['commandes' => $commandes->toutes()]);
    }
}
