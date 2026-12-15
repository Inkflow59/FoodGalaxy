<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Levée quand une règle métier est violée. Le message est en français et
 * affichable tel quel à l'utilisateur ; $regle référence la règle (ex. « Restaurateur R12 »).
 */
final class RegleMetierViolee extends \DomainException
{
    public function __construct(string $message, public readonly string $regle = '')
    {
        parent::__construct($message);
    }
}
