<?php

declare(strict_types=1);

namespace App\Commande\Domain;

use App\Shared\Domain\RegleMetierViolee;

/** Motif d'annulation choisi par le client : exactement trois valeurs (R39, R40). */
enum MotifAnnulation: string
{
    case AttenteTropLongue = 'attente_trop_longue';
    case ErreurDansMaCommande = 'erreur_dans_ma_commande';
    case AutreRaison = 'autre_raison';

    public function libelle(): string
    {
        return match ($this) {
            self::AttenteTropLongue => 'Attente trop longue',
            self::ErreurDansMaCommande => 'Erreur dans ma commande',
            self::AutreRaison => 'Autre raison',
        };
    }

    /** R39 : le motif est obligatoire ; R40 : il appartient à la liste. */
    public static function depuisSaisie(?string $saisie): self
    {
        if ($saisie === null || trim($saisie) === '') {
            throw new RegleMetierViolee('Choisissez un motif pour annuler votre commande.', 'R39');
        }

        return self::tryFrom(trim($saisie))
            ?? throw new RegleMetierViolee('Ce motif d\'annulation n\'existe pas.', 'R40');
    }
}
