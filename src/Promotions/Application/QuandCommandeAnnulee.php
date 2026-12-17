<?php

declare(strict_types=1);

namespace App\Promotions\Application;

use App\Commande\Domain\CommandeAnnuleeParLeClient;
use App\Promotions\Domain\UtilisationCode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** R35 : avant l'acceptation, le code redevient utilisable. R38 : après l'acceptation, il n'est pas rendu. */
#[AsEventListener]
final class QuandCommandeAnnulee
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(CommandeAnnuleeParLeClient $annulation): void
    {
        if ($annulation->apresAcceptation) {
            return;
        }
        $this->em->getRepository(UtilisationCode::class)->findOneBy(['commandeId' => $annulation->commandeId])?->rendre();
    }
}
