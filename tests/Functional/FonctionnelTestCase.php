<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalogue\Application\GestionCatalogue;
use App\Catalogue\Domain\Restaurant;
use App\Identity\Application\CreerCompte;
use App\Identity\Domain\Compte;
use App\Identity\Domain\Role;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Base : schéma recréé avant chaque test (SQLite en environnement de test). */
abstract class FonctionnelTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $outil = new SchemaTool($this->em);
        $outil->dropDatabase();
        $outil->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    /** Un cas d'usage qui échoue ferme l'EntityManager (rollback) : on repart d'un EntityManager neuf, les données restent en base. */
    protected function reinitialiserEntityManager(): void
    {
        static::getContainer()->get('doctrine')->resetManager();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function compteParEmail(string $email): ?Compte
    {
        return $this->em->getRepository(Compte::class)->findOneBy(['email' => $email]);
    }

    protected function service(string $classe): object
    {
        return static::getContainer()->get($classe);
    }

    protected function admin(): Compte
    {
        return $this->service(CreerCompte::class)->creerAdministrateurInitial('Admin', 'Ad', 'admin@t.fr', 'motdepasse123');
    }

    protected function utilisateur(string $email = 'jean@t.fr'): Compte
    {
        return $this->service(CreerCompte::class)->inscrireUtilisateur('Dupont', 'Jean', $email, 'motdepasse123');
    }

    protected function livreur(Compte $admin, string $email = 'liv@t.fr'): Compte
    {
        return $this->service(CreerCompte::class)->creerParAdministrateur($admin, 'Martin', 'Lea', $email, 'motdepasse123', Role::Livreur);
    }

    /** @return array{0: Restaurant, 1: Compte} restaurant ouvert et son restaurateur */
    protected function restaurantOuvert(Compte $admin, string $nom, int $minimum, string $emailRestaurateur): array
    {
        $catalogue = $this->service(GestionCatalogue::class);
        $restaurant = $catalogue->creerRestaurant($admin, $nom, "1 rue $nom, Lyon", 'Cuisine', $minimum);
        $restaurateur = $catalogue->creerCompteRestaurateur($admin, $restaurant, 'R', 'R', $emailRestaurateur, 'motdepasse123');
        $catalogue->ouvrir($restaurateur);

        return [$restaurant, $restaurateur];
    }
}
