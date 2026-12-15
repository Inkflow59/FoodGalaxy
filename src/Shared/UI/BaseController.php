<?php

declare(strict_types=1);

namespace App\Shared\UI;

use App\Identity\Domain\Compte;
use App\Shared\Domain\RegleMetierViolee;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

abstract class BaseController extends AbstractController
{
    protected function compte(): Compte
    {
        $compte = $this->getUser();
        if (!$compte instanceof Compte) {
            throw $this->createAccessDeniedException();
        }

        return $compte;
    }

    protected function verifierCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw new AccessDeniedException('Jeton CSRF invalide.');
        }
    }

    /**
     * Exécute un cas d'usage ; une règle métier violée devient un message d'erreur, pas une erreur 500.
     * Retourne true en cas de succès.
     */
    protected function executer(callable $action, ?string $messageSucces = null): bool
    {
        try {
            $action();
        } catch (RegleMetierViolee $e) {
            $this->addFlash('erreur', $e->getMessage() . ($e->regle !== '' ? ' [' . $e->regle . ']' : ''));

            return false;
        }
        if ($messageSucces !== null) {
            $this->addFlash('succes', $messageSucces);
        }

        return true;
    }
}
