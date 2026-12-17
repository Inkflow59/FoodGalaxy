<?php

declare(strict_types=1);

namespace App\Paiement\Application;

use App\Commande\Domain\CommandeLivree;
use App\Paiement\Domain\ReversementRestaurant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** R27 : le restaurant n'est payé que pour une commande livrée (ou annulée par le client après acceptation, R37). */
#[AsEventListener]
final class QuandCommandeLivree
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(CommandeLivree $livraison): void
    {
        $this->em->persist(ReversementRestaurant::pourLivraison($livraison));
    }
}
