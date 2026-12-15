<?php

declare(strict_types=1);

namespace App\Identity\Domain;

enum Role: string
{
    case Utilisateur = 'ROLE_UTILISATEUR';
    case Restaurateur = 'ROLE_RESTAURATEUR';
    case Livreur = 'ROLE_LIVREUR';
    case Administrateur = 'ROLE_ADMIN';
}
