<?php

namespace App\Command;

use App\Service\OwnerDeclarations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:declarations:process', 'Envoie les rappels 30 jours avant l’échéance des déclarations et fait expirer les déclarations échues. À lancer une fois par jour.')]
final class ProcessDeclarationsCommand
{
    public function __construct(private readonly OwnerDeclarations $declarations)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d rappel(s) envoyé(s), %d déclaration(s) expirée(s).', $this->declarations->sendReminders(), $this->declarations->expire()));

        return Command::SUCCESS;
    }
}
