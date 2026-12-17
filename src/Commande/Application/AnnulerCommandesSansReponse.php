<?php

declare(strict_types=1);

namespace App\Commande\Application;

use App\Commande\Domain\Commande;
use App\Commande\Infrastructure\CommandeRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * R16b/R16c : FoodGalaxy annule seule les commandes restées 3 minutes sans réponse du restaurant. Le restaurant ne peut
 * pas refuser : il ne répond pas. À lancer chaque minute (planificateur) : `php bin/console app:annuler-commandes-sans-reponse`.
 */
final class AnnulerCommandesSansReponse
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventDispatcherInterface $evenements,
        private readonly CommandeRepository $commandes,
    ) {
    }

    /** @return int nombre de commandes annulées */
    public function __invoke(): int
    {
        $maintenant = \DateTimeImmutable::createFromInterface($this->clock->now());
        $ids = array_map(
            static fn (Commande $c) => (int) $c->getId(),
            $this->commandes->sansReponseDepuis($maintenant->sub(new \DateInterval(Commande::DELAI_REPONSE))),
        );

        $annulees = 0;
        foreach ($ids as $id) {
            $this->em->wrapInTransaction(function () use ($id, $maintenant, &$annulees): void {
                $commande = $this->em->find(Commande::class, $id, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($commande, LockMode::PESSIMISTIC_WRITE);
                // Si le restaurant vient d'accepter, la commande refuse (R30) : la première action gagne.
                if ($commande->getEtat() === \App\Commande\Domain\EtatCommande::Passee) {
                    $this->evenements->dispatch($commande->annulerAutomatiquement($maintenant));
                    ++$annulees;
                }
            });
        }

        return $annulees;
    }
}
