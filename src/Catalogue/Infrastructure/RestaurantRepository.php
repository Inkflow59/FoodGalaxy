<?php

declare(strict_types=1);

namespace App\Catalogue\Infrastructure;

use App\Catalogue\Domain\Restaurant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Restaurant> */
class RestaurantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Restaurant::class);
    }

    /** Liste montrée aux utilisateurs : uniquement les restaurants ouverts (Restaurateur R17 ; annexe A). @return Restaurant[] */
    public function ouverts(): array
    {
        return $this->findBy(['ouvert' => true], ['nom' => 'ASC']);
    }

    /** @return Restaurant[] restaurants qui n'ont pas encore de compte restaurateur */
    public function sansRestaurateur(): array
    {
        return $this->findBy(['restaurateur' => null], ['nom' => 'ASC']);
    }
}
