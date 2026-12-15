<?php

declare(strict_types=1);

namespace App\Livraison\Infrastructure;

use App\Identity\Domain\Compte;
use App\Livraison\Domain\Livraison;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Livraison> */
class LivraisonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Livraison::class);
    }

    /** @return Livraison[] */
    public function disponibles(): array
    {
        return $this->findBy(['livreur' => null], ['id' => 'ASC']);
    }

    /** @return Livraison[] */
    public function duLivreur(Compte $livreur): array
    {
        return $this->findBy(['livreur' => $livreur], ['accepteeLe' => 'DESC']);
    }
}
