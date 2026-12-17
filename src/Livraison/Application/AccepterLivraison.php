<?php

declare(strict_types=1);

namespace App\Livraison\Application;

use App\Commande\Domain\NotificationClient;
use App\Identity\Domain\Compte;
use App\Livraison\Domain\Livraison;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class AccepterLivraison
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Le premier enregistré l'obtient, le second est informé qu'elle est déjà prise (Livreur CL1) :
     * verrou d'écriture pessimiste sur la ligne pendant la transaction.
     */
    public function __invoke(Compte $livreur, int $idLivraison): Livraison
    {
        return $this->em->wrapInTransaction(function () use ($livreur, $idLivraison): Livraison {
            $livraison = $this->em->find(Livraison::class, $idLivraison, LockMode::PESSIMISTIC_WRITE);
            if ($livraison === null) {
                // Le livreur ne crée rien : une livraison inexistante est refusée (Livreur R7).
                throw new RegleMetierViolee('Cette livraison n\'existe pas.', 'Livreur R7');
            }
            $this->em->refresh($livraison, LockMode::PESSIMISTIC_WRITE);
            $maintenant = \DateTimeImmutable::createFromInterface($this->clock->now());
            $livraison->accepter($livreur, $maintenant);
            // R21 : « votre livreur arrive » n'est envoyé que pour une commande acceptée (accepter() le garantit, R20).
            $commande = $livraison->getCommande();
            $this->em->persist(new NotificationClient($commande->getUtilisateur(), (int) $commande->getId(), 'Votre livreur arrive.', $maintenant));

            return $livraison;
        });
    }
}
