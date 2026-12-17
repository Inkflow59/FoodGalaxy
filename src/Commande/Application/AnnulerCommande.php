<?php

declare(strict_types=1);

namespace App\Commande\Application;

use App\Commande\Domain\Commande;
use App\Commande\Domain\MotifAnnulation;
use App\Identity\Domain\Compte;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Annulation d'une commande par son client (R32 à R46). La commande décide ; les autres contextes réagissent
 * à l'événement dans la même transaction. Verrou sur la commande : si le livreur la récupère au même moment,
 * la première action enregistrée gagne, la seconde est refusée (point ouvert « livreur sur place »).
 */
final class AnnulerCommande
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventDispatcherInterface $evenements,
    ) {
    }

    public function __invoke(Compte $client, int $idCommande, ?string $motifSaisi): Commande
    {
        $motif = MotifAnnulation::depuisSaisie($motifSaisi);

        return $this->em->wrapInTransaction(function () use ($client, $idCommande, $motif): Commande {
            $commande = $this->em->find(Commande::class, $idCommande, LockMode::PESSIMISTIC_WRITE)
                ?? throw new RegleMetierViolee('Cette commande n\'existe pas.', 'Utilisateur R6');
            $this->em->refresh($commande, LockMode::PESSIMISTIC_WRITE);

            $evenement = $commande->annulerParLeClient($client, $motif, \DateTimeImmutable::createFromInterface($this->clock->now()));
            $this->evenements->dispatch($evenement);

            return $commande;
        });
    }
}
