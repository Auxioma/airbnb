<?php

namespace App\Command;

use App\Service\ExchangeRates;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:exchange-rates:import', 'Enregistre les taux de change du jour. À lancer une fois par jour.')]
final class ImportExchangeRatesCommand
{
    public function __construct(private readonly ExchangeRates $rates)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d taux ajouté(s).', $this->rates->import()));

        return Command::SUCCESS;
    }
}
