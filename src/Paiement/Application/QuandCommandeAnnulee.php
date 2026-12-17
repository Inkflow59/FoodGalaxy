<?php

declare(strict_types=1);

namespace App\Paiement\Application;

use App\Commande\Domain\CommandeAnnuleeParLeClient;
use App\Paiement\Domain\Remboursement;
use App\Paiement\Domain\ReversementRestaurant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Contexte Paiement et reversement : réagit à l'annulation (R34, R36, R37). */
#[AsEventListener]
final class QuandCommandeAnnulee
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(CommandeAnnuleeParLeClient $annulation): void
    {
        $this->em->persist(Remboursement::pour($annulation));
        $reversement = ReversementRestaurant::pour($annulation);
        if ($reversement !== null) {
            $this->em->persist($reversement);
        }
    }
}
