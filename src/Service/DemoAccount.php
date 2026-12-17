<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Compte de démonstration conservé en session : il n'y a ni base de données
 * ni vérification de mot de passe. À remplacer par symfony/security-bundle
 * et une entité User avant toute mise en ligne.
 *
 * Disponible dans Twig sous le nom "account".
 */
final class DemoAccount
{
    private const USER = 'demo_user';
    private const TRIPS = 'demo_trips';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /** @return array{firstname: string, lastname: string, email: string}|null */
    public function getUser(): ?array
    {
        return $this->read(self::USER);
    }

    public function login(string $email, string $firstname = '', string $lastname = ''): void
    {
        if ('' === $firstname) {
            // Sans base de données, on déduit le prénom de l'e-mail : marie.dupont@… donne Marie.
            $firstname = ucfirst(strtolower(preg_split('/[^a-z]+/i', $email, -1, \PREG_SPLIT_NO_EMPTY)[0] ?? 'Voyageur'));
        }

        $session = $this->requestStack->getSession();
        $session->migrate(true);
        $session->set(self::USER, ['firstname' => $firstname, 'lastname' => $lastname, 'email' => $email]);
    }

    public function update(string $email, string $firstname, string $lastname): void
    {
        $this->requestStack->getSession()->set(self::USER, ['firstname' => $firstname, 'lastname' => $lastname, 'email' => $email]);
    }

    public function logout(): void
    {
        $this->requestStack->getSession()->invalidate();
    }

    /** @return list<array<string, mixed>> Voyages triés par date d'arrivée */
    public function getTrips(): array
    {
        $trips = array_values($this->read(self::TRIPS) ?? []);
        usort($trips, static fn (array $a, array $b): int => $a['checkin'] <=> $b['checkin']);

        return $trips;
    }

    public function addTrip(array $trip): void
    {
        $trips = $this->read(self::TRIPS) ?? [];
        // La même réservation envoyée deux fois n'est gardée qu'une fois.
        $trips[$trip['listing_id'].'-'.$trip['checkin']->format('Ymd').'-'.$trip['checkout']->format('Ymd')] = $trip;
        $this->requestStack->getSession()->set(self::TRIPS, $trips);
    }

    private function read(string $key): ?array
    {
        // Évite de créer une session pour chaque visiteur.
        $request = $this->requestStack->getMainRequest();

        return $request?->hasPreviousSession() ? $request->getSession()->get($key) : null;
    }
}
