<?php

declare(strict_types=1);

namespace App\Livraison\Application;

use App\Commande\Domain\Commande;
use App\Identity\Domain\Compte;
use App\Livraison\Domain\Livraison;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Le livreur déclare la récupération (R45) et la livraison (R18) ; l'état est enregistré par la commande, qui peut refuser. */
final class SuiviLivraison
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ClockInterface $clock, private readonly EventDispatcherInterface $evenements)
    {
    }

    public function recuperer(Compte $livreur, int $idLivraison): Livraison
    {
        return $this->agir($idLivraison, fn (Livraison $l, \DateTimeImmutable $q) => $l->recuperer($livreur, $q));
    }

    public function livrer(Compte $livreur, int $idLivraison): Livraison
    {
        return $this->agir($idLivraison, function (Livraison $l, \DateTimeImmutable $q) use ($livreur): void {
            $this->evenements->dispatch($l->livrer($livreur, $q)); // R27 : le restaurant sera payé
        });
    }

    private function agir(int $idLivraison, callable $action): Livraison
    {
        return $this->em->wrapInTransaction(function () use ($idLivraison, $action): Livraison {
            $livraison = $this->em->find(Livraison::class, $idLivraison)
                ?? throw new RegleMetierViolee('Cette livraison n\'existe pas.', 'Livreur R7');
            // Même verrou que l'annulation : la première action enregistrée gagne.
            $this->em->find(Commande::class, $livraison->getCommande()->getId(), LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($livraison->getCommande(), LockMode::PESSIMISTIC_WRITE);
            $action($livraison, \DateTimeImmutable::createFromInterface($this->clock->now()));

            return $livraison;
        });
    }
}
