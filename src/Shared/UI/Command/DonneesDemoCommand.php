<?php

declare(strict_types=1);

namespace App\Shared\UI\Command;

use App\Catalogue\Application\GestionCatalogue;
use App\Identity\Application\CreerCompte;
use App\Promotions\Application\GestionPromotions;
use App\Identity\Domain\Role;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Jeu de données de démonstration (mot de passe de tous les comptes : « motdepasse123 »). */
#[AsCommand(name: 'app:donnees-demo', description: 'Charge des comptes et restaurants de démonstration')]
final class DonneesDemoCommand extends Command
{
    public function __construct(private readonly CreerCompte $comptes, private readonly GestionCatalogue $catalogue, private readonly GestionPromotions $promotions)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $mdp = 'motdepasse123';
        $admin = $this->comptes->creerAdministrateurInitial('FoodGalaxy', 'Admin', 'admin@foodgalaxy.test', $mdp);
        $this->comptes->creerParAdministrateur($admin, 'Martin', 'Lea', 'livreur@foodgalaxy.test', $mdp, Role::Livreur);
        $this->comptes->inscrireUtilisateur('Dupont', 'Jean', 'jean@foodgalaxy.test', $mdp);

        $pizzeria = $this->catalogue->creerRestaurant($admin, 'Chez Luigi', '12 rue de la Guillotière, 69007 Lyon', 'Pizzeria', 1500);
        $japonais = $this->catalogue->creerRestaurant($admin, 'Sakura', '5 rue de Marseille, 69007 Lyon', 'Japonais', 2000);
        $r1 = $this->catalogue->creerCompteRestaurateur($admin, $pizzeria, 'Rossi', 'Luigi', 'luigi@foodgalaxy.test', $mdp);
        $r2 = $this->catalogue->creerCompteRestaurateur($admin, $japonais, 'Tanaka', 'Sakura', 'sakura@foodgalaxy.test', $mdp);

        foreach ([
            [$r1, 'Bruschetta', 'Tomates, basilic, huile d\'olive', 650, 'entrees'],
            [$r1, 'Pizza Margherita', 'Tomate, mozzarella, basilic', 1100, 'plats'],
            [$r1, 'Tiramisu', 'Recette maison', 600, 'desserts'],
            [$r1, 'Limonade', 'Citrons de Sicile', 350, 'boissons'],
            [$r2, 'Soupe miso', 'Tofu, algues', 450, 'entrees'],
            [$r2, 'Plateau sushi', '12 pièces assorties', 1900, 'plats'],
        ] as [$resto, $nom, $desc, $prix, $rub]) {
            $this->catalogue->ajouterProduit($resto, $nom, $desc, $prix, $rub);
        }
        $this->promotions->creer($admin, 'PIZZA5', 500);
        $this->catalogue->ouvrir($r1);
        $this->catalogue->ouvrir($r2);

        $output->writeln('Données de démo chargées (admin@, luigi@, sakura@, livreur@, jean@foodgalaxy.test / ' . $mdp . '). Code promo : PIZZA5 (5 €).');

        return Command::SUCCESS;
    }
}
