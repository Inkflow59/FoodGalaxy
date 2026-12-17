<?php

declare(strict_types=1);

namespace App\Commande\Domain;

/**
 * Événement du métier (au passé) émis par la commande quand elle est annulée, par le client ou automatiquement (R16b). Les autres contextes y réagissent
 * et ne connaissent la commande que par son identifiant (cf. Miro, « Le modèle »).
 */
final class CommandeAnnuleeParLeClient
{
    public function __construct(
        public readonly int $commandeId,
        public readonly int $utilisateurId,
        public readonly int $restaurantId,
        /** Null pour l'annulation automatique : le motif ne vise que le client (R46). */
        public readonly ?MotifAnnulation $motif,
        /** Ce que le client a réellement payé : plats après réduction + livraison. */
        public readonly int $montantPaye,
        public readonly int $montantPlats,
        public readonly int $fraisLivraison,
        public readonly ?string $codePromo,
        public readonly bool $apresAcceptation,
        public readonly \DateTimeImmutable $quand,
        public readonly bool $automatique = false,
    ) {
    }
}
