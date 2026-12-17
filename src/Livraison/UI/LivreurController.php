<?php

declare(strict_types=1);

namespace App\Livraison\UI;

use App\Livraison\Application\AccepterLivraison;
use App\Livraison\Application\SuiviLivraison;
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

    /** R45 : le livreur indique qu'il a récupéré la commande. */
    #[Route('/livraisons/{id}/recuperer', name: 'app_livreur_recuperer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function recuperer(int $id, Request $request, SuiviLivraison $suivi): Response
    {
        $this->verifierCsrf($request, 'livreur');
        $this->executer(fn () => $suivi->recuperer($this->compte(), $id), 'Commande récupérée.');

        return $this->redirectToRoute('app_livreur');
    }

    /** R18 : le livreur indique la livraison ; la commande l'enregistre. */
    #[Route('/livraisons/{id}/livrer', name: 'app_livreur_livrer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function livrer(int $id, Request $request, SuiviLivraison $suivi): Response
    {
        $this->verifierCsrf($request, 'livreur');
        $this->executer(fn () => $suivi->livrer($this->compte(), $id), 'Livraison enregistrée.');

        return $this->redirectToRoute('app_livreur');
    }
}
