<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Voyages de démonstration conservés en session. À remplacer par l'entité
 * Booking quand les annonces viendront de la base de données.
 *
 * Disponible dans Twig sous le nom "demo_trips".
 */
final class DemoTrips
{
    private const KEY = 'demo_trips';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /** @return list<array<string, mixed>> Voyages triés par date d'arrivée */
    public function getAll(): array
    {
        $trips = array_values($this->read());
        usort($trips, static fn (array $a, array $b): int => $a['checkin'] <=> $b['checkin']);

        return $trips;
    }

    public function add(array $trip): void
    {
        $trips = $this->read();
        // La même réservation envoyée deux fois n'est gardée qu'une fois.
        $trips[$trip['listing_id'].'-'.$trip['checkin']->format('Ymd').'-'.$trip['checkout']->format('Ymd')] = $trip;
        $this->requestStack->getSession()->set(self::KEY, $trips);
    }

    private function read(): array
    {
        // Évite de créer une session pour chaque visiteur.
        $request = $this->requestStack->getMainRequest();

        return $request?->hasPreviousSession() ? $request->getSession()->get(self::KEY, []) : [];
    }
}
