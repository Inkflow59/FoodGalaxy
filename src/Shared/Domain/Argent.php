<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/** Les montants sont toujours des entiers en centimes d'euro (« juste au centime », annexe D). */
final class Argent
{
    public static function enCentimes(string $saisie): int
    {
        $saisie = trim(str_replace([' ', '€', ','], ['', '', '.'], $saisie));
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $saisie)) {
            throw new RegleMetierViolee('Montant invalide : saisissez un nombre avec au plus 2 décimales.');
        }

        return (int) round(((float) $saisie) * 100);
    }

    public static function format(int $centimes): string
    {
        return number_format($centimes / 100, 2, ',', ' ') . ' €';
    }
}
