<?php

declare(strict_types=1);

namespace App\Shared\UI\Command;

use App\Identity\Application\CreerCompte;
use App\Shared\Domain\RegleMetierViolee;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Le tout premier administrateur ne peut être créé que depuis la console (personne ne peut s'inscrire administrateur). */
#[AsCommand(name: 'app:creer-admin', description: 'Crée un compte administrateur')]
final class CreerAdministrateurCommand extends Command
{
    public function __construct(private readonly CreerCompte $creerCompte)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED)->addArgument('mot_de_passe', InputArgument::REQUIRED)
            ->addArgument('prenom', InputArgument::OPTIONAL, '', 'Admin')->addArgument('nom', InputArgument::OPTIONAL, '', 'FoodGalaxy');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->creerCompte->creerAdministrateurInitial(
                (string) $input->getArgument('nom'), (string) $input->getArgument('prenom'),
                (string) $input->getArgument('email'), (string) $input->getArgument('mot_de_passe'),
            );
        } catch (RegleMetierViolee $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
        $output->writeln('Administrateur créé.');

        return Command::SUCCESS;
    }
}
