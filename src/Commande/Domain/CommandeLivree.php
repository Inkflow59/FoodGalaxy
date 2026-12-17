<?php

declare(strict_types=1);

namespace App\Commande\Domain;

/** Fait du métier : la commande est livrée. Déclenche le reversement au restaurant (R27). */
final class CommandeLivree
{
    public function __construct(
        public readonly int $commandeId,
        public readonly int $restaurantId,
        public readonly int $montantPlats,
        public readonly \DateTimeImmutable $quand,
    ) {
    }
}
