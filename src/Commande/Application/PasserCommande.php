<?php

declare(strict_types=1);

namespace App\Commande\Application;

use App\Commande\Domain\Commande;
use App\Identity\Domain\Compte;
use App\Livraison\Domain\Livraison;
use App\Promotions\Application\GestionPromotions;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class PasserCommande
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Panier $panier,
        private readonly ClockInterface $clock,
        private readonly GestionPromotions $promotions,
    ) {
    }

    /**
     * Valide le panier (Utilisateur R5). Le paiement n'existe pas encore : « faites comme si c'était payé » (annexe A),
     * donc la commande est considérée payée dès sa validation (Utilisateur R6).
     * Crée aussi la livraison associée (déduction à valider).
     */
    public function __invoke(Compte $utilisateur, string $adresseLivraison, ?string $codePromo = null): Commande
    {
        $restaurant = $this->panier->restaurant();
        if ($restaurant === null) {
            throw new RegleMetierViolee('Votre panier est vide.', 'Annexe D');
        }

        // Le code promo est retrouvé et contrôlé par le contexte Promotions ; la commande applique la réduction (R14a à R14c).
        $promotion = ($codePromo !== null && trim($codePromo) !== '') ? $this->promotions->verifier($codePromo, $utilisateur) : null;

        $commande = Commande::passer(
            $utilisateur,
            $restaurant,
            $this->panier->lignes(),
            $adresseLivraison,
            \DateTimeImmutable::createFromInterface($this->clock->now()),
            $promotion?->getReduction() ?? 0,
            $promotion?->getCode(),
        );

        $this->em->wrapInTransaction(function () use ($commande, $promotion, $utilisateur): void {
            $this->em->persist($commande);
            $this->em->persist(new Livraison($commande));
            if ($promotion !== null && $commande->getReduction() > 0) {
                $this->em->flush(); // l'identifiant de la commande est nécessaire à l'utilisation du code
                $this->promotions->enregistrerUtilisation($promotion, $utilisateur, (int) $commande->getId());
            }
        });
        $this->panier->vider();

        return $commande;
    }
}
