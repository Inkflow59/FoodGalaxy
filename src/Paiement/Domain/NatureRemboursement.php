<?php

declare(strict_types=1);

namespace App\Paiement\Domain;

enum NatureRemboursement: string
{
    case Integral = 'integral';
    case FraisDeLivraison = 'frais_livraison';
}
