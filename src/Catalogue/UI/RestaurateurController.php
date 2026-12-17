<?php

declare(strict_types=1);

namespace App\Catalogue\UI;

use App\Catalogue\Application\GestionCatalogue;
use App\Commande\Application\SuiviCommande;
use App\Catalogue\Domain\NotificationRestaurant;
use App\Catalogue\Domain\Produit;
use App\Catalogue\Domain\Rubrique;
use App\Commande\Infrastructure\CommandeRepository;
use App\Shared\Domain\Argent;
use Doctrine\ORM\EntityManagerInterface;
use App\Shared\Domain\RegleMetierViolee;
use App\Shared\UI\BaseController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Espace restaurateur. Aucun identifiant de restaurant dans les URL : le restaurant est toujours
 * celui du compte connecté (Restaurateur R2, R19). Pour un produit, on vérifie l'appartenance (R7).
 */
#[Route('/restaurateur')]
final class RestaurateurController extends BaseController
{
    public function __construct(private readonly GestionCatalogue $catalogue)
    {
    }

    #[Route('', name: 'app_restaurateur')]
    public function accueil(): Response
    {
        try {
            $restaurant = $this->catalogue->restaurantDe($this->compte());
        } catch (RegleMetierViolee $e) {
            return $this->render('restaurateur/sans_restaurant.html.twig', ['message' => $e->getMessage()]);
        }

        return $this->render('restaurateur/accueil.html.twig', [
            'restaurant' => $restaurant,
            'rubriques' => Rubrique::cases(),
        ]);
    }

    #[Route('/ouverture', name: 'app_restaurateur_ouverture', methods: ['POST'])]
    public function ouverture(Request $request): Response
    {
        $this->verifierCsrf($request, 'restaurateur');
        $ouvrir = $request->request->get('action') === 'ouvrir';
        $this->executer(
            fn () => $ouvrir ? $this->catalogue->ouvrir($this->compte()) : $this->catalogue->fermer($this->compte()),
            $ouvrir ? 'Restaurant ouvert.' : 'Restaurant fermé.',
        );

        return $this->redirectToRoute('app_restaurateur');
    }

    #[Route('/minimum', name: 'app_restaurateur_minimum', methods: ['POST'])]
    public function minimum(Request $request): Response
    {
        $this->verifierCsrf($request, 'restaurateur');
        $this->executer(fn () => $this->catalogue->fixerMinimum(
            $this->compte(),
            Argent::enCentimes((string) $request->request->get('minimum')),
        ), 'Minimum de commande enregistré.');

        return $this->redirectToRoute('app_restaurateur');
    }

    #[Route('/produits', name: 'app_restaurateur_produit_ajouter', methods: ['POST'])]
    public function ajouterProduit(Request $request): Response
    {
        $this->verifierCsrf($request, 'restaurateur');
        $this->executer(fn () => $this->catalogue->ajouterProduit(
            $this->compte(),
            (string) $request->request->get('nom'),
            (string) $request->request->get('description'),
            Argent::enCentimes((string) $request->request->get('prix')),
            (string) $request->request->get('rubrique'),
        ), 'Produit ajouté à la carte.');

        return $this->redirectToRoute('app_restaurateur');
    }

    #[Route('/produits/{id}/prix', name: 'app_restaurateur_produit_prix', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changerPrix(Produit $produit, Request $request): Response
    {
        $this->verifierCsrf($request, 'restaurateur');
        $this->executer(fn () => $this->catalogue->changerPrix(
            $this->compte(),
            $produit,
            Argent::enCentimes((string) $request->request->get('prix')),
        ), 'Prix modifié (il ne s\'applique qu\'aux commandes futures).');

        return $this->redirectToRoute('app_restaurateur');
    }

    #[Route('/produits/{id}/visibilite', name: 'app_restaurateur_produit_visibilite', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function visibilite(Produit $produit, Request $request): Response
    {
        $this->verifierCsrf($request, 'restaurateur');
        $masquer = $request->request->get('action') === 'masquer';
        $this->executer(
            fn () => $masquer ? $this->catalogue->masquer($this->compte(), $produit) : $this->catalogue->afficher($this->compte(), $produit),
            $masquer ? 'Produit masqué.' : 'Produit de nouveau proposé.',
        );

        return $this->redirectToRoute('app_restaurateur');
    }

    #[Route('/commandes', name: 'app_restaurateur_commandes')]
    public function commandes(CommandeRepository $commandes, EntityManagerInterface $em): Response
    {
        $restaurant = $this->catalogue->restaurantDe($this->compte());

        return $this->render('restaurateur/commandes.html.twig', [
            'restaurant' => $restaurant,
            'commandes' => $commandes->duRestaurant($restaurant),
            'notifications' => $em->getRepository(NotificationRestaurant::class)->findBy(['restaurant' => $restaurant], ['id' => 'DESC']),
        ]);
    }

    /** R16a : le restaurateur accepte une commande de son restaurant. */
    #[Route('/commandes/{id}/accepter', name: 'app_restaurateur_commande_accepter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function accepterCommande(int $id, Request $request, SuiviCommande $suivi): Response
    {
        $this->verifierCsrf($request, 'restaurateur');
        $this->executer(fn () => $suivi->accepter($this->compte(), $id), 'Commande acceptée.');

        return $this->redirectToRoute('app_restaurateur_commandes');
    }
}
