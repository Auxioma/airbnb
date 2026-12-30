<?php

namespace App\Command;

use App\Service\PlaceLocator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

#[AsCommand('app:addresses:locate', 'Place les nouvelles annonces sur la carte. À lancer toutes les heures.')]
final class LocateAddressesCommand
{
    private const LIMIT = 200;

    public function __construct(private readonly PlaceLocator $locator)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (!$this->locator->isEnabled()) {
            $io->warning('GEOCODER_USER_AGENT est vide : aucune adresse n’est envoyée au service de géocodage.');

            return Command::SUCCESS;
        }
        try {
            [$found, $missing] = $this->locator->locateListings(self::LIMIT);
        } catch (ExceptionInterface) {
            $io->error('Le service de géocodage ne répond pas. Les adresses restantes seront reprises au prochain passage.');

            return Command::FAILURE;
        }
        $io->success(\sprintf('%d adresse(s) placée(s), %d sans résultat.', $found, $missing));

        return Command::SUCCESS;
    }
}
