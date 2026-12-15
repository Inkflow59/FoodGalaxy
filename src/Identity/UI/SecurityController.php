<?php

declare(strict_types=1);

namespace App\Identity\UI;

use App\Identity\Application\CreerCompte;
use App\Identity\Domain\Role;
use App\Shared\UI\BaseController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends BaseController
{
    #[Route('/connexion', name: 'app_login')]
    public function login(AuthenticationUtils $utils): Response
    {
        return $this->render('identity/connexion.html.twig', [
            'dernier_email' => $utils->getLastUsername(),
            'erreur' => $utils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/deconnexion', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('Géré par le pare-feu.');
    }

    /** Miro Utilisateur R1 : l'utilisateur peut s'inscrire (nom, prénom, email, mot de passe : annexe A). */
    #[Route('/inscription', name: 'app_inscription', methods: ['GET', 'POST'])]
    public function inscription(Request $request, CreerCompte $creerCompte): Response
    {
        if ($request->isMethod('POST')) {
            $this->verifierCsrf($request, 'inscription');
            $ok = $this->executer(fn () => $creerCompte->inscrireUtilisateur(
                (string) $request->request->get('nom'),
                (string) $request->request->get('prenom'),
                (string) $request->request->get('email'),
                (string) $request->request->get('mot_de_passe'),
            ), 'Compte créé : vous pouvez vous connecter.');
            if ($ok) {
                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('identity/inscription.html.twig');
    }

    #[Route('/apres-connexion', name: 'app_accueil_apres_connexion')]
    public function apresConnexion(): Response
    {
        return match ($this->compte()->getRole()) {
            Role::Administrateur => $this->redirectToRoute('app_admin'),
            Role::Restaurateur => $this->redirectToRoute('app_restaurateur'),
            Role::Livreur => $this->redirectToRoute('app_livreur'),
            Role::Utilisateur => $this->redirectToRoute('app_accueil'),
        };
    }
}
