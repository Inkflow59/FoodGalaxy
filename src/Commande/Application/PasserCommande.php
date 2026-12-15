<?php

declare(strict_types=1);

namespace App\Commande\Application;

use App\Commande\Domain\Commande;
use App\Identity\Domain\Compte;
use App\Livraison\Domain\Livraison;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class PasserCommande
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Panier $panier,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Valide le panier (Utilisateur R5). Le paiement n'existe pas encore : « faites comme si c'était payé » (annexe A),
     * donc la commande est considérée payée dès sa validation (Utilisateur R6).
     * Crée aussi la livraison associée (déduction à valider).
     */
    public function __invoke(Compte $utilisateur, string $adresseLivraison): Commande
    {
        $restaurant = $this->panier->restaurant();
        if ($restaurant === null) {
            throw new RegleMetierViolee('Votre panier est vide.', 'Annexe D');
        }

        $commande = Commande::passer(
            $utilisateur,
            $restaurant,
            $this->panier->lignes(),
            $adresseLivraison,
            \DateTimeImmutable::createFromInterface($this->clock->now()),
        );

        $this->em->wrapInTransaction(function () use ($commande): void {
            $this->em->persist($commande);
            $this->em->persist(new Livraison($commande));
        });
        $this->panier->vider();

        return $commande;
    }
}
