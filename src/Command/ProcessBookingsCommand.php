<?php

namespace App\Command;

use App\Service\BookingManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:bookings:process', 'Libère les dates des réservations expirées et termine les séjours passés. À lancer toutes les 5 minutes.')]
final class ProcessBookingsCommand
{
    public function __construct(private readonly BookingManager $bookings)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d réservation(s) expirée(s), %d séjour(s) terminé(s).', $this->bookings->releaseExpired(), $this->bookings->completePast()));

        return Command::SUCCESS;
    }
}
