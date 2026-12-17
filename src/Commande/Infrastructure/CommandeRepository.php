<?php

declare(strict_types=1);

namespace App\Commande\Infrastructure;

use App\Catalogue\Domain\Restaurant;
use App\Commande\Domain\Commande;
use App\Commande\Domain\EtatCommande;
use App\Identity\Domain\Compte;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Commande> */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /** @return Commande[] */
    public function deLUtilisateur(Compte $utilisateur): array
    {
        return $this->findBy(['utilisateur' => $utilisateur], ['passeeLe' => 'DESC', 'id' => 'DESC']);
    }

    /** @return Commande[] */
    public function duRestaurant(Restaurant $restaurant): array
    {
        return $this->findBy(['restaurant' => $restaurant], ['passeeLe' => 'DESC', 'id' => 'DESC']);
    }

    /** @return Commande[] toutes les commandes, en lecture seule, pour l'administrateur (Admin R6) */
    public function toutes(): array
    {
        return $this->findBy([], ['passeeLe' => 'DESC', 'id' => 'DESC']);
    }

    /** @return Commande[] commandes passées avant $limite et toujours sans réponse du restaurant (R16b) */
    public function sansReponseDepuis(\DateTimeImmutable $limite): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.etat = :etat')->andWhere('c.passeeLe <= :limite')
            ->setParameter('etat', EtatCommande::Passee)->setParameter('limite', $limite)
            ->getQuery()->getResult();
    }
}
