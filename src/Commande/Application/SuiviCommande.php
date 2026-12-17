<?php

declare(strict_types=1);

namespace App\Commande\Application;

use App\Commande\Domain\Commande;
use App\Identity\Domain\Compte;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Changements d'état d'une commande décidés par le restaurant (R16a). Le livreur passe par Livraison, qui passe par la commande. */
final class SuiviCommande
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ClockInterface $clock)
    {
    }

    public function accepter(Compte $restaurateur, int $idCommande): Commande
    {
        return $this->em->wrapInTransaction(function () use ($restaurateur, $idCommande): Commande {
            $commande = $this->em->find(Commande::class, $idCommande, LockMode::PESSIMISTIC_WRITE)
                ?? throw new RegleMetierViolee('Cette commande n\'existe pas.', 'Restaurateur R7');
            $this->em->refresh($commande, LockMode::PESSIMISTIC_WRITE);
            $commande->accepter($restaurateur, \DateTimeImmutable::createFromInterface($this->clock->now()));

            return $commande;
        });
    }
}
