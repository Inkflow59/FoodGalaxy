<?php

declare(strict_types=1);

namespace App\Commande\UI;

use App\Catalogue\Domain\Produit;
use App\Commande\Application\AnnulerCommande;
use App\Commande\Application\Panier;
use App\Commande\Application\PasserCommande;
use App\Commande\Domain\Commande;
use App\Commande\Domain\MotifAnnulation;
use App\Commande\Domain\NotificationClient;
use Doctrine\ORM\EntityManagerInterface;
use App\Commande\Infrastructure\CommandeRepository;
use App\Shared\UI\BaseController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CommandeController extends BaseController
{
    #[Route('/panier', name: 'app_panier')]
    public function panier(Panier $panier): Response
    {
        return $this->render('commande/panier.html.twig', [
            'restaurant' => $panier->restaurant(),
            'lignes' => $panier->lignes(),
            'total' => $panier->total(),
        ]);
    }

    #[Route('/panier/ajouter/{id}', name: 'app_panier_ajouter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ajouter(Produit $produit, Request $request, Panier $panier): Response
    {
        $this->verifierCsrf($request, 'panier');
        $this->executer(fn () => $panier->ajouter($produit, max(1, (int) $request->request->get('quantite', 1))), 'Ajouté au panier.');

        return $this->redirectToRoute('app_restaurant', ['id' => $produit->getRestaurant()->getId()]);
    }

    #[Route('/panier/vider', name: 'app_panier_vider', methods: ['POST'])]
    public function vider(Request $request, Panier $panier): Response
    {
        $this->verifierCsrf($request, 'panier');
        $panier->vider();

        return $this->redirectToRoute('app_panier');
    }

    #[Route('/panier/valider', name: 'app_panier_valider', methods: ['POST'])]
    public function valider(Request $request, PasserCommande $passerCommande): Response
    {
        $this->verifierCsrf($request, 'panier');
        $commande = null;
        $ok = $this->executer(function () use (&$commande, $passerCommande, $request): void {
            $commande = $passerCommande($this->compte(), (string) $request->request->get('adresse_livraison'), (string) $request->request->get('code_promo'));
        }, 'Commande validée.');

        return $ok
            ? $this->redirectToRoute('app_commande', ['id' => $commande->getId()])
            : $this->redirectToRoute('app_panier');
    }

    /** Miro Utilisateur R6 : retrouver ses commandes. */
    #[Route('/mes-commandes', name: 'app_mes_commandes')]
    public function liste(CommandeRepository $commandes): Response
    {
        return $this->render('commande/liste.html.twig', ['commandes' => $commandes->deLUtilisateur($this->compte())]);
    }

    #[Route('/mes-commandes/{id}', name: 'app_commande', requirements: ['id' => '\d+'])]
    public function detail(Commande $commande, EntityManagerInterface $em): Response
    {
        if ($commande->getUtilisateur()->getId() !== $this->compte()->getId()) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('commande/detail.html.twig', ['commande' => $commande, 'motifs' => MotifAnnulation::cases(), 'notifications' => $em->getRepository(NotificationClient::class)->findBy(['commandeId' => $commande->getId()])]);
    }

    /** R32 à R46 : annuler sa commande, avec un motif, tant qu'un livreur ne l'a pas récupérée. */
    #[Route('/mes-commandes/{id}/annuler', name: 'app_commande_annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function annuler(int $id, Request $request, AnnulerCommande $annuler): Response
    {
        $this->verifierCsrf($request, 'commande');
        $this->executer(
            fn () => $annuler($this->compte(), $id, $request->request->get('motif') === null ? null : (string) $request->request->get('motif')),
            'Commande annulée.',
        );

        return $this->redirectToRoute('app_commande', ['id' => $id]);
    }
}
