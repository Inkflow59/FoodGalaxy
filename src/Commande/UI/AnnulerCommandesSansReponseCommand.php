<?php

declare(strict_types=1);

namespace App\Commande\UI;

use App\Commande\Application\AnnulerCommandesSansReponse;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:annuler-commandes-sans-reponse', description: 'Annule les commandes sans réponse du restaurant depuis 3 minutes (R16b)')]
final class AnnulerCommandesSansReponseCommand extends Command
{
    public function __construct(private readonly AnnulerCommandesSansReponse $annuler)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('%d commande(s) annulée(s).', ($this->annuler)()));

        return Command::SUCCESS;
    }
}
