<?php

declare(strict_types=1);

namespace App\Catalogue\Application;

use App\Catalogue\Domain\NotificationRestaurant;
use App\Catalogue\Domain\Restaurant;
use App\Commande\Domain\CommandeAnnuleeParLeClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Contexte Restaurant (inchangé) : reçoit seulement la notification (R41). */
#[AsEventListener]
final class QuandCommandeAnnulee
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(CommandeAnnuleeParLeClient $annulation): void
    {
        $restaurant = $this->em->getReference(Restaurant::class, $annulation->restaurantId);
        $this->em->persist(new NotificationRestaurant(
            $restaurant,
            $annulation->commandeId,
            $annulation->automatique
                ? sprintf('Commande #%d annulée automatiquement : sans réponse du restaurant en 3 minutes.', $annulation->commandeId)
                : sprintf('Commande #%d annulée par le client (%s).', $annulation->commandeId, mb_strtolower((string) $annulation->motif?->libelle())),
            $annulation->quand,
        ));
    }
}
