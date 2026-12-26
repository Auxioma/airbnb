<?php

namespace App\Service;

use App\Entity\Account\TermsAcceptance;
use App\Entity\Account\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Conditions d'utilisation : personne ne les accepte tant que le texte est un projet (config/legal.yaml). */
final class LegalTerms
{
    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire('%app.legal_approved%')]
        public readonly bool $isApproved,
        #[Autowire('%app.terms_version%')]
        private readonly string $version,
    ) {
    }

    public function accept(User $user): TermsAcceptance
    {
        $acceptance = new TermsAcceptance();
        $acceptance->user = $user;
        $acceptance->version = $this->version;
        $acceptance->acceptedAt = $this->clock->now();

        return $acceptance;
    }
}
