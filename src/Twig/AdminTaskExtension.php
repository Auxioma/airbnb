<?php

namespace App\Twig;

use App\Service\AdminDashboard;
use Twig\Attribute\AsTwigFunction;

final class AdminTaskExtension
{
    public function __construct(private readonly AdminDashboard $dashboard)
    {
    }

    /** @return array<string, int> tâches en attente, sans les compteurs à zéro */
    #[AsTwigFunction('admin_tasks')]
    public function getTasks(): array
    {
        return array_filter($this->dashboard->getTasks());
    }
}
