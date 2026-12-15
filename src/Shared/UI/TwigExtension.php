<?php

declare(strict_types=1);

namespace App\Shared\UI;

use App\Shared\Domain\Argent;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class TwigExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('euros', Argent::format(...))];
    }
}
