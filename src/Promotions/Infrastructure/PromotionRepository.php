<?php

declare(strict_types=1);

namespace App\Promotions\Infrastructure;

use App\Promotions\Domain\CodePromo;
use App\Promotions\Domain\Promotion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Promotion> */
class PromotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Promotion::class);
    }

    public function parCode(CodePromo $code): ?Promotion
    {
        return $this->findOneBy(['code' => $code->valeur]);
    }
}
