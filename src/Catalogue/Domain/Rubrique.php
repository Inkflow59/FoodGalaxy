<?php

declare(strict_types=1);

namespace App\Catalogue\Domain;

/** Les quatre rubriques autorisées, « rien d'autre » (annexe B ; Restaurateur R11). */
enum Rubrique: string
{
    case Entrees = 'entrees';
    case Plats = 'plats';
    case Desserts = 'desserts';
    case Boissons = 'boissons';

    public function libelle(): string
    {
        return match ($this) {
            self::Entrees => 'Entrées',
            self::Plats => 'Plats',
            self::Desserts => 'Desserts',
            self::Boissons => 'Boissons',
        };
    }
}
