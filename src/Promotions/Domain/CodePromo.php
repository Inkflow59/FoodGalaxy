<?php

declare(strict_types=1);

namespace App\Promotions\Domain;

use App\Shared\Domain\RegleMetierViolee;

/**
 * Value object (atelier 3, exercice 2) : lettres et chiffres, 20 caractères au plus, jamais vide.
 * Remise en forme automatique : espaces de début et de fin retirés, majuscules (« pizza5 » = « PIZZA5 »).
 */
final class CodePromo
{
    private function __construct(public readonly string $valeur)
    {
    }

    public static function depuis(string $saisie): self
    {
        $code = strtoupper(trim($saisie));
        if ($code === '') {
            throw new RegleMetierViolee('Le code promo est vide.', 'Promotions');
        }
        if (strlen($code) > 20) {
            throw new RegleMetierViolee('Un code promo fait 20 caractères au plus.', 'Promotions');
        }
        if (!preg_match('/^[A-Z0-9]+$/', $code)) {
            throw new RegleMetierViolee('Un code promo ne contient que des lettres et des chiffres.', 'Promotions');
        }

        return new self($code);
    }

    public function equals(self $autre): bool
    {
        return $this->valeur === $autre->valeur;
    }
}
