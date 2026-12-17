<?php

declare(strict_types=1);

namespace App\Promotions\Domain;

use App\Promotions\Infrastructure\PromotionRepository;
use App\Shared\Domain\RegleMetierViolee;
use Doctrine\ORM\Mapping as ORM;

/** Racine du contexte Promotions : un code, une réduction fixe en euros (R14a). */
#[ORM\Entity(repositoryClass: PromotionRepository::class)]
#[ORM\Table(name: 'promotion')]
#[ORM\UniqueConstraint(name: 'uniq_promotion_code', columns: ['code'])]
class Promotion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private string $code;

    /** En centimes, strictement positive. */
    #[ORM\Column]
    private int $reduction;

    public function __construct(CodePromo $code, int $reduction)
    {
        if ($reduction <= 0) {
            throw new RegleMetierViolee('Une réduction est strictement positive.', 'R14a');
        }
        $this->code = $code->valeur;
        $this->reduction = $reduction;
    }

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function getReduction(): int { return $this->reduction; }
}
