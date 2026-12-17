<?php

declare(strict_types=1);

namespace App\Commande\Domain;

/** « Value object » : l'état d'une commande ne change que par la commande elle-même (atelier 3, exercice 3). */
enum EtatCommande: string
{
    case Passee = 'passee';
    case Acceptee = 'acceptee';
    case Recuperee = 'recuperee';
    case Livree = 'livree';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::Passee => 'En attente du restaurant',
            self::Acceptee => 'Acceptée par le restaurant',
            self::Recuperee => 'Récupérée par le livreur',
            self::Livree => 'Livrée',
            self::Annulee => 'Annulée',
        };
    }
}
