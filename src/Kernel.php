<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Fuseau des dates affichées. L'heure d'un séjour suit le fuseau du logement. */
    public const TIMEZONE = 'Europe/Paris';

    public function boot(): void
    {
        date_default_timezone_set(self::TIMEZONE);
        parent::boot();
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
