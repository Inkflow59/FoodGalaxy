<?php

declare(strict_types=1);

namespace App\Livraison\Infrastructure;

use App\Commande\Domain\EtatCommande;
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
        // R20 : seules les livraisons de commandes acceptées par le restaurant sont proposées.
        return $this->createQueryBuilder('l')
            ->join('l.commande', 'c')
            ->where('l.livreur IS NULL')->andWhere('l.annulee = false')->andWhere('c.etat = :etat')
            ->setParameter('etat', EtatCommande::Acceptee)
            ->orderBy('l.id', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return Livraison[] */
    public function duLivreur(Compte $livreur): array
    {
        return $this->findBy(['livreur' => $livreur], ['accepteeLe' => 'DESC']);
    }
}
