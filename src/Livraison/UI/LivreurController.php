<?php

declare(strict_types=1);

namespace App\Livraison\UI;

use App\Livraison\Application\AccepterLivraison;
use App\Livraison\Infrastructure\LivraisonRepository;
use App\Shared\UI\BaseController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Espace livreur. Aucune route de création ni de modification (Livreur R10 à R13). Les gabarits
 * n'affichent que les deux adresses de la livraison (R9), jamais le contenu de la commande.
 */
#[Route('/livreur')]
final class LivreurController extends BaseController
{
    #[Route('', name: 'app_livreur')]
    public function accueil(LivraisonRepository $livraisons): Response
    {
        return $this->render('livreur/accueil.html.twig', [
            'disponibles' => $livraisons->disponibles(),
            'mes_livraisons' => $livraisons->duLivreur($this->compte()),
        ]);
    }

    #[Route('/livraisons/{id}/accepter', name: 'app_livreur_accepter', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function accepter(int $id, Request $request, AccepterLivraison $accepter): Response
    {
        $this->verifierCsrf($request, 'livreur');
        $this->executer(fn () => $accepter($this->compte(), $id), 'Livraison acceptée.');

        return $this->redirectToRoute('app_livreur');
    }
}
