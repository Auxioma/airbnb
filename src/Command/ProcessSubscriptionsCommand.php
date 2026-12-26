<?php

namespace App\Command;

use App\Service\Subscriptions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:subscriptions:process', 'Relit chez Stripe les abonnements échus ou impayés et envoie les rappels 7 jours avant l’échéance. À lancer une fois par jour.')]
final class ProcessSubscriptionsCommand
{
    public function __construct(private readonly Subscriptions $subscriptions)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d abonnement(s) relu(s), %d rappel(s) envoyé(s).', $this->subscriptions->process(), $this->subscriptions->sendReminders()));

        return Command::SUCCESS;
    }
}
