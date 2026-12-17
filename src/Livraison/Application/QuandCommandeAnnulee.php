<?php

declare(strict_types=1);

namespace App\Livraison\Application;

use App\Commande\Domain\CommandeAnnuleeParLeClient;
use App\Livraison\Domain\Livraison;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Contexte Livraison : R28 (livraison annulée), R42 (livreur prévenu), R43 (indemnité de 2 €). */
#[AsEventListener]
final class QuandCommandeAnnulee
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(CommandeAnnuleeParLeClient $annulation): void
    {
        $livraison = $this->em->getRepository(Livraison::class)->findOneBy(['commande' => $annulation->commandeId]);
        $livraison?->annulerAvecLaCommande($annulation->apresAcceptation);
    }
}
